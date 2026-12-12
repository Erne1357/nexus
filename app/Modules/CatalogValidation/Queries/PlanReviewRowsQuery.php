<?php

namespace App\Modules\CatalogValidation\Queries;

use App\Modules\Academic\Enums\StudyPlanStanding;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Queries\TextSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lo que la revisión de planes de Servicios Escolares dice de cada plan (CV21, 1.165): la lista agrupada por nombre de
 * carrera con lo obligatorio primero (RE2: tiene al menos un alumno activo, activo o no, RE12), los hechos de cada plan
 * (tipo, obligatorio, alumnos, materias, por colocar) y las cifras de los segmentos Obligatorios · Opcionales · Todos.
 * Los alumnos y los pendientes los dice StudyPlanFactsQuery; no hay marca por materia (RE10).
 */
final class PlanReviewRowsQuery
{
    public function __construct(private readonly CatalogContentsQuery $contents, private readonly StudyPlanFactsQuery $facts) {}

    /**
     * Una página de planes por nombre de carrera, los obligatorios primero y luego por clave, con su carrera.
     * `$scope`: `obligatorios`, `opcionales`, `con-observacion` (con una observación abierta) o `todos`; `$standing`: vacío, `vigente`, `especialidad` o `historico`;
     * `$state`: vacío, `por-revisar` (exigidos sin marca: activos y obligatorios), `revisados` o `inactivos`. La búsqueda es por clave del plan o
     * nombre de la carrera; un id de carrera que no es uuid no deja ninguno.
     *
     * @return LengthAwarePaginator<int, StudyPlan>
     */
    public function page(CatalogReview $review, string $search, string $scope, string $careerId, string $standing, string $state, int $perPage, string $departmentId = '', ?array $onlyIds = null): LengthAwarePaginator
    {
        $required = $this->facts->withActiveStudentsIds();
        $query = $this->filtered($review, $search, $scope, $careerId, $standing, $state, $departmentId, $onlyIds)->with('career')->orderBy('careers.name');

        if ($required === []) {
            $query->orderBy('study_plans.code');
        } else {
            $query->orderByRaw('case when study_plans.id in ('.implode(',', array_fill(0, count($required), '?')).') then 0 else 1 end', $required)->orderBy('study_plans.code');
        }

        return $query->paginate($perPage);
    }

    /**
     * Los ids de los planes que «Elegir los N por revisar» marca (CV7, CV21, RE5): exigidos (RE12: también los
     * desactivados con alumnos), sin marca y sin materias por colocar, dentro de lo que la lista deja ver (los mismos
     * filtros de page()), por clave y hasta `$limit`.
     *
     * @return list<string>
     */
    public function pendingIds(CatalogReview $review, string $search, string $scope, string $careerId, string $standing, string $state, int $limit = 500, string $departmentId = '', ?array $onlyIds = null): array
    {
        $ids = $this->filtered($review, $search, $scope, $careerId, $standing, $state, $departmentId, $onlyIds)->reorder()
            ->whereIn('study_plans.id', $this->contents->requiredQuery($review)->select('study_plans.id'))
            ->whereNotIn('study_plans.id', $review->marks()->select('record_id'))
            ->orderBy('study_plans.code')
            ->limit($limit)
            ->pluck('study_plans.id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        return array_values(array_diff($ids, array_keys($this->facts->pendingPlacements($ids))));
    }

    /**
     * Cuántos planes tiene cada carrera dada dentro de lo que la lista deja ver (todas las páginas), por id de carrera.
     *
     * @param  list<string>  $careerIds
     * @return array<string, int>
     */
    public function groupSizes(CatalogReview $review, array $careerIds, string $scope, string $search = '', string $careerId = '', string $standing = '', string $state = '', string $departmentId = '', ?array $onlyIds = null): array
    {
        return $this->filtered($review, $search, $scope, $careerId, $standing, $state, $departmentId, $onlyIds)->reorder()
            ->whereIn('study_plans.career_id', $careerIds)
            ->select(['study_plans.career_id'])
            ->selectRaw('count(*) as total')
            ->groupBy('study_plans.career_id')
            ->toBase()
            ->pluck('total', 'career_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Los planes de la revisión con los filtros de la barra, sin orden: la base de page(), pendingIds() y groupSizes().
     *
     * @return Builder<StudyPlan>
     */
    private function filtered(CatalogReview $review, string $search, string $scope, string $careerId, string $standing, string $state, string $departmentId = '', ?array $onlyIds = null): Builder
    {
        $required = $this->facts->withActiveStudentsIds();
        $query = $this->base($review);

        TextSearch::apply($query, ['study_plans.code', 'careers.name'], $search);

        match ($scope) {
            'obligatorios' => $query->whereIn('study_plans.id', $required),
            'opcionales' => $query->whereNotIn('study_plans.id', $required),
            'con-observacion' => $query->whereIn('study_plans.id', $this->openFlagged($review)),
            default => null,
        };

        // CV15: el departamento del plan es el de su carrera; un id que no es uuid no deja ninguno.
        if ($departmentId !== '') {
            Str::isUuid($departmentId) ? $query->where('careers.department_id', $departmentId) : $query->whereRaw('false');
        }

        if ($onlyIds !== null) {
            $query->whereIn('study_plans.id', $onlyIds);
        }

        if ($careerId !== '') {
            Str::isUuid($careerId) ? $query->where('study_plans.career_id', $careerId) : $query->whereRaw('false');
        }

        match ($standing) {
            StudyPlanStanding::Current->value => $query->where('study_plans.is_current', true),
            StudyPlanStanding::Historical->value => $query->where('study_plans.is_current', false)->where('study_plans.is_historical', true),
            StudyPlanStanding::Variant->value => $query->where('study_plans.is_current', false)->where('study_plans.is_historical', false),
            default => null,
        };

        match ($state) {
            'por-revisar' => $query->whereIn('study_plans.id', $this->contents->requiredQuery($review)->select('study_plans.id'))->whereNotIn('study_plans.id', $review->marks()->select('record_id')),
            'revisados' => $query->whereIn('study_plans.id', $review->marks()->select('record_id')),
            'inactivos' => $query->where('study_plans.is_active', false),
            default => null,
        };

        return $query;
    }

    /**
     * Los hechos de cada plan dado, por id: su condición, si la revisión lo exige, sus alumnos activos, sus materias
     * visibles y sus pendientes por colocar.
     *
     * @param  Collection<int, StudyPlan>  $plans
     * @return array<string, array{standing: StudyPlanStanding, required: bool, active_students: int, subjects: int, pending: int}>
     */
    public function rows(Collection $plans): array
    {
        $ids = $plans->map->getKey()->all();

        if ($ids === []) {
            return [];
        }

        $required = array_flip($this->facts->withActiveStudentsIds());
        $students = $this->facts->activeStudents();
        $subjects = $this->facts->subjectCounts($ids);
        $pending = $this->facts->pendingPlacements($ids);

        return $plans->mapWithKeys(fn (StudyPlan $plan): array => [$plan->getKey() => [
            'standing' => StudyPlanStanding::of($plan),
            'required' => isset($required[$plan->getKey()]),
            'active_students' => $students[$plan->getKey()] ?? 0,
            'subjects' => $subjects[$plan->getKey()] ?? 0,
            'pending' => $pending[$plan->getKey()] ?? 0,
        ]])->all();
    }

    /**
     * Cuántos planes de la revisión tienen una observación abierta (el segmento «Con observación»), sea o no obligatorio.
     */
    public function flaggedCount(CatalogReview $review): int
    {
        return $this->base($review)->whereIn('study_plans.id', $this->openFlagged($review))->count();
    }

    /**
     * Los ids de plan con observación abierta en la revisión, como subconsulta.
     */
    private function openFlagged(CatalogReview $review): QueryBuilder
    {
        return $review->flags()->whereNull('resolved_at')->where('flaggable_type', (new StudyPlan)->getMorphClass())->select('flaggable_id')->toBase();
    }

    /**
     * Cuántos planes tiene cada segmento: los obligatorios (RE12), los opcionales y todos.
     *
     * @return array{obligatorios: int, opcionales: int, todos: int}
     */
    public function counts(CatalogReview $review): array
    {
        $required = $this->facts->withActiveStudentsIds();
        $all = $this->base($review)->count();
        $obligatorios = $required === [] ? 0 : $this->base($review)->whereIn('study_plans.id', $required)->count();

        return ['obligatorios' => $obligatorios, 'opcionales' => $all - $obligatorios, 'todos' => $all];
    }

    /**
     * Las carreras de los planes de la revisión, por nombre, para el filtro «Carrera».
     *
     * @return list<array{id: string, name: string}>
     */
    public function careerOptions(CatalogReview $review): array
    {
        return Career::query()
            ->whereIn('id', $this->base($review)->reorder()->select('study_plans.career_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Career $career): array => ['id' => $career->id, 'name' => $career->name])
            ->all();
    }

    /**
     * @return Builder<StudyPlan>
     */
    private function base(CatalogReview $review): Builder
    {
        return $this->contents->query($review)->reorder()
            ->join('careers', 'careers.id', '=', 'study_plans.career_id')
            ->select('study_plans.*');
    }
}
