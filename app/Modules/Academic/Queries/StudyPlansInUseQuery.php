<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Contracts\ActiveStudyPlans;
use App\Modules\Academic\Models\StudyPlan;

/**
 * Los planes de estudio en uso (CV20): sin borrar y activos o con al menos un alumno activo. Un plan o una carrera
 * inactivos solo cierran el nuevo ingreso; quien ya lo cursa lo conserva y sus materias se siguen ofreciendo,
 * programando, proyectando y validando. Sin el módulo de alumnos (el contrato no decide) cuentan todos los sin borrar.
 * Memoriza por instancia y AcademicServiceProvider lo liga `scoped`: una lectura por petición.
 */
final class StudyPlansInUseQuery
{
    /** @var list<string>|null */
    private ?array $ids = null;

    public function __construct(private readonly ActiveStudyPlans $activePlans) {}

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        if ($this->ids !== null) {
            return $this->ids;
        }

        $withStudents = $this->activePlans->ids();

        return $this->ids = StudyPlan::query()
            ->when($withStudents !== null, fn ($plans) => $plans->where(fn ($in) => $in->where('is_active', true)->orWhereIn('id', $withStudents)))
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->values()
            ->all();
    }

    public function contains(string $planId): bool
    {
        return in_array($planId, $this->ids(), true);
    }
}
