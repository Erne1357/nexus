<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Rules\LoadEditability;
use Illuminate\Support\Collection;

/**
 * GD-01: a qué departamentos se puede pasar un grupo para que lo imparta. Los activos con carga en el periodo y la
 * modalidad del grupo en un estado donde se edita el horario (LoadEditability::SCHEDULE_EDITABLE), más el de la materia
 * (volver al de omisión), primero el de la materia y luego el de la carrera dueña, y los demás por nombre. Por qué no se
 * puede cambiar (el grupo tiene docente o está cancelado) lo dice blockedReason(). SetGroupTeachingDepartment revisa lo
 * mismo al guardar.
 */
final class TeachingDepartmentOptionsQuery
{
    /**
     * @return Collection<int, Department>
     */
    public function for(Group $group): Collection
    {
        $withLoad = AcademicLoad::query()
            ->where('term_id', $group->term_id)
            ->where('modality_id', $group->modality_id)
            ->whereIn('status', array_map(fn (LoadStatus $status): string => $status->value, LoadEditability::SCHEDULE_EDITABLE))
            ->select('department_id');

        $careerDepartment = Career::withTrashed()->whereKey($group->owner_career_id)->value('department_id');

        return Department::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereIn('id', $withLoad)->orWhere('id', $group->department_id))
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->sortBy(fn (Department $department): int => match ($department->getKey()) {
                $group->department_id => 0,
                $careerDepartment => 1,
                default => 2,
            })
            ->values();
    }

    /**
     * Si el departamento que imparte el grupo se puede cambiar hoy, o por qué no.
     */
    public static function blockedReason(Group $group): ?string
    {
        return match (true) {
            $group->status === GroupStatus::Cancelled => "El grupo {$group->code} está cancelado.",
            $group->teacher_id !== null => 'Ya tiene docente: el departamento que lo imparte solo se cambia mientras no tenga (GD-01).',
            default => null,
        };
    }
}
