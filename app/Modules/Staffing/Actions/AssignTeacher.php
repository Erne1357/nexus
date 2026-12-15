<?php

namespace App\Modules\Staffing\Actions;

use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Rules\LoadEditability;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\Violation;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Queries\SelectionGroupsQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asigna el docente de un grupo y deja la asignación en el historial (HC-16; ADR-0020).
 *
 * En una transacción bloquea el grupo y exige que la carga de su departamento esté en `staffing` o `adjusting`
 * (confirmado el 7 de noviembre de 2026), el docente activo y que las reglas duras del docente pasen (HC-01 y HC-09 por
 * ScheduleValidator::checkTeacher; el motivo no las salva, supuesto por confirmar). HC-08 ya no veta (tarea 1.50,
 * confirmado el 26 de noviembre de 2026): pasar la banda de horas frente a grupo se permite y queda como aviso, con el
 * oficio de conformidad del docente pendiente; handleWithNotice() devuelve ese aviso, el mismo que dio checkTeacher. HC-16: si el docente no
 * ocupa el primer lugar del ranking del grupo, o no está en él, exige un motivo. Asignar al docente vigente no cambia
 * nada y devuelve su asignación (supuesto por confirmar). Si no, escribe con RecordTeacherAssignment: reemplaza la
 * asignación vigente, cambia `groups.teacher_id` con SetGroupTeacher, crea la nueva fila y deja bitácora con el lugar y
 * el motivo. Quién puede lo decide GroupTeacherAssignmentPolicy::create antes de llamarla.
 *
 * VC-06: al asignar avisa al docente nuevo y, si reemplaza a otro, también al que pierde el grupo
 * (NotifyTeacherAssignmentChange; no avisa si el actor es el propio docente). Con `notify: false` no avisa a nadie: lo
 * usan los paquetes de datos y los datos de demostración.
 *
 * Con una selección viva (publicada, en curso o en ronda extra) o ya terminada que incluye la carga del grupo, el orden
 * de selección reemplaza al ranking: HC-16 no se exige (diseño 1.33, 6.7, supuesto por confirmar; ya terminada, decisión
 * del coordinador del riel del 24 de noviembre de 2026). Sin motivo, el historial guarda SELECTION_REASON: la base exige
 * un motivo cuando el docente no es el primer lugar (`group_teacher_assignments_hc16_check`).
 */
final class AssignTeacher
{
    public const string SELECTION_REASON = 'Asignación durante la orden de selección';

    public function __construct(
        private readonly RecordTeacherAssignment $record,
        private readonly SelectionGroupsQuery $groups,
        private readonly NotifyTeacherAssignmentChange $notify,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Group $group, Teacher $teacher, User $actor, ?string $reason = null, bool $notify = true): GroupTeacherAssignment
    {
        return $this->handleWithNotice($group, $teacher, $actor, $reason, $notify)[0];
    }

    /**
     * Lo mismo que handle(), con el aviso de HC-08 (tarea 1.50) que dio checkTeacher al asignar: «Ana Pérez pasa su banda
     * de horas frente a grupo (…). Sus horas extra quedan como honorarios por autorizar (jefe de depto).», o null si no pasa su banda o
     * si el docente ya era el del grupo.
     *
     * @return array{0: GroupTeacherAssignment, 1: ?string}
     *
     * @throws ValidationException
     */
    public function handleWithNotice(Group $group, Teacher $teacher, User $actor, ?string $reason = null, bool $notify = true): array
    {
        $reason = filled($reason) ? trim($reason) : null;

        $editability = app(LoadEditability::class);

        return $editability->guard(fn (): array => DB::transaction(function () use ($group, $teacher, $actor, $reason, $editability, $notify): array {
            $load = $editability->lockLoad($group);
            $group->setRawAttributes($group->newQuery()->lockForUpdate()->findOrFail($group->getKey())->getAttributes(), sync: true);

            $this->ensureLoadAllowsChanges($load);

            $current = GroupTeacherAssignment::query()->current()->where('group_id', $group->id)->lockForUpdate()->first();

            if ($current !== null && $group->teacher_id === $teacher->id && $current->teacher_id === $teacher->id) {
                return [$current, null];
            }

            if (! $teacher->is_active || $teacher->trashed()) {
                throw ValidationException::withMessages(['teacher' => 'El docente no está activo.']);
            }

            [$position, $size] = $this->record->rankingPosition($group, $teacher);
            $inSelection = $this->groups->liveSelectionFor($load) !== null;

            // HC-16: el orden de una selección viva o ya terminada de la carga reemplaza al ranking.
            if ($position !== 1 && ($inSelection || $this->groups->finishedSelectionFor($load) !== null)) {
                $reason ??= self::SELECTION_REASON;
            }

            if ($position !== 1 && $reason === null) {
                throw ValidationException::withMessages(['reason' => $position === null
                    ? 'No está en el ranking del grupo: escribe el motivo (HC-16).'
                    : "Ocupa el lugar {$position} de {$size}: escribe por qué no eliges al primer lugar (HC-16)."]);
            }

            $validator = app(ScheduleValidator::class);
            $validator->forget();
            $result = $validator->checkTeacher($group, $teacher);

            if ($result->hasHard()) {
                // Solo los choques duros: los avisos (HC-08, honorarios por autorizar) no son el motivo del veto.
                throw ValidationException::withMessages(['teacher' => array_values(array_map(fn (Violation $violation): string => $violation->message, array_filter($result->violations(), fn (Violation $violation): bool => $violation->severity === ConflictSeverity::Hard)))]);
            }

            // Avisos blandos que se muestran al asignar: HC-08 (oficio pendiente) y HC-24 (más de 3 materias distintas).
            $notice = implode(' ', array_filter([$result->forRule('HC-08')[0]->message ?? null, $result->forRule('HC-24')[0]->message ?? null])) ?: null;

            $assignment = $this->record->handle($group, $teacher, $actor, $reason, $position, $size);

            if ($notify) {
                $this->notify->handle($group, $load, $teacher->id, $actor, true, null);

                if ($current !== null && $current->teacher_id !== $teacher->id) {
                    // El texto genérico de la selección no es un motivo que mostrarle a quien pierde el grupo.
                    $this->notify->handle($group, $load, $current->teacher_id, $actor, false, $reason === self::SELECTION_REASON ? null : $reason, replaced: true);
                }
            }

            return [$assignment, $notice];
        }), 'group');
    }

    /**
     * @throws ValidationException
     */
    private function ensureLoadAllowsChanges(?AcademicLoad $load): void
    {
        if ($load === null || ! $load->status->acceptsTeacherAssignment()) {
            $label = $load?->status->label() ?? 'sin carga';

            throw ValidationException::withMessages(['group' => "La carga está en {$label}: los docentes se asignan en Asignación, Ajustes o Re-análisis."]);
        }
    }
}
