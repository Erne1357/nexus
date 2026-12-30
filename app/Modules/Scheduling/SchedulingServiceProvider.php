<?php

namespace App\Modules\Scheduling;

use App\Modules\Academic\Events\SubjectUpdated;
use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\AgreementKind;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Events\AgreementAccepted;
use App\Modules\AcademicLoad\Events\AgreementCancelled;
use App\Modules\AcademicLoad\Events\AgreementRejected;
use App\Modules\AcademicLoad\Events\AgreementRequested;
use App\Modules\AcademicLoad\Events\LoadClosing;
use App\Modules\AcademicLoad\Events\LoadSnapshotRequested;
use App\Modules\AcademicLoad\Events\LoadTransitioned;
use App\Modules\AcademicLoad\Events\LoadTransitioning;
use App\Modules\AcademicLoad\Events\ProposalReviewAccepted;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\AcademicLoad\Models\LoadSnapshot;
use App\Modules\AcademicLoad\Queries\LoadProgressQuery;
use App\Modules\AcademicLoad\Rules\SnapshotPayload;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\Demo\DemoCheck;
use App\Modules\Core\Demo\DemoContext;
use App\Modules\Core\Demo\DemoStep;
use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\DemoCheckpoint;
use App\Modules\Core\Enums\DemoVolume;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Events\ModalityUpdated;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Events\SettingsUpdated;
use App\Modules\Core\Links\EntityLinks;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\User;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;
use App\Modules\Facilities\Events\RoomBlockAdded;
use App\Modules\Facilities\Events\RoomBlockRemoved;
use App\Modules\Facilities\Events\RoomUpdated;
use App\Modules\Faculty\Events\AvailabilityChanged;
use App\Modules\Faculty\Events\ExternalLoadChanged;
use App\Modules\Faculty\Events\HourAllowanceChanged;
use App\Modules\Faculty\Events\PositionChanged;
use App\Modules\Faculty\Events\TeachingHoursChanged;
use App\Modules\Scheduling\Actions\SyncScheduleConflicts;
use App\Modules\Scheduling\Console\ImportLoadProjectionCommand;
use App\Modules\Scheduling\Console\RecomputeConflicts;
use App\Modules\Scheduling\Console\SetGroupCodeCommand;
use App\Modules\Scheduling\Database\Seeders\CleanScheduleDemoSeeder;
use App\Modules\Scheduling\Database\Seeders\ReanalysisChangesDemoSeeder;
use App\Modules\Scheduling\Database\Seeders\SchedulingAgreementsDemoSeeder;
use App\Modules\Scheduling\DataOperations\GroupRoom;
use App\Modules\Scheduling\DataOperations\GroupTeachingDepartment;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Enums\SchedulingPermission;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Events\GroupCancelled;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Events\GroupsCreated;
use App\Modules\Scheduling\Events\GroupTeacherChanged;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use App\Modules\Scheduling\Events\ParallelGroupsArranged;
use App\Modules\Scheduling\Listeners\AssignCodeOnScheduleChange;
use App\Modules\Scheduling\Listeners\BlockClosingWithPendingGroups;
use App\Modules\Scheduling\Listeners\BlockStaffingWithHardConflicts;
use App\Modules\Scheduling\Listeners\ConfirmGroupsOnLoadClosing;
use App\Modules\Scheduling\Listeners\CreateGroupsOnPartAccepted;
use App\Modules\Scheduling\Listeners\NotifyCareersOnParallelGroupsArranged;
use App\Modules\Scheduling\Listeners\NotifyDeciderOnAgreementRequested;
use App\Modules\Scheduling\Listeners\NotifyHeadsOnTeachingDepartmentChanged;
use App\Modules\Scheduling\Listeners\NotifyOwnerOnLoanCancelled;
use App\Modules\Scheduling\Listeners\NotifyRequesterOnAgreementDecided;
use App\Modules\Scheduling\Listeners\ProvideLoadSnapshot;
use App\Modules\Scheduling\Listeners\QueueConflictRecompute;
use App\Modules\Scheduling\Listeners\RecordEditOverOffer;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Models\ScheduleConflict;
use App\Modules\Scheduling\Policies\ParallelsPolicy;
use App\Modules\Scheduling\Queries\DepartmentSubjectsQuery;
use App\Modules\Scheduling\Queries\EditorUnavailableMessage;
use App\Modules\Scheduling\Queries\NoPendingPlacements;
use App\Modules\Scheduling\Queries\Parallels;
use App\Modules\Scheduling\Queries\PendingPlacements;
use App\Modules\Scheduling\Queries\ReanalysisLoadsQuery;
use App\Modules\Scheduling\Queries\RoomLinksQuery;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;
use App\Modules\Scheduling\Rules\ConflictParameters;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event;

/**
 * Módulo Scheduling: grupos, sesiones, cupos por carrera, validador de restricciones, editor de horarios, salones y
 * tablero de choques (docs/dominio/modelo-de-datos.md, "Scheduling"). Depende de AcademicLoad, Facilities y Faculty,
 * y de lo que está a su izquierda (ADR-0020); Staffing, a su derecha, escucha sus eventos.
 */
final class SchedulingServiceProvider extends ModuleServiceProvider
{
    /**
     * La pestaña «Paralelos» (Parallels) no es un modelo: su policy se registra a mano.
     *
     * @var array<class-string, class-string>
     */
    protected array $policies = [Parallels::class => ParallelsPolicy::class];

    /**
     * Lo que dispara el recálculo de choques: sesiones, docentes y grupos de Scheduling, salones y bloqueos de
     * Facilities, disponibilidad, horas externas, horas autorizadas y plazas de Faculty, y el perfil de una modalidad de Core.
     */
    private const array RECOMPUTE_ON = [
        GroupsCreated::class,
        GroupScheduleChanged::class,
        GroupTeacherChanged::class,
        GroupCancelled::class,
        GroupTeachingDepartmentChanged::class,
        RoomUpdated::class,
        RoomBlockAdded::class,
        RoomBlockRemoved::class,
        AvailabilityChanged::class,
        ExternalLoadChanged::class,
        HourAllowanceChanged::class,
        PositionChanged::class,
        TeachingHoursChanged::class,
        ModalityUpdated::class,
        SubjectUpdated::class,
        RuleSettingsChanged::class,
        SettingsUpdated::class,
        LoadTransitioned::class,
    ];

    /**
     * Un validador por petición o job (Octane): varias preguntas de la misma petición (una Action y el tablero, o una
     * celda tras otra del editor) leen la foto una sola vez; quien escribe llama `forget()`. La Query del editor también
     * es `scoped`, nunca singleton: memoriza por petición lo que ya leyó.
     */
    public function register(): void
    {
        parent::register();

        $this->app->scoped(ScheduleValidator::class);
        $this->app->scoped(ScheduleEditorQuery::class);
        $this->app->scoped(DepartmentSubjectsQuery::class);

        // Lo que el editor muestra «por colocar» con `?solicitud=`; Staffing lo reemplaza con la alternativa elegida.
        $this->app->bindIf(PendingPlacements::class, NoPendingPlacements::class);
    }

    public function boot(): void
    {
        parent::boot();

        foreach (self::RECOMPUTE_ON as $event) {
            Event::listen($event, QueueConflictRecompute::class);
        }

        // Antes que AssignCodeOnScheduleChange: la clase del SII se busca con la clave que el grupo tenía.
        foreach ([GroupScheduleChanged::class, GroupTeacherChanged::class, GroupCancelled::class] as $event) {
            Event::listen($event, RecordEditOverOffer::class);
        }

        Event::listen(ProposalReviewAccepted::class, CreateGroupsOnPartAccepted::class);
        Event::listen(GroupScheduleChanged::class, AssignCodeOnScheduleChange::class);

        Event::listen(LoadTransitioning::class, BlockStaffingWithHardConflicts::class);
        Event::listen(LoadTransitioning::class, BlockClosingWithPendingGroups::class);
        Event::listen(LoadClosing::class, ConfirmGroupsOnLoadClosing::class);
        Event::listen(LoadSnapshotRequested::class, ProvideLoadSnapshot::class);

        // LV-02: la clave de un salón en la carga enlaza a Inicio (el mapa del campus) con el salón abierto, si está en el mapa.
        $this->app->make(EntityLinks::class)->register(
            EntityType::Room,
            static fn (array $ids, User $user): array => app(RoomLinksQuery::class)->urls($ids, $user),
        );

        Event::listen(AgreementRequested::class, NotifyDeciderOnAgreementRequested::class);
        Event::listen(AgreementAccepted::class, NotifyRequesterOnAgreementDecided::class);
        Event::listen(AgreementRejected::class, NotifyRequesterOnAgreementDecided::class);
        Event::listen(AgreementCancelled::class, NotifyOwnerOnLoanCancelled::class);
        Event::listen(ParallelGroupsArranged::class, NotifyCareersOnParallelGroupsArranged::class);
        Event::listen(GroupTeachingDepartmentChanged::class, NotifyHeadsOnTeachingDepartmentChanged::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RecomputeConflicts::class, ImportLoadProjectionCommand::class, SetGroupCodeCommand::class]);
        }
    }

    /**
     * «Editor de horarios» (tarea 3.5), y «Choques y avance», el tablero (3.4), para quien ve los horarios.
     * «Re-análisis de la carga» (tarea 8.2, pantalla) en «Cierre y publicación», para quien ve la carga o la propuesta de
     * una carrera (RA-07), mientras el periodo tenga alguna carga publicada (ReanalysisLoadsQuery::menuCondition).
     *
     * @return list<NavigationItem>
     */
    public function navigation(): array
    {
        // MN-02: la misma closure en todos los módulos que la usan, así el menú consulta una vez.
        $loadInProgress = LoadProgressQuery::menuCondition();

        return [
            new NavigationItem('Editor de horarios', 'scheduling.editor', 'o-calendar', NavigationArea::CargaAcademica, group: NavigationGroup::Horarios, whyUnavailable: $loadInProgress,
                unavailableMessage: static fn (Actor $context): ?string => app(EditorUnavailableMessage::class)($context),
                visible: static fn (Actor $context): bool => $context->allowsAny(SchedulingPermission::ScheduleView)),
            new NavigationItem('Choques y avance', 'scheduling.conflicts', 'o-exclamation-triangle', NavigationArea::CargaAcademica, group: NavigationGroup::Horarios, whyUnavailable: $loadInProgress,
                visible: static fn (Actor $context): bool => $context->allowsAny(SchedulingPermission::ScheduleView)),
            new NavigationItem('Acuerdos', 'scheduling.agreements', 'o-arrows-right-left', NavigationArea::CargaAcademica, group: NavigationGroup::Horarios, whyUnavailable: $loadInProgress,
                visible: static fn (Actor $context): bool => $context->allowsAny(AcademicLoadPermission::AgreementView)),
            // Después de «Cierre de la carga» y «Avance del cierre» (Staffing, orden 0) y antes de «Horarios publicados» (orden 2).
            new NavigationItem('Re-análisis de la carga', 'scheduling.reanalysis', 'o-arrow-path', NavigationArea::CargaAcademica, group: NavigationGroup::CierrePublicacion, order: 1,
                whyUnavailable: ReanalysisLoadsQuery::menuCondition(),
                visible: static fn (Actor $context): bool => $context->allowsAny(AcademicLoadPermission::LoadView) || $context->allowsAny(AcademicLoadPermission::ProposalView)),
            // Junto a «Oferta del SII», que es de donde sale: del administrador y sin depender de que haya carga en curso.
            new NavigationItem('Carga contra el SII', 'scheduling.sii-comparison', 'o-arrows-right-left', NavigationArea::Administracion, group: NavigationGroup::Datos, order: 2,
                visible: static fn (Actor $context): bool => $context->allowsAny(AcademicLoadPermission::OfferUploadView)),
            // Es de configuración: no depende de la etapa de la carga (RC-04).
            new NavigationItem('Reglas de la carga', 'scheduling.rules', 'o-adjustments-horizontal', NavigationArea::CargaAcademica, group: NavigationGroup::Horarios, order: 3,
                visible: static fn (Actor $context): bool => $context->allowsAny(CorePermission::RuleView) || $context->allowsAny(CorePermission::GuidelineView)),
        ];
    }

    /**
     * @return list<class-string>
     */
    public function permissions(): array
    {
        return [SchedulingPermission::class];
    }

    /**
     * Los tipos de operación de los paquetes de datos (ADR-0042) de Horarios: el salón de un grupo y el departamento que lo imparte (GD-01).
     *
     * @return list<class-string<DataOperation>>
     */
    public function dataOperations(): array
    {
        return [GroupRoom::class, GroupTeachingDepartment::class];
    }

    /**
     * Quienes ven la carga ven los horarios y el tablero, y el coordinador los de su carrera, de toda la modalidad
     * aunque el puesto tenga un campus (MS6; confirmado el 7 de noviembre de 2026). Crear grupos y editar sesiones es del coordinador de la carrera dueña y del jefe del
     * departamento; asignar salón, repartir cupos y armar paralelos (tarea 8.8), del jefe del departamento que imparte.
     */
    /**
     * Los parámetros de `settings` que lee Horarios (CF-S7): la tolerancia de las horas semanales de un grupo (HC-12), que usan
     * las modalidades que no tienen la suya en su perfil.
     *
     * @return list<SettingDefinition>
     */
    public function settings(): array
    {
        return [
            new SettingDefinition('scheduling.weekly_hours_tolerance', 'scheduling', 'Horarios', label: 'Tolerancia de las horas semanales de un grupo',
                help: 'Cuántos minutos de diferencia se aceptan entre las horas semanales que suman las sesiones de un grupo y las de su materia. La modalidad puede traer la suya en su perfil.',
                type: SettingType::Integer, default: 0, rules: ['min:0'], unit: 'minutos'),
            ...ConflictParameters::definitions(),
        ];
    }

    public function grants(): array
    {
        return [
            Role::Directivo->value => [
                SchedulingPermission::ScheduleView,
            ],
            Role::Subdireccion->value => [
                SchedulingPermission::ScheduleView,
            ],
            Role::JefeDepartamento->value => [
                SchedulingPermission::ScheduleView,
                SchedulingPermission::GroupManage,
                SchedulingPermission::SessionEdit,
                SchedulingPermission::RoomAssign,
                SchedulingPermission::QuotaManage,
                SchedulingPermission::ParallelsArrange,
            ],
            Role::JefeProyectoDocente->value => [
                SchedulingPermission::ScheduleView,
                SchedulingPermission::SessionEdit,
                SchedulingPermission::RoomAssign,
                SchedulingPermission::QuotaManage,
            ],
            Role::Coordinador->value => [
                SchedulingPermission::ScheduleView,
                SchedulingPermission::GroupManage,
                SchedulingPermission::SessionEdit,
            ],
        ];
    }

    /**
     * Demo por puntos: aceptar cada parte crea grupos y GroupsCreated recalcularía los choques de la modalidad en cada
     * aceptación (21.9 s contra 4.1 s con el volumen demo); se descarta mientras se siembra y los choques se
     * recalculan una vez por modalidad al llegar a «horarios».
     *
     * @return list<class-string>
     */
    public function demoQuietEvents(): array
    {
        return [GroupsCreated::class];
    }

    public function demoSteps(): array
    {
        return [
            new DemoStep(DemoCheckpoint::Scheduling, 'Choques recalculados una vez por modalidad', function (DemoContext $demo): void {
                $modalities = Modality::query()->withTrashed()->whereIn('id', Group::query()->where('term_id', $demo->term()->getKey())
                    ->whereIn('campus_id', Campus::query()->whereIn('code', $demo->campuses)->select('id'))->select('modality_id'));

                foreach ($modalities->orderBy('code')->get() as $modality) {
                    app(SyncScheduleConflicts::class)->handle($demo->term(), $modality);
                }
            }),
            // Los cupos terminan la etapa 4, como el horario limpio que sigue.
            new DemoStep(DemoCheckpoint::Staffing, 'Cupos: grupos compartidos aceptados y cupos directos', fn (DemoContext $demo) => $demo->runSeederPerModality(SchedulingAgreementsDemoSeeder::class, [
                'profile' => $demo->volume === DemoVolume::Massive ? 'massive' : 'demo',
                'campuses' => $demo->campuses,
                'term' => $demo->termCode,
                'seed' => $demo->seed,
                'mode' => 'quotas',
            ])),
            new DemoStep(DemoCheckpoint::Staffing, 'Horario limpio: horas exactas y sin choques, sin docente ni salón', fn (DemoContext $demo) => $demo->runSeeder(CleanScheduleDemoSeeder::class, [
                'campuses' => $demo->campuses,
                'term' => $demo->termCode,
            ])),
            new DemoStep(DemoCheckpoint::Closing, 'Salón para toda sesión presencial y préstamos aceptados', fn (DemoContext $demo) => $demo->runSeederPerModality(SchedulingAgreementsDemoSeeder::class, [
                'profile' => $demo->volume === DemoVolume::Massive ? 'massive' : 'demo',
                'campuses' => $demo->campuses,
                'term' => $demo->termCode,
                'seed' => $demo->seed,
                'mode' => 'rooms',
            ])),
            // Los casos del re-análisis (fase 8, #614): después de que AcademicLoad inicia los re-análisis, el jefe ajusta las
            // cargas cuyo caso cambia; Staffing cambia docentes, cierra y republica.
            new DemoStep(DemoCheckpoint::ReanalysisCases, 'Ajustes del re-análisis: cupos ampliados, grupos abiertos y cerrados, sesiones movidas y salones cambiados', fn (DemoContext $demo) => $demo->runSeederPerModality(ReanalysisChangesDemoSeeder::class, [
                'term' => $demo->termCode,
            ])),
        ];
    }

    public function demoChecks(): array
    {
        $groups = fn (DemoContext $demo): Builder => Group::query()->where('term_id', $demo->term()->getKey())
            ->whereIn('campus_id', Campus::query()->whereIn('code', $demo->campuses)->select('id'));

        return [
            new DemoCheck([DemoCheckpoint::Reanalysis], 'Cada foto publicada tiene los grupos no cancelados de su carga', function (DemoContext $demo) use ($groups): true|string {
                $live = $groups($demo)->where('status', '!=', GroupStatus::Cancelled->value)
                    ->get(['id', 'modality_id', 'department_id', 'teaching_department_id'])
                    ->groupBy(fn (Group $group): string => "{$group->modality_id}|{$group->teachingDepartmentId()}")
                    ->map(fn ($rows) => $rows->pluck('id')->sort()->values()->all());
                $inDemo = fn (LoadSnapshot $snapshot): array => collect(SnapshotPayload::normalize($snapshot->payload)['groups'])
                    ->filter(fn (array $group): bool => in_array($group['campus']['code'] ?? null, $demo->campuses, true))->pluck('id')->sort()->values()->all();
                $snapshots = LoadSnapshot::query()->latestVersion()->with('academicLoad')
                    ->whereHas('academicLoad', fn (Builder $load) => $load->where('term_id', $demo->term()->getKey()))
                    ->get()
                    ->filter(fn (LoadSnapshot $snapshot): bool => $inDemo($snapshot) !== []);
                $wrong = $snapshots->filter(fn (LoadSnapshot $snapshot): bool => $inDemo($snapshot)
                    !== ($live["{$snapshot->academicLoad->modality_id}|{$snapshot->academicLoad->department_id}"] ?? []))->count();
                $missing = $live->keys()->diff($snapshots->map(fn (LoadSnapshot $snapshot): string => "{$snapshot->academicLoad->modality_id}|{$snapshot->academicLoad->department_id}"))->count();

                return $wrong === 0 && $missing === 0 ? true : "{$wrong} fotos no coinciden con sus grupos y {$missing} cargas con grupos no tienen foto.";
            }),
            new DemoCheck([DemoCheckpoint::Scheduling], 'Hay grupos, sin sesiones, sin cupos de otras carreras y sin acuerdos', function (DemoContext $demo) use ($groups): true|string {
                $total = $groups($demo)->count();
                $sessions = GroupSession::query()->whereIn('group_id', $groups($demo)->select('id'))->count();
                $foreignQuotas = GroupQuota::query()->join('groups', 'groups.id', '=', 'group_quotas.group_id')
                    ->whereIn('groups.id', $groups($demo)->select('id'))->whereColumn('group_quotas.career_id', '!=', 'groups.owner_career_id')->count();
                $agreements = InterdepartmentalAgreement::query()->where('term_id', $demo->term()->getKey())->count();

                return match (true) {
                    $total === 0 => 'No hay grupos.',
                    $sessions > 0 => "{$sessions} sesiones ya colocadas.",
                    $foreignQuotas > 0 => "{$foreignQuotas} cupos de otras carreras.",
                    $agreements > 0 => "{$agreements} acuerdos entre departamentos.",
                    default => true,
                };
            }),
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::Staffing), 'Cupos decididos: hay grupos compartidos aceptados y ningún acuerdo pendiente', function (DemoContext $demo): true|string {
                // Los acuerdos de los grupos de los campus de la demo: el grupo compartido no guarda campus (es el del grupo).
                $agreements = InterdepartmentalAgreement::query()->where('term_id', $demo->term()->getKey())
                    ->whereIn('group_id', Group::query()->whereIn('campus_id', Campus::query()->whereIn('code', $demo->campuses)->select('id'))->select('id'));
                $pending = (clone $agreements)->where('status', AgreementStatus::Proposed->value)->count();
                $shared = (clone $agreements)->where('kind', AgreementKind::SharedGroup->value)->where('status', AgreementStatus::Accepted->value)->count();

                return match (true) {
                    $pending > 0 => "{$pending} acuerdos siguen pendientes.",
                    $shared === 0 => 'No hay grupos compartidos aceptados.',
                    default => true,
                };
            }),
            new DemoCheck([DemoCheckpoint::Staffing], 'La oferta de salones alcanza para el horario', function (DemoContext $demo): true|string {
                $seeder = app(SchedulingAgreementsDemoSeeder::class);
                $missing = Campus::query()->whereIn('code', $demo->campuses)->orderBy('code')->get()
                    ->flatMap(fn (Campus $campus): array => $seeder->missingRooms($demo->term(), $campus))->all();

                return $missing === [] ? true : count($missing).' sesiones no tendrían salón sin choque, por ejemplo: '.implode('; ', array_slice($missing, 0, 3)).'.';
            }),
            new DemoCheck([DemoCheckpoint::Closing], 'Toda sesión presencial tiene salón, sin choques de salón (HC-02, HC-05, HC-06, HC-10, HC-11)', function (DemoContext $demo) use ($groups): true|string {
                $roomless = GroupSession::query()->whereIn('group_id', $groups($demo)->where('status', '!=', GroupStatus::Cancelled->value)->select('id'))
                    ->whereNull('room_id')->where('kind', '!=', SessionKind::Virtual->value)->count();
                $conflicts = ScheduleConflict::query()->whereIn('group_id', $groups($demo)->select('id'))
                    ->whereIn('rule', ConflictRuleCatalog::idsOf(ConflictRuleFamily::Rooms, ConflictRuleKind::Hard, RuleState::Blocks))->whereNull('resolved_at')->count();

                return match (true) {
                    $roomless > 0 => "{$roomless} sesiones presenciales sin salón.",
                    $conflicts > 0 => "{$conflicts} choques de salón.",
                    default => true,
                };
            }),
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::Scheduling), 'Ningún grupo de materia o plan inactivo ni de carrera no ofrecida (HC-13)', function (DemoContext $demo) use ($groups): true|string {
                $conflicts = ScheduleConflict::query()->whereIn('group_id', $groups($demo)->select('id'))->where('rule', 'HC-13')->whereNull('resolved_at')->count();

                return $conflicts === 0 ? true : "{$conflicts} choques HC-13.";
            }),
            // Desde «asignacion», lo que deja el horario limpio (#338): todo grupo activo con horario y cero choques duros
            // vigentes (los pasos que cambian horarios, docentes o salones recalculan al terminar); en «asignacion»,
            // todavía sin docentes.
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::Staffing), 'Todo grupo activo tiene horario', fn (DemoContext $demo): true|string => ($missing = $groups($demo)->where('status', '!=', GroupStatus::Cancelled)->whereDoesntHave('sessions')->count()) === 0
                ? true
                : "{$missing} grupos activos sin horario."),
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::Staffing), 'Cero choques duros', function (DemoContext $demo) use ($groups): true|string {
                $hard = ScheduleConflict::query()->whereIn('group_id', $groups($demo)->select('id'))
                    ->where('severity', ConflictSeverity::Hard)->whereNull('resolved_at')
                    ->get(['rule'])->countBy('rule');

                return $hard->isEmpty()
                    ? true
                    : 'Choques duros: '.$hard->map(fn (int $count, string $rule): string => "{$rule} ({$count})")->implode(', ').'.';
            }),
            new DemoCheck([DemoCheckpoint::Staffing], 'Ningún grupo tiene docente todavía', fn (DemoContext $demo): true|string => ($assigned = $groups($demo)->where('status', '!=', GroupStatus::Cancelled)->whereNotNull('teacher_id')->count()) === 0
                ? true
                : "{$assigned} grupos ya tienen docente."),
        ];
    }

    public function activityAttributes(): array
    {
        return [
            Group::class => ['status' => ['Estado del grupo', GroupStatus::class], 'close_justification' => 'Justificación del cierre', 'notes' => 'Notas'],
            GroupSession::class => ['kind' => ['Tipo de sesión', SessionKind::class]],
        ];
    }
}
