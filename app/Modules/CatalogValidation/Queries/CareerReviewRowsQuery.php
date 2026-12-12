<?php

namespace App\Modules\CatalogValidation\Queries;

use App\Modules\Academic\Enums\CareerLevel;
use App\Modules\Academic\Enums\StudyPlanStanding;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\CatalogValidation\Models\CatalogReview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Lo que la revisión de carreras de Servicios Escolares dice de cada una (CV20, 1.164): su departamento académico, nivel,
 * plan vigente, cuántos planes y alumnos activos tiene, en qué campus se ofrece y desde cuándo (el inicio de su primer
 * plan); los planes de una con su tipo, su revisión y sus pendientes por colocar; y las cifras del tablero. Los
 * alumnos y los pendientes los dice StudyPlanFactsQuery.
 */
final class CareerReviewRowsQuery
{
    public function __construct(private readonly StudyPlanFactsQuery $facts, private readonly CatalogRecordsQuery $records) {}

    /**
     * @param  Collection<int, Career>  $careers
     * @return array<string, array{department: ?string, level: ?CareerLevel, current_plan: ?string, plans: int, active_students: int, campuses: list<string>, since: ?CarbonImmutable}>
     */
    public function rows(Collection $careers): array
    {
        $ids = $careers->map->getKey()->all();

        if ($ids === []) {
            return [];
        }

        $departments = Department::query()->whereIn('id', $careers->pluck('department_id')->unique()->all())->pluck('name', 'id');
        $plans = StudyPlan::query()->whereIn('career_id', $ids)->get(['id', 'career_id', 'code', 'is_current', 'valid_from'])->groupBy('career_id');
        $campuses = CareerCampus::query()->whereIn('career_id', $ids)->where('is_active', true)->with('campus:id,code')->get()->groupBy('career_id');
        $students = $this->facts->activeStudentsByCareer();

        return $careers->mapWithKeys(function (Career $career) use ($plans, $campuses, $students, $departments): array {
            $its = $plans->get($career->getKey(), collect());
            $since = $its->pluck('valid_from')->filter()->min();

            return [$career->getKey() => [
                'department' => $departments[$career->department_id] ?? null,
                'level' => $career->level,
                'current_plan' => $its->firstWhere('is_current', true)?->code,
                'plans' => $its->count(),
                'active_students' => $students[$career->getKey()] ?? 0,
                'campuses' => $campuses->get($career->getKey(), collect())->map(fn (CareerCampus $offering): string => (string) $offering->campus?->code)->filter()->sort()->values()->all(),
                'since' => $since === null ? null : CarbonImmutable::parse($since),
            ]];
        })->all();
    }

    /**
     * Los planes de la carrera, por clave: su tipo, si la revisión los exige (CV21), sus alumnos activos, sus pendientes
     * por colocar y quién y cuándo los marcó en la revisión de planes (`$plansReview`; sin ella, sin marca).
     *
     * @return list<array{id: string, code: string, standing: StudyPlanStanding, is_active: bool, required: bool, active_students: int, pending: int, mark: ?array{by: ?string, at: CarbonImmutable}}>
     */
    public function plansOf(Career $career, ?CatalogReview $plansReview): array
    {
        $plans = $career->studyPlans()->orderBy('code')->get();
        $ids = $plans->map->getKey()->all();
        $required = array_flip($this->facts->withActiveStudentsIds());
        $students = $this->facts->activeStudents();
        $pending = $this->facts->pendingPlacements($ids);
        $marks = $plansReview === null ? [] : $this->records->marksOf($plansReview, $ids);

        return $plans->map(fn (StudyPlan $plan): array => [
            'id' => $plan->getKey(),
            'code' => $plan->code,
            'standing' => StudyPlanStanding::of($plan),
            'is_active' => (bool) $plan->is_active,
            'required' => isset($required[$plan->getKey()]),
            'active_students' => $students[$plan->getKey()] ?? 0,
            'pending' => $pending[$plan->getKey()] ?? 0,
            'mark' => $marks[$plan->getKey()] ?? null,
        ])->all();
    }

    /**
     * Las cifras de la tarjeta de carreras: las activas y las de cada nivel, de las carreras sin borrar.
     *
     * @return array{active: int, licenciatura: int, posgrado: int}
     */
    public function summary(): array
    {
        $careers = Career::query();

        return [
            'active' => (clone $careers)->where('is_active', true)->count(),
            'licenciatura' => (clone $careers)->where('level', CareerLevel::Licenciatura->value)->count(),
            'posgrado' => (clone $careers)->where('level', CareerLevel::Posgrado->value)->count(),
        ];
    }
}
