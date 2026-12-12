<?php

namespace App\Modules\CatalogValidation\Queries;

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use Illuminate\Database\Eloquent\Builder;

/**
 * La revisión de Materias solo trae las que no tienen lugar en ningún plan (CV21, RE1): las demás se revisan con la
 * retícula de su plan (CV22). Una materia sin lugar está «por colocar» si espera lugar en un plan sin borrar (D18) y
 * «suelta» si no espera en ninguno (StudyPlanFactsQuery::looseSubjectIds es la misma definición). Se exigen las sueltas y
 * las que esperan en un plan obligatorio (RE12); las que solo esperan en planes opcionales se ven y no bloquean Validar.
 */
final class UnplacedSubjectsQuery
{
    public function __construct(private readonly StudyPlanFactsQuery $facts) {}

    /**
     * Las materias sin lugar en ningún plan sin borrar: sin filas de la retícula sin quitar en un plan sin borrar.
     *
     * @param  Builder<Subject>  $subjects
     * @return Builder<Subject>
     */
    public function unplaced(Builder $subjects): Builder
    {
        return $subjects->whereNotExists(fn ($query) => $query->selectRaw('1')->from('study_plan_subjects')
            ->join('study_plans', 'study_plans.id', '=', 'study_plan_subjects.study_plan_id')
            ->whereColumn('study_plan_subjects.subject_id', 'subjects.id')
            ->whereNull('study_plan_subjects.deleted_at')
            ->whereNull('study_plans.deleted_at'));
    }

    /**
     * Las materias con un pendiente sin resolver en un plan sin borrar; con `$planId`, en ese plan.
     *
     * @param  Builder<Subject>  $subjects
     * @return Builder<Subject>
     */
    public function waiting(Builder $subjects, ?string $planId = null): Builder
    {
        return $subjects->whereExists($this->waitingIn($planId === null ? null : [$planId]));
    }

    /**
     * Las materias sin lugar ni pendiente sin resolver.
     *
     * @param  Builder<Subject>  $subjects
     * @return Builder<Subject>
     */
    public function loose(Builder $subjects): Builder
    {
        return $this->unplaced($subjects)->whereNotExists($this->waitingIn(null));
    }

    /**
     * CV21: las materias activas sin lugar que se exigen: sueltas o con un pendiente sin resolver en uno de `$requiredPlanIds`.
     *
     * @param  Builder<Subject>  $subjects
     * @param  list<string>  $requiredPlanIds
     * @return Builder<Subject>
     */
    public function required(Builder $subjects, array $requiredPlanIds): Builder
    {
        return $this->unplaced($subjects)
            ->where('subjects.is_active', true)
            ->where(fn (Builder $either) => $either
                ->whereNotExists($this->waitingIn(null))
                ->when($requiredPlanIds !== [], fn (Builder $query) => $query->orWhereExists($this->waitingIn($requiredPlanIds))));
    }

    /**
     * Los lugares que esperan las materias dadas: un renglón por pendiente sin resolver en un plan sin borrar, los de
     * planes obligatorios primero y luego por clave de plan.
     *
     * @param  list<string>  $subjectIds
     * @return array<string, list<array{pending_id: string, plan_id: string, plan_code: string, required: bool, suggested_semester: ?int}>>
     */
    public function placesOf(array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }

        $required = array_flip($this->facts->withActiveStudentsIds());
        $places = array_fill_keys($subjectIds, []);

        StudyPlanSubjectPending::query()
            ->join('study_plans', 'study_plans.id', '=', 'study_plan_subject_pendings.study_plan_id')
            ->whereNull('study_plans.deleted_at')
            ->whereNull('study_plan_subject_pendings.resolved_at')
            ->whereIn('study_plan_subject_pendings.subject_id', $subjectIds)
            ->toBase()
            ->get(['study_plan_subject_pendings.id as pending_id', 'study_plan_subject_pendings.subject_id', 'study_plans.id as plan_id', 'study_plans.code as plan_code', 'study_plan_subject_pendings.suggested_semester'])
            ->each(function (object $row) use (&$places, $required): void {
                $places[$row->subject_id][] = [
                    'pending_id' => (string) $row->pending_id,
                    'plan_id' => (string) $row->plan_id,
                    'plan_code' => (string) $row->plan_code,
                    'required' => isset($required[$row->plan_id]),
                    'suggested_semester' => $row->suggested_semester === null ? null : (int) $row->suggested_semester,
                ];
            });

        foreach ($places as $id => $rows) {
            usort($rows, fn (array $a, array $b): int => [! $a['required'], $a['plan_code']] <=> [! $b['required'], $b['plan_code']]);
            $places[$id] = $rows;
        }

        return $places;
    }

    /**
     * Subconsulta: pendientes sin resolver de la materia de la consulta exterior en planes sin borrar; con `$planIds`, solo en esos.
     *
     * @param  ?list<string>  $planIds
     */
    private function waitingIn(?array $planIds): \Closure
    {
        return fn ($query) => $query->selectRaw('1')->from('study_plan_subject_pendings')
            ->join('study_plans as pending_plans', 'pending_plans.id', '=', 'study_plan_subject_pendings.study_plan_id')
            ->whereColumn('study_plan_subject_pendings.subject_id', 'subjects.id')
            ->whereNull('study_plan_subject_pendings.resolved_at')
            ->whereNull('pending_plans.deleted_at')
            ->when($planIds !== null, fn ($inner) => $inner->whereIn('study_plan_subject_pendings.study_plan_id', $planIds));
    }

    /**
     * Las opciones del filtro «Plan» de Materias: los planes sin borrar donde espera lugar alguna materia sin lugar, por clave.
     *
     * @return list<array{id: string, name: string}>
     */
    public function waitingPlanOptions(): array
    {
        return StudyPlan::query()
            ->whereIn('id', StudyPlanSubjectPending::query()
                ->whereNull('resolved_at')
                ->whereIn('subject_id', $this->unplaced(Subject::query())->select('subjects.id'))
                ->select('study_plan_id'))
            ->orderBy('code')
            ->get(['id', 'code'])
            ->map(fn (StudyPlan $plan): array => ['id' => $plan->id, 'name' => $plan->code])
            ->all();
    }
}
