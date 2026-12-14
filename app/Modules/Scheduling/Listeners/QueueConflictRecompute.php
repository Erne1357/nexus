<?php

namespace App\Modules\Scheduling\Listeners;

use App\Modules\Academic\Events\SubjectUpdated;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Events\LoadTransitioned;
use App\Modules\Core\Events\ModalityUpdated;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Events\SettingsUpdated;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use App\Modules\Facilities\Events\RoomBlockAdded;
use App\Modules\Facilities\Events\RoomBlockRemoved;
use App\Modules\Facilities\Events\RoomUpdated;
use App\Modules\Faculty\Events\AvailabilityChanged;
use App\Modules\Faculty\Events\ExternalLoadChanged;
use App\Modules\Faculty\Events\HourAllowanceChanged;
use App\Modules\Faculty\Events\PositionChanged;
use App\Modules\Faculty\Events\TeachingHoursChanged;
use App\Modules\Scheduling\Events\GroupCancelled;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Events\GroupsCreated;
use App\Modules\Scheduling\Events\GroupTeacherChanged;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use App\Modules\Scheduling\Jobs\RecomputeScheduleConflicts;
use App\Modules\Scheduling\Queries\ConflictRecomputeTargetsQuery;

/**
 * Encola el recálculo de choques (RecomputeScheduleConflicts) de cada carga (periodo y modalidad, M1) que cambió
 * (tarea 3.2: «el job recalcula al guardar sesión, docente o salón»): los eventos de Scheduling, los de salones de Facilities y los de docentes de
 * Faculty, que están a la izquierda en el mapa, y el cambio del perfil de una modalidad de Core (ModalityUpdated con
 * `settings`: HC-04 y HC-12 lo leen), la configuración de los choques (RuleSettingsChanged y los parámetros de
 * SettingsUpdated, RC-01) y una carga que sale de Publicada (C12), en sus periodos abiertos que no han terminado. Todos salen después del commit, así
 * que el job lee lo guardado.
 */
final class QueueConflictRecompute
{
    public function __construct(private readonly ConflictRecomputeTargetsQuery $targets) {}

    public function handle(object $event): void
    {
        $targets = match (true) {
            $event instanceof GroupsCreated, $event instanceof GroupTeachingDepartmentChanged => [[$event->termId, $event->modalityId]],
            $event instanceof GroupScheduleChanged, $event instanceof GroupCancelled => $this->targets->forGroup($event->group, [$event->group->teacher_id]),
            $event instanceof GroupTeacherChanged => $this->targets->forGroup($event->group, [$event->oldTeacherId, $event->newTeacherId]),
            $event instanceof RoomUpdated => $this->targets->forRoom($event->room),
            $event instanceof RoomBlockAdded, $event instanceof RoomBlockRemoved => $this->targets->forRoom($event->block->room, $event->block->term_id),
            $event instanceof AvailabilityChanged => $this->targets->forTeacher($event->teacher->id, $event->term->id),
            $event instanceof ExternalLoadChanged => $this->targets->forTeacher($event->load->teacher_id, $event->load->term_id),
            $event instanceof HourAllowanceChanged => $this->targets->forTeacher($event->allowance->teacher_id, $event->allowance->term_id),
            $event instanceof PositionChanged => $this->targets->forTeacher($event->position->teacher_id),
            $event instanceof TeachingHoursChanged => $this->targets->forTeachers($event->teacherIds, $event->termId),
            $event instanceof ModalityUpdated => in_array('settings', $event->changed, true) ? $this->targets->forModality($event->modality) : [],
            // PL-02: si las horas de la materia cuentan en la carga del docente cambia HC-08 de quienes la dan.
            $event instanceof SubjectUpdated => in_array('counts_teacher_hours', $event->changed, true) ? $this->targets->forSubject($event->subject->id) : [],
            // RC-01: el estado o un parámetro de un choque cambió; toda carga viva se recalcula (las publicadas no, RC-05).
            $event instanceof RuleSettingsChanged => $this->targets->forOpenLoads(),
            $event instanceof SettingsUpdated => array_intersect($event->keys, self::ruleParameterKeys()) === [] ? [] : $this->targets->forOpenLoads(),
            // C12: una carga publicada que sale de Publicada pasa de su foto a la configuración viva.
            $event instanceof LoadTransitioned => $event->from === LoadStatus::Published ? [[$event->load->term_id, $event->load->modality_id]] : [],
            default => [],
        };

        foreach ($targets as [$termId, $modalityId]) {
            RecomputeScheduleConflicts::dispatch($termId, $modalityId);
        }
    }

    /**
     * Las llaves de `settings` que leen los choques (los parámetros del catálogo).
     *
     * @return list<string>
     */
    private static function ruleParameterKeys(): array
    {
        return array_values(array_unique(array_merge(...array_map(
            fn (ConflictRuleDefinition $definition): array => $definition->parameters,
            array_values(ConflictRuleCatalog::all()),
        ))));
    }
}
