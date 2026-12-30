<?php

namespace App\Modules\Faculty;

use App\Modules\Academic\Events\DepartmentDeleting;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\Demo\DemoCheck;
use App\Modules\Core\Demo\DemoContext;
use App\Modules\Core\Demo\DemoStep;
use App\Modules\Core\Enums\DemoCheckpoint;
use App\Modules\Core\Enums\DemoVolume;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinks;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Mail\Dispatch\MailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\Models\User;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Notifications\PersonMailAddresses;
use App\Modules\Core\Queries\UnitAdscriptions;
use App\Modules\Faculty\Console\DeriveQualificationsCommand;
use App\Modules\Faculty\Database\Seeders\FacultyDemoSeeder;
use App\Modules\Faculty\Database\Seeders\TeacherCaptureDemoSeeder;
use App\Modules\Faculty\DataOperations\ExternalLoad;
use App\Modules\Faculty\DataOperations\TeacherRecord;
use App\Modules\Faculty\Enums\AvailabilityKind;
use App\Modules\Faculty\Enums\FacultyPermission;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Enums\QualificationLevel;
use App\Modules\Faculty\Enums\TeacherDegree;
use App\Modules\Faculty\Listeners\BlockDepartmentDeletionWithTeachers;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherAvailability;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Models\TeacherSubjectQualification;
use App\Modules\Faculty\Queries\InvitationRelease;
use App\Modules\Faculty\Queries\NoInvitationRelease;
use App\Modules\Faculty\Queries\NoSelectionCsvHours;
use App\Modules\Faculty\Queries\NoSelectionQueueMembership;
use App\Modules\Faculty\Queries\NoTeacherWeeklyLoad;
use App\Modules\Faculty\Queries\SelectionCsvHours;
use App\Modules\Faculty\Queries\SelectionQueueMembership;
use App\Modules\Faculty\Queries\TeacherLinksQuery;
use App\Modules\Faculty\Queries\TeacherUnitAdscriptions;
use App\Modules\Faculty\Queries\TeacherWeeklyLoad;
use App\Modules\Faculty\Rules\HeadLoadsByPosition;
use Illuminate\Support\Facades\Event;

/**
 * Módulo Faculty: docentes, sus adscripciones a departamentos y sus plazas (docs/dominio/modelo-de-datos.md,
 * "Faculty"). Depende de Core y Academic.
 */
final class FacultyServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        parent::register();

        // Las adscripciones de los docentes, para contar las personas de cada unidad del Organigrama (reemplaza el de Core).
        $this->app->bind(UnitAdscriptions::class, TeacherUnitAdscriptions::class);

        // Sin la validación de catálogos la primera invitación no se libera; CatalogValidation lo reemplaza (AC-09).
        $this->app->bindIf(InvitationRelease::class, NoInvitationRelease::class);

        // Sin la orden de selección nadie está en una cola, y la invitación va solo al institucional; Staffing lo reemplaza (SEL-13).
        $this->app->bindIf(SelectionQueueMembership::class, NoSelectionQueueMembership::class);

        // Sin la orden de selección no hay CSV: las horas frente a grupo de HC-08 salen solo de las plazas; Staffing lo reemplaza (1.50).
        $this->app->bindIf(SelectionCsvHours::class, NoSelectionCsvHours::class);

        // Sin carga docente la pestaña «Carga» de la ficha sale vacía; Staffing lo reemplaza (D-03).
        $this->app->bindIf(TeacherWeeklyLoad::class, NoTeacherWeeklyLoad::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([DeriveQualificationsCommand::class]);
        }

        Event::listen(DepartmentDeleting::class, BlockDepartmentDeletionWithTeachers::class);

        // CE-01: el correo institucional de la persona que no lo tiene en su usuario es el de su ficha de docente (AC-06;
        // una ficha borrada no cuenta, como en CV11). Core no conoce a Faculty.
        $this->app->make(PersonMailAddresses::class)->extend(
            static fn (User $user): ?string => Teacher::query()->where('user_id', $user->getKey())->value('institutional_email'),
        );

        // LV-02: el nombre de un docente en la carga enlaza a su ficha si quien mira la puede abrir. Core no conoce a Faculty.
        $this->app->make(EntityLinks::class)->register(
            EntityType::Teacher,
            static fn (array $ids, User $user): array => app(TeacherLinksQuery::class)->urls($ids, $user),
        );
    }

    public function navigation(): array
    {
        return [
            new NavigationItem('Docentes', 'faculty.teachers', 'o-users', NavigationArea::RecursosHumanos,
                ability: 'viewAny', arguments: [Teacher::class], childRoutes: ['faculty.teachers.show', 'faculty.teachers.availability']),
        ];
    }

    public function permissions(): array
    {
        return [FacultyPermission::class];
    }

    public function settings(): array
    {
        return [HeadLoadsByPosition::definition()];
    }

    /**
     * La Subdirección, a todos los docentes (`faculty.teacher.view_all`), además de la baja, adscribir a uno que ya
     * existe, desasignar, inhabilitar y agregar plazas; ella y los jefes de departamento y de proyecto docente, a los de
     * los departamentos que cubren. El jefe de departamento, además, reenvía la invitación de acceso de sus docentes
     * (AC-07). CV25 (confirmado el 30 de diciembre de 2026): desasignar, inhabilitar, registrar un fallecimiento y
     * agregar plazas son de Recursos Humanos (su jefe y su personal; FacultyPermission::appliesTo() hace que el
     * nombramiento de un jefe académico no los aporte) y de la Subdirección. El jefe de proyecto docente tampoco
     * desasigna (supuesto por confirmar). Nombrar jefes, dar de alta usuarios y restablecer contraseñas no se concede:
     * es solo del admin. El directivo solo ve a todos (AZ-03).
     */
    public function grants(): array
    {
        $byDepartment = [
            FacultyPermission::TeacherView,
            FacultyPermission::TeacherCreate,
            FacultyPermission::TeacherUpdate,
            FacultyPermission::TeacherManagePositions,
            FacultyPermission::TeacherManageAvailability,
            FacultyPermission::TeacherManageExternalLoads,
            FacultyPermission::TeacherQualificationManage,
            FacultyPermission::TeacherDepartmentSetPrimary,
        ];

        // CV25: lo de Recursos Humanos. El jefe de departamento lo tiene concedido, pero solo lo aporta el de RH.
        $humanResources = [
            FacultyPermission::TeacherViewAll,
            FacultyPermission::TeacherDisable,
            FacultyPermission::TeacherDepartmentRemove,
            FacultyPermission::TeacherDepartmentRemoveLast,
            FacultyPermission::TeacherAddPosition,
        ];

        return [
            Role::Directivo->value => [FacultyPermission::TeacherViewAll, FacultyPermission::TeacherView],
            Role::Subdireccion->value => [
                ...$byDepartment,
                ...$humanResources,
                FacultyPermission::TeacherAdscribe,
                FacultyPermission::TeacherDeactivate,
            ],
            Role::JefeDepartamento->value => [...$byDepartment, ...$humanResources, FacultyPermission::TeacherUserInvite],
            Role::Personal->value => [FacultyPermission::TeacherView, ...$humanResources],
            Role::JefeProyectoDocente->value => $byDepartment,
        ];
    }

    /**
     * Demo por puntos:
     * - a «catálogos», los docentes del volumen en modo proceso (FacultyDemoSeeder: más plantilla repartida por las
     *   horas de cada departamento y disponibilidad más holgada, para que en «salones» todo grupo tenga docente), sus
     *   usuarios y los jefes de proyecto docente;
     * - a «validación», la variedad de captura de Ene-Jun 2027 (unos sin disponibilidad, sin experiencia académica o con horas externas);
     * - a «propuesta», la captura completa, como la deja el jefe antes de validar.
     */
    public function demoSteps(): array
    {
        $profile = fn (DemoContext $demo): string => $demo->volume === DemoVolume::Massive ? 'massive' : 'demo';

        return [
            new DemoStep(DemoCheckpoint::Catalogs, 'Docentes, sus usuarios y jefes de proyecto docente', fn (DemoContext $demo) => $demo->runSeeder(FacultyDemoSeeder::class, [
                'teachersPerCampus' => $demo->volume === DemoVolume::Massive ? ['C1' => 350, 'C2' => 250] : ['C2' => 120],
                'seed' => $demo->seed,
                'forProcess' => true,
            ])),
            new DemoStep(DemoCheckpoint::CatalogValidation, 'Captura docente con variedad', fn (DemoContext $demo) => $demo->runSeeder(TeacherCaptureDemoSeeder::class, ['profile' => $profile($demo)])),
            new DemoStep(DemoCheckpoint::Proposal, 'Captura docente completa', fn (DemoContext $demo) => $demo->runSeeder(TeacherCaptureDemoSeeder::class, ['profile' => $profile($demo), 'complete' => true])),
        ];
    }

    public function demoChecks(): array
    {
        return [
            new DemoCheck(DemoCheckpoint::staged(), 'Hay docentes activos con usuario', fn (): true|string => Teacher::query()->where('is_active', true)->whereNotNull('user_id')->exists()
                ? true
                : 'Ningún docente activo tiene usuario.'),
            new DemoCheck([DemoCheckpoint::CatalogValidation], 'Captura docente con variedad: hay docentes con y sin disponibilidad', function (DemoContext $demo): true|string {
                $missing = self::teachersWithoutAvailability($demo);
                $active = Teacher::query()->where('is_active', true)->count();

                return $missing > 0 && $missing < $active ? true : "{$missing} de {$active} docentes activos sin disponibilidad.";
            }),
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::Proposal), 'Todo docente activo tiene disponibilidad capturada', fn (DemoContext $demo): true|string => ($missing = self::teachersWithoutAvailability($demo)) === 0
                ? true
                : "{$missing} docentes activos sin disponibilidad."),
        ];
    }

    /**
     * Docentes activos sin ningún bloque de disponibilidad vivo en el periodo de la demo.
     */
    private static function teachersWithoutAvailability(DemoContext $demo): int
    {
        $termId = $demo->term()->getKey();

        return Teacher::query()->where('is_active', true)->whereDoesntHave('availability', fn ($query) => $query->where('term_id', $termId))->count();
    }

    public function activityAttributes(): array
    {
        return [
            Teacher::class => ['rfc' => 'RFC', 'degree' => ['Grado', TeacherDegree::class], 'hired_on' => 'Fecha de contratación',
                // SEL-27: las tres lecturas de la ficha, también la nula.
                'loaded_by_head' => ['Orden de selección', ['null' => 'Según su plaza', 'true' => 'Lo carga el jefe', 'false' => 'Elige en su turno']]],
            TeacherAvailability::class => ['kind' => ['Tipo de disponibilidad', AvailabilityKind::class]],
            TeacherPosition::class => ['kind' => ['Tipo de plaza', PositionKind::class], 'base_hours' => 'Horas base'],
            TeacherSubjectQualification::class => ['level' => ['Nivel', QualificationLevel::class]],
        ];
    }

    /**
     * Los tipos de operación de paquetes de datos de Faculty (ADR-0042).
     *
     * @return list<class-string<DataOperation>>
     */
    public function dataOperations(): array
    {
        return [ExternalLoad::class, TeacherRecord::class];
    }

    /**
     * @return list<MailDispatch>
     */
    public function mailDispatches(): array
    {
        return [
            new MailDispatch(
                key: 'faculty.invitation_on_email_change',
                module: 'faculty',
                area: 'Acceso y cuenta',
                name: 'Nueva invitación al cambiar el correo institucional',
                kind: MailDispatchKind::Automatic,
                trigger: 'Se cambia el correo institucional de un docente que ya había sido invitado (AC-07): se le manda una invitación nueva y la anterior queda sin efecto.',
                recipients: 'El docente, a su nuevo correo institucional.',
                whenOff: 'No sale el correo. Al cambiar el correo se deja sin efecto la invitación pendiente y el docente queda «Pendiente»; invitarlo a mano depende de otros envíos: el administrador necesita «Invitación de acceso a mano» (core.access_invitation) encendido, y la jefatura además «Invitación al validar el catálogo» (catalog_validation.teacher_invitation).',
                rules: ['AC-07', 'CE-01'],
                subject: 'Tu acceso a Nexus',
            ),
        ];
    }
}
