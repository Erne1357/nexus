<?php

namespace App\Modules\Scheduling\Actions\TeachingDepartment;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentMoved;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Queries\GroupQuotasQuery;
use App\Modules\Scheduling\Queries\TeachingDepartmentOptionsQuery;
use App\Modules\Scheduling\Rules\LoadEditability;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * GD-01: pone el departamento que imparte un grupo (por omisión, el de su materia). No sabe de puestos: quién lo cambia
 * lo decide la pantalla con GroupPolicy::setTeachingDepartment (la coordinación de la carrera dueña o el admin).
 *
 * En una transacción toma la carga de hoy y la del departamento nuevo (FOR SHARE) y relee el grupo con bloqueo, como
 * las Actions del editor, y exige:
 * - el grupo sin cancelar y sin docente (confirmado el 8 de diciembre de 2026);
 * - la carga de hoy editable en horario (LoadEditability, el borrador incluido; supuesto por confirmar);
 * - el departamento nuevo activo y con carga en el periodo y la modalidad del grupo, también editable (supuesto por
 *   confirmar): el grupo pasa a esa carga;
 * - ninguna sesión con salón ni acuerdo de grupo compartido vivo (supuesto por confirmar): el salón propio y el
 *   préstamo (HC-10) y los cupos de otras carreras (M12) se decidieron con el departamento de antes.
 *
 * Pasar al departamento de la materia guarda nulo (la omisión). Al mismo departamento no escribe ni avisa. Si cambia,
 * deja la bitácora con el departamento anterior y el nuevo, avisa dentro de la transacción con
 * GroupTeachingDepartmentMoved (Staffing pasa al nuevo las observaciones pendientes del grupo y quita su marca de
 * revisado) y después del commit con GroupTeachingDepartmentChanged: se recalculan los choques, el ranking de los dos
 * departamentos y se avisa a sus jefes.
 */
final class SetGroupTeachingDepartment
{
    public function __construct(
        private readonly LoadEditability $editability,
        private readonly GroupQuotasQuery $quotas,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Group $group, Department $department, User $actor): Group
    {
        return $this->editability->guard(fn (): Group => DB::transaction(function () use ($group, $department, $actor): Group {
            $this->editability->lockLoad($group);
            $this->editability->lockLoadOf($group->term_id, $group->modality_id, $department->getKey());
            $group->setRawAttributes($group->newQuery()->lockForUpdate()->findOrFail($group->getKey())->getAttributes(), sync: true);

            $from = $group->teachingDepartmentId();

            if ($from === $department->getKey()) {
                return $group;
            }

            $blocked = TeachingDepartmentOptionsQuery::blockedReason($group);

            if ($blocked !== null) {
                throw ValidationException::withMessages(['teaching_department' => $blocked]);
            }

            $this->editability->ensure($group, 'grupos', 'teaching_department', draft: true);
            $this->ensureTarget($group, $department);
            $this->ensureWithoutRooms($group);

            if ($this->quotas->hasLiveSharedGroup($group)) {
                throw ValidationException::withMessages(['teaching_department' => "El grupo {$group->code} tiene un acuerdo de grupo compartido propuesto o aceptado: resuélvelo antes de cambiar el departamento que lo imparte."]);
            }

            $to = $department->getKey();
            $group->update(['teaching_department_id' => $to === $group->department_id ? null : $to]);

            $names = Department::withTrashed()->whereKey([$from, $to])->pluck('name', 'id');

            activity()
                ->performedOn($group)
                ->causedBy($actor)
                ->event(ActivityEvent::Updated)
                ->withChanges(['attributes' => ['teaching_department_id' => $to], 'old' => ['teaching_department_id' => $from]])
                ->log("Cambió el departamento que imparte el grupo {$group->code} de {$names[$from]} a {$names[$to]}");

            GroupTeachingDepartmentMoved::dispatch($group->getKey(), $from, $to, $actor->getKey());
            GroupTeachingDepartmentChanged::dispatch($group->getKey(), $group->term_id, $group->modality_id, $group->department_id, $from, $to, $actor->getKey());

            return $group;
        }), 'teaching_department');
    }

    /**
     * El departamento nuevo está activo y su carga del periodo y la modalidad del grupo existe y se edita.
     *
     * @throws ValidationException
     */
    private function ensureTarget(Group $group, Department $department): void
    {
        $department = Department::withTrashed()->findOrFail($department->getKey());

        if (! $department->is_active || $department->trashed()) {
            throw ValidationException::withMessages(['teaching_department' => "{$department->name} está inactivo: no puede impartir el grupo."]);
        }

        $this->editability->ensureLoad($group->term_id, $group->modality_id, $department->getKey(), 'grupos', 'teaching_department', draft: true);
    }

    /**
     * @throws ValidationException
     */
    private function ensureWithoutRooms(Group $group): void
    {
        $withRoom = $group->sessions()->whereNotNull('room_id')->count();

        if ($withRoom > 0) {
            throw ValidationException::withMessages(['teaching_department' => "El grupo {$group->code} tiene salón en {$withRoom} ".($withRoom === 1 ? 'sesión: quítalo' : 'sesiones: quítalos').' antes de cambiar el departamento que lo imparte.']);
        }
    }
}
