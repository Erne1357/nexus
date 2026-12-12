<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Contracts\ActiveStudyPlans;
use App\Modules\Academic\Models\StudyPlan;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los planes de estudio en uso (CV20): sin borrar y activos o con al menos un alumno activo. Un plan o una carrera
 * inactivos solo cierran el nuevo ingreso; quien ya lo cursa lo conserva y sus materias se siguen ofreciendo,
 * programando, proyectando y validando. Sin el módulo de alumnos (el contrato no decide) cuentan todos los sin borrar.
 * No memoriza: `query()` es una subconsulta que se mete en el SQL de quien la usa (cero consultas extra) e `ids()` es
 * una sola consulta.
 */
final class StudyPlansInUseQuery
{
    public function __construct(private readonly ActiveStudyPlans $activePlans) {}

    /**
     * Los ids de los planes en uso, para `whereIn('study_plans.id', $query)`.
     *
     * @return Builder<StudyPlan>
     */
    public function query(): Builder
    {
        $withStudents = $this->activePlans->planIdsQuery();

        return StudyPlan::query()
            ->select('study_plans.id')
            ->when($withStudents !== null, fn (Builder $plans) => $plans->where(fn (Builder $in) => $in->where('study_plans.is_active', true)->orWhereIn('study_plans.id', $withStudents)));
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return $this->query()->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
    }
}
