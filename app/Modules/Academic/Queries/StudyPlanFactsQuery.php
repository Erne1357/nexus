<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Contracts\ActiveStudyPlans;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los hechos de cada plan para la revisión de Servicios Escolares (1.163): alumnos activos, pendientes por colocar y
 * materias visibles. Los alumnos llegan por el contrato ActiveStudyPlans (Academic no conoce a Students); sin ese
 * módulo no hay conteos. Memoriza por instancia: es una Query normal, resuelta por petición, nunca un singleton (Octane).
 */
final class StudyPlanFactsQuery
{
    /** @var array<string, int>|null */
    private ?array $students = null;

    private bool $studentsKnown = false;

    /** @var array<string, int>|null */
    private ?array $byCareer = null;

    public function __construct(private readonly ActiveStudyPlans $activePlans, private readonly PendingPlacementsQuery $pending) {}

    /**
     * Alumnos con estatus `activo` por plan; vacío sin el módulo de alumnos.
     *
     * @return array<string, int>
     */
    public function activeStudents(): array
    {
        if ($this->students === null) {
            $counts = $this->activePlans->counts();
            $this->studentsKnown = $counts !== null;
            $this->students = $counts ?? [];
        }

        return $this->students;
    }

    /**
     * Alumnos activos por carrera: la suma de sus planes sin borrar.
     *
     * @return array<string, int>
     */
    public function activeStudentsByCareer(): array
    {
        if ($this->byCareer !== null) {
            return $this->byCareer;
        }

        $counts = $this->activeStudents();
        $careers = $counts === [] ? [] : StudyPlan::query()->whereKey(array_keys($counts))->pluck('career_id', 'id');
        $byCareer = [];

        foreach ($counts as $planId => $total) {
            if (isset($careers[$planId])) {
                $byCareer[$careers[$planId]] = ($byCareer[$careers[$planId]] ?? 0) + $total;
            }
        }

        return $this->byCareer = $byCareer;
    }

    /**
     * Los planes que la revisión exige (CV21, RE12): sin borrar y con al menos un alumno activo, estén activos o no.
     * Sin el módulo de alumnos, todos los activos.
     *
     * @return list<string>
     */
    public function withActiveStudentsIds(): array
    {
        $counts = $this->activeStudents();

        if (! $this->studentsKnown) {
            return StudyPlan::query()->where('is_active', true)->pluck('id')->map(fn ($id): string => (string) $id)->all();
        }

        if ($counts === []) {
            return [];
        }

        return StudyPlan::query()->whereKey(array_keys($counts))->pluck('id')->map(fn ($id): string => (string) $id)->all();
    }

    /**
     * Pendientes por colocar sin resolver (D18) de planes sin borrar, también los históricos.
     *
     * @param  list<string>|null  $planIds
     * @return array<string, int>
     */
    public function pendingPlacements(?array $planIds = null): array
    {
        if ($planIds === []) {
            return [];
        }

        $counts = $this->pending->countsByPlan(withHistorical: true);

        return $planIds === null ? $counts : array_intersect_key($counts, array_flip($planIds));
    }

    /**
     * Lugares visibles por plan: filas de la retícula sin quitar, de materias sin borrar.
     *
     * @param  list<string>|null  $planIds
     * @return array<string, int>
     */
    public function subjectCounts(?array $planIds = null): array
    {
        if ($planIds === []) {
            return [];
        }

        return StudyPlanSubject::query()
            ->whereHas('subject')
            ->when($planIds !== null, fn ($query) => $query->whereIn('study_plan_id', $planIds))
            ->selectRaw('study_plan_id, count(*) as total')
            ->groupBy('study_plan_id')
            ->pluck('total', 'study_plan_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Las materias sueltas: sin borrar, sin lugar en la retícula de ningún plan sin borrar y sin pendiente sin resolver en un plan sin borrar.
     * Con `$subjectIds`, solo entre esas.
     *
     * @param  list<string>|null  $subjectIds
     * @return list<string>
     */
    public function looseSubjectIds(?array $subjectIds = null): array
    {
        if ($subjectIds === []) {
            return [];
        }

        return $this->looseScope(Subject::query()->when($subjectIds !== null, fn ($query) => $query->whereIn('subjects.id', $subjectIds)))
            ->pluck('subjects.id')
            ->map(fn ($id): string => (string) $id)
            ->all();
    }

    /**
     * La definición única de «sin lugar»: las materias sin fila de retícula sin quitar en un plan sin borrar.
     *
     * @param  Builder<Subject>  $subjects
     * @return Builder<Subject>
     */
    public function unplacedScope(Builder $subjects): Builder
    {
        return $subjects->whereNotExists(fn ($query) => $query->selectRaw('1')->from('study_plan_subjects')
            ->join('study_plans', 'study_plans.id', '=', 'study_plan_subjects.study_plan_id')
            ->whereColumn('study_plan_subjects.subject_id', 'subjects.id')
            ->whereNull('study_plan_subjects.deleted_at')
            ->whereNull('study_plans.deleted_at'));
    }

    /**
     * Subconsulta de «espera lugar»: pendiente sin resolver de la materia de la consulta exterior en un plan sin borrar;
     * con `$planIds`, solo en esos planes. Para `whereExists` / `whereNotExists`.
     *
     * @param  ?list<string>  $planIds
     */
    public function waitingClosure(?array $planIds = null): Closure
    {
        return fn ($query) => $query->selectRaw('1')->from('study_plan_subject_pendings')
            ->join('study_plans as pending_plans', 'pending_plans.id', '=', 'study_plan_subject_pendings.study_plan_id')
            ->whereColumn('study_plan_subject_pendings.subject_id', 'subjects.id')
            ->whereNull('study_plan_subject_pendings.resolved_at')
            ->whereNull('pending_plans.deleted_at')
            ->when($planIds !== null, fn ($inner) => $inner->whereIn('study_plan_subject_pendings.study_plan_id', $planIds));
    }

    /**
     * Las materias sueltas como consulta: sin lugar y sin pendiente sin resolver.
     *
     * @param  Builder<Subject>  $subjects
     * @return Builder<Subject>
     */
    public function looseScope(Builder $subjects): Builder
    {
        return $this->unplacedScope($subjects)->whereNotExists($this->waitingClosure());
    }
}
