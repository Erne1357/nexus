<?php

namespace App\Modules\Staffing\Actions;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Scheduling\Models\Group;

/**
 * Calcula en el momento, sin la cola, el ranking docente de un periodo (RankGroups): cada departamento con grupos en cada
 * modalidad, con los grupos de todos sus campus (M1), o solo la modalidad y el departamento indicados. Lo usan
 * `staffing:rank` y el tipo de operación `staffing.recompute_term` de los paquetes de datos. Tabla derivada: sin
 * bitácora.
 */
final class RankTermGroups
{
    public function __construct(private readonly RankGroups $rank) {}

    /**
     * @return int los grupos rankeados
     */
    public function handle(Term $term, ?Modality $modality = null, ?Department $department = null): int
    {
        $scopes = Group::query()
            ->where('term_id', $term->id)
            ->when($modality, fn ($query) => $query->where('modality_id', $modality->id))
            ->when($department, fn ($query) => $query->taughtBy($department->id))
            ->distinct()
            ->selectRaw('modality_id, '.Group::TEACHING_DEPARTMENT.' as department_id')
            ->toBase()
            ->get();
        $modalities = Modality::query()->whereIn('id', $scopes->pluck('modality_id')->unique()->all())->get()->keyBy('id');
        $departments = Department::query()->whereIn('id', $scopes->pluck('department_id')->unique()->all())->get()->keyBy('id');
        $total = 0;

        foreach ($scopes as $scope) {
            if ($modalities->has($scope->modality_id) && $departments->has($scope->department_id)) {
                $total += $this->rank->handle($term, $modalities[$scope->modality_id], $departments[$scope->department_id]);
            }
        }

        return $total;
    }
}
