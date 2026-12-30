<?php

namespace App\Modules\CatalogValidation;

use App\Modules\Academic\Events\DepartmentCreated;
use App\Modules\Academic\Events\DepartmentUpdated;
use App\Modules\CatalogValidation\Database\Seeders\CatalogValidationDemoSeeder;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\CatalogValidationPermission;
use App\Modules\CatalogValidation\Enums\ReviewFlag;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Enums\TeacherRequest;
use App\Modules\CatalogValidation\Enums\TeacherRequestReason;
use App\Modules\CatalogValidation\Events\CatalogReviewFlagResolved;
use App\Modules\CatalogValidation\Events\CatalogReviewValidated;
use App\Modules\CatalogValidation\Listeners\CreateReviewsForDepartment;
use App\Modules\CatalogValidation\Listeners\CreateRoomsReviewsOnModalityUpdated;
use App\Modules\CatalogValidation\Listeners\InviteTeacherAfterValidation;
use App\Modules\CatalogValidation\Listeners\InviteTeachersOnReviewValidated;
use App\Modules\CatalogValidation\Listeners\NotifyFlaggerOnFlagResolved;
use App\Modules\CatalogValidation\Listeners\ReportValidationHomeCard;
use App\Modules\CatalogValidation\Listeners\StartTeachersReviewOnFacultyCapture;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewFlag;
use App\Modules\CatalogValidation\Queries\OpenValidationQuery;
use App\Modules\CatalogValidation\Queries\TeacherInvitationReleaseQuery;
use App\Modules\CatalogValidation\Queries\ValidationRowsQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Demo\DemoCheck;
use App\Modules\Core\Demo\DemoContext;
use App\Modules\Core\Demo\DemoStep;
use App\Modules\Core\Enums\DemoCheckpoint;
use App\Modules\Core\Enums\DemoVolume;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Events\HomeCardsRequested;
use App\Modules\Core\Events\ModalityUpdated;
use App\Modules\Core\Mail\Dispatch\MailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Position\PendingWork;
use App\Modules\Core\Position\ProgressMetric;
use App\Modules\Faculty\Enums\FacultyPermission;
use App\Modules\Faculty\Events\AdscriptionChanged;
use App\Modules\Faculty\Events\AvailabilityChanged;
use App\Modules\Faculty\Events\ExternalLoadChanged;
use App\Modules\Faculty\Events\PositionChanged;
use App\Modules\Faculty\Events\QualificationChanged;
use App\Modules\Faculty\Events\TeacherAccessChanged;
use App\Modules\Faculty\Events\TeacherUpdated;
use App\Modules\Faculty\Queries\InvitationRelease;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;

/**
 * Módulo CatalogValidation: revisión de los catálogos de cada departamento por periodo
 * (docs/dominio/modelo-de-datos.md, "CatalogValidation"). Depende de Imports y de lo que está a su izquierda.
 *
 * Escucha a Academic: un departamento nuevo o reactivado recibe las revisiones de los catálogos ya abiertos (CV-S12). Escucha a Core, que no depende de CatalogValidation: si un campus empieza a usar salones, completa las de salones de
 * los periodos abiertos en él donde el admin ya abrió ese catálogo. Abrir un periodo ya no crea revisiones: el admin abre la
 * validación por catálogo (OpenCatalogValidation, CV9). Escucha a Faculty: la captura del jefe sobre un docente suyo inicia la
 * revisión de docentes (CV-S4). Validar la revisión de docentes invita a los docentes del departamento a activar su
 * acceso, y el que queda en condiciones después (correo capturado, adscripción, usuario) se invita entonces (AC-09).
 * Resolver una observación avisa al jefe que la puso (CV10). Contesta a Inicio (HomeCardsRequested, de Core) con la
 * tarjeta de la validación abierta (CV-S13).
 */
final class CatalogValidationServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        parent::register();

        // Faculty pregunta si la primera invitación de un docente ya se liberó con la validación (AC-07, AC-09).
        $this->app->bind(InvitationRelease::class, TeacherInvitationReleaseQuery::class);
        $this->app->scoped(ValidationRowsQuery::class);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(ModalityUpdated::class, CreateRoomsReviewsOnModalityUpdated::class);
        // Lo leído para «Mi puesto» vale para una petición, también sin Octane.
        Event::listen(RequestHandled::class, fn () => $this->app->make(ValidationRowsQuery::class)->forget());
        Event::listen([DepartmentCreated::class, DepartmentUpdated::class], CreateReviewsForDepartment::class);

        Event::listen(CatalogReviewValidated::class, InviteTeachersOnReviewValidated::class);
        Event::listen(CatalogReviewFlagResolved::class, NotifyFlaggerOnFlagResolved::class);
        Event::listen(HomeCardsRequested::class, ReportValidationHomeCard::class);
        Event::listen([TeacherUpdated::class, AdscriptionChanged::class, TeacherAccessChanged::class], InviteTeacherAfterValidation::class);

        foreach ([AvailabilityChanged::class, QualificationChanged::class, ExternalLoadChanged::class, TeacherUpdated::class, AdscriptionChanged::class, PositionChanged::class] as $event) {
            Event::listen($event, StartTeachersReviewOnFacultyCapture::class);
        }
    }

    /**
     * La pantalla de la revisión, en Académico, con dos nombres según quien la abre (tarea 1.21): «Validar catálogos»
     * para quien valida (el jefe de departamento y el de Servicios Escolares, CV15) y «Validación de catálogos» para
     * quien solo la ve (Subdirección y el admin, en lectura, CV-S1). Que el departamento sea el suyo lo decide la pantalla.
     * «Avance de validación», para Subdirección y el admin (tarea 2.5; `has()` incluye al admin).
     */
    public function navigation(): array
    {
        // MN-02: la misma closure en todos los módulos que la usan, así el menú consulta una vez.
        $validationOpen = OpenValidationQuery::menuCondition();

        return [
            new NavigationItem('Validar catálogos', 'catalog-validation.review', 'o-clipboard-document-check', NavigationArea::Academico, group: NavigationGroup::Validacion, whyUnavailable: $validationOpen,
                visible: static fn (Actor $context): bool => $context->allowsAny(CatalogValidationPermission::ReviewValidate)),
            new NavigationItem('Validación de catálogos', 'catalog-validation.review', 'o-clipboard-document-check', NavigationArea::Academico, group: NavigationGroup::Validacion, whyUnavailable: $validationOpen,
                visible: static fn (Actor $context): bool => $context->allowsAny(CatalogValidationPermission::ReviewView) && ! $context->allowsAny(CatalogValidationPermission::ReviewValidate)),
            new NavigationItem('Avance de validación', 'catalog-validation.progress', 'o-chart-bar-square', NavigationArea::Academico, group: NavigationGroup::Validacion, whyUnavailable: $validationOpen,
                visible: static fn (Actor $context): bool => $context->allowsAny(CatalogValidationPermission::ProgressView)),
        ];
    }

    /**
     * «Mi puesto» del jefe que valida (MN-12): lo que le falta validar en sus departamentos (o en Servicios Escolares,
     * CV15) como pendiente principal hacia «Validar catálogos», y «Catálogos validados» como medidor. Solo con la
     * validación del periodo de carga abierta; quien no valida (Subdirección, directivo, admin) no ve ninguno.
     */
    public function positionPanels(): array
    {
        return [
            'pending' => [
                static function (Actor $context): array {
                    $left = array_sum(array_map(fn (array $row): int => $row['pending'], app(ValidationRowsQuery::class)->for($context)));

                    return $left === 0 ? [] : [new PendingWork('catálogos por validar', $left, 'catalog-validation.review', tone: 'info', primary: true)];
                },
            ],
            'progress' => [
                static function (Actor $context): array {
                    $rows = app(ValidationRowsQuery::class)->for($context);
                    $total = array_sum(array_map(fn (array $row): int => $row['total'], $rows));

                    return $total === 0 ? [] : [new ProgressMetric('Catálogos validados', $total - array_sum(array_map(fn (array $row): int => $row['pending'], $rows)), $total)];
                },
            ],
        ];
    }

    public function permissions(): array
    {
        return [CatalogValidationPermission::class];
    }

    /**
     * Subdirección: el avance, recordar, y ver y resolver observaciones en todo; el jefe de departamento, ver, resolver
     * y, de su departamento, corregir, validar, reabrir y observar; el jefe de Servicios Escolares, lo mismo sobre las
     * materias, los planes y las carreras de todo el Tec (CV15: el permiso aplica también a su unidad,
     * CatalogValidationPermission::appliesTo). El directivo ve el avance y las revisiones (AZ-03).
     */
    public function grants(): array
    {
        return [
            Role::Directivo->value => [
                CatalogValidationPermission::ProgressView,
                CatalogValidationPermission::ReviewView,
            ],
            Role::Subdireccion->value => [
                CatalogValidationPermission::ProgressView,
                CatalogValidationPermission::ProgressRemind,
                CatalogValidationPermission::ReviewView,
                CatalogValidationPermission::ReviewResolveFlag,
            ],
            Role::JefeDepartamento->value => [
                CatalogValidationPermission::ReviewView,
                CatalogValidationPermission::ReviewResolveFlag,
                CatalogValidationPermission::ReviewCorrect,
                CatalogValidationPermission::ReviewValidate,
                CatalogValidationPermission::ReviewReopen,
                CatalogValidationPermission::ReviewFlag,
            ],
        ];
    }

    /**
     * Corregir, validar, reabrir y observar son solo del jefe que cubre el departamento: ni el admin ni
     * Subdirección (CV-S1).
     */
    public function adminDenies(): array
    {
        return [
            CatalogValidationPermission::ReviewCorrect,
            CatalogValidationPermission::ReviewValidate,
            CatalogValidationPermission::ReviewReopen,
            CatalogValidationPermission::ReviewFlag,
        ];
    }

    /**
     * Demo por puntos:
     * - a «validación», en el masivo, Ago-Dic 2026 validado como foto anterior y las altas y bajas hacia Ene-Jun 2027
     *   (sin dar de baja más que aulas); Ene-Jun 2027 queda todo pendiente;
     * - a «propuesta», cada revisión de Ene-Jun 2027 empezada y validada por el jefe de su departamento, sin observaciones.
     */
    public function demoSteps(): array
    {
        $profile = fn (DemoContext $demo): string => $demo->volume === DemoVolume::Massive ? 'massive' : 'demo';

        return [
            new DemoStep(DemoCheckpoint::CatalogValidation, 'Foto del periodo anterior y altas y bajas', fn (DemoContext $demo) => $demo->runSeeder(CatalogValidationDemoSeeder::class, ['profile' => $profile($demo), 'mode' => 'previous'])),
            new DemoStep(DemoCheckpoint::Proposal, 'Catálogos de Ene-Jun 2027 validados por cada jefe', fn (DemoContext $demo) => $demo->runSeeder(CatalogValidationDemoSeeder::class, ['profile' => $profile($demo), 'mode' => 'validated'])),
        ];
    }

    public function demoChecks(): array
    {
        $reviews = fn (string $termCode) => CatalogReview::query()->whereRelation('term', 'code', $termCode);
        $allIn = function (string $termCode, ReviewStatus $status) use ($reviews): true|string {
            $total = $reviews($termCode)->count();
            $other = $reviews($termCode)->where('status', '!=', $status)->count();

            return $total > 0 && $other === 0 ? true : "{$other} de {$total} revisiones de {$termCode} no están en «{$status->label()}».";
        };

        return [
            new DemoCheck([DemoCheckpoint::CatalogValidation], 'Toda revisión de Ene-Jun 2027 pendiente', fn (DemoContext $demo): true|string => $allIn($demo->termCode, ReviewStatus::Pending)),
            new DemoCheck([DemoCheckpoint::CatalogValidation], 'En el masivo, Ago-Dic 2026 validado como foto anterior', fn (DemoContext $demo): true|string => $demo->volume === DemoVolume::Massive
                ? $allIn('20263', ReviewStatus::Validated)
                : true),
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::Proposal), 'Toda revisión de Ene-Jun 2027 validada (HC-14)', fn (DemoContext $demo): true|string => $allIn($demo->termCode, ReviewStatus::Validated)),
            new DemoCheck([DemoCheckpoint::Proposal], 'Cada catálogo lo validó un jefe, no el admin (CV-S1)', fn (DemoContext $demo): true|string => ($byAdmin = $reviews($demo->termCode)->where('validated_by', $demo->admin()->getKey())->count()) === 0
                ? true
                : "{$byAdmin} revisiones las validó el admin: a su departamento le falta jefe."),
        ];
    }

    /**
     * D8 (confirmado el 14 de noviembre de 2026; en la bitácora, el 20 de noviembre de 2026): el motivo con que un jefe
     * quitó a un docente al validar (`discharged`, `reason`) solo lo ven quienes dan de baja docentes, el admin y la
     * Subdirección (`faculty.teacher.deactivate`), como en «Salidas de departamento» de la ficha del docente. Quien ve la
     * bitácora sin ese permiso (el directivo, AZ-03) ve la entrada sin el motivo.
     */
    public function activityProtectedProperties(): array
    {
        return ['discharged' => ['reason' => FacultyPermission::TeacherDeactivate]];
    }

    public function activityAttributes(): array
    {
        return [
            CatalogReview::class => ['status' => ['Estado de la validación', ReviewStatus::class], 'catalog' => ['Catálogo', Catalog::class]],
            CatalogReviewFlag::class => ['flag' => ['Marca', ReviewFlag::class], 'request' => ['Solicitud', TeacherRequest::class], 'request_reason' => ['Motivo de la solicitud', TeacherRequestReason::class], 'flagged_by' => 'Marcado por', 'flaggable_id' => 'Registro marcado', 'flaggable_type' => 'Tipo de registro marcado'],
        ];
    }

    /**
     * @return list<MailDispatch>
     */
    public function mailDispatches(): array
    {
        return [
            new MailDispatch(
                key: 'catalog_validation.teacher_invitation',
                module: 'catalog_validation',
                area: 'Validación de catálogos',
                name: 'Invitación al validar el catálogo de docentes',
                kind: MailDispatchKind::Automatic,
                trigger: 'El jefe valida el catálogo de docentes, o cambia un docente ya validado (AC-09): cada docente sin acceso y sin invitación vigente recibe la suya.',
                recipients: 'Cada docente, a su correo institucional.',
                whenOff: 'No sale el correo. Los docentes no reciben su invitación al validarse su catálogo, y la jefatura tampoco puede invitar desde la ficha porque sigue este mismo envío (supuesto por confirmar). Solo queda la «Invitación de acceso a mano» del administrador, y esa necesita su envío (core.access_invitation) encendido.',
                rules: ['AC-07', 'AC-09', 'CE-01'],
                subject: 'Tu acceso a Nexus',
            ),
            new MailDispatch(
                key: 'catalog_validation.teacher_change_notice',
                module: 'catalog_validation',
                area: 'Validación de catálogos',
                name: 'Avisos de cambios de docentes de los jefes',
                kind: MailDispatchKind::Automatic,
                trigger: 'Un jefe de departamento pide la baja de un docente o una plaza que falta, o agrega a un docente en la revisión.',
                recipients: 'El administrador, a su correo institucional (Recursos Humanos, cuando entre).',
                whenOff: 'No sale el correo; la campana sí llega.',
                rules: ['CV26', 'CV27'],
                subject: 'Avisos de cambios de docentes',
            ),
            new MailDispatch(
                key: 'catalog_validation.opened',
                module: 'catalog_validation',
                area: 'Validación de catálogos',
                name: 'Aviso de validación abierta',
                kind: MailDispatchKind::Automatic,
                trigger: 'El administrador presiona «Abrir validación»: cada jefatura con catálogos por validar recibe el aviso.',
                recipients: 'Los jefes con catálogos por validar, al correo de su puesto.',
                whenOff: 'No sale el correo; la campana sí llega.',
                rules: ['CE-01'],
                subject: 'Tienes catálogos por validar',
                buttons: ['Abrir validación'],
            ),
            new MailDispatch(
                key: 'catalog_validation.reminder',
                module: 'catalog_validation',
                area: 'Validación de catálogos',
                name: 'Recordatorio de validación pendiente',
                kind: MailDispatchKind::Manual,
                trigger: 'Alguien presiona «Recordar» (a una jefatura) o «Recordar a todos los pendientes».',
                recipients: 'Los jefes que todavía tienen catálogos pendientes, al correo de su puesto.',
                whenOff: 'No sale el correo; la campana sí llega. «Recordar» sigue activo, muestra el aviso y dice que el recordatorio llegó solo por la campana.',
                rules: ['CE-01'],
                subject: 'Recordatorio: te faltan catálogos por validar',
                buttons: ['Recordar', 'Recordar a todos los pendientes'],
            ),
        ];
    }
}
