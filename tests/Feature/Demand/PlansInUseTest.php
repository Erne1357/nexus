<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\Campus;
use App\Modules\Demand\Queries\ForecastScopeQuery;
use App\Modules\Students\Models\Student;

/*
| CV20: la proyección sigue con las materias de un plan inactivo con alumnos activos, pero un plan inactivo no recibe
| nuevo ingreso: no es el «plan vigente» de la materia aunque esté marcado como tal.
*/

it('CV20: la proyección incluye las materias de un plan inactivo con alumnos activos y la carrera inactiva que se sigue ofreciendo', function () {
    $campus = Campus::factory()->create();
    $career = Career::factory()->create(['is_active' => false]);
    CareerCampus::factory()->create(['career_id' => $career->id, 'campus_id' => $campus->id]);
    $kept = StudyPlan::factory()->inactive()->create(['career_id' => $career->id]);
    $closed = StudyPlan::factory()->inactive()->create(['career_id' => $career->id]);
    Student::factory()->for($kept)->create();
    $alive = Subject::factory()->create();
    $dead = Subject::factory()->create();
    placeInPlan($kept, $alive, 6);
    placeInPlan($closed, $dead, 2);
    $scope = app(ForecastScopeQuery::class);

    expect($scope->careers()->pluck('id')->all())->toBe([$career->id])
        ->and($scope->subjectsFor($career)->pluck('subject_id')->all())->toBe([$alive->id]);
});

it('CV20: el nuevo ingreso no cuenta un plan inactivo aunque esté marcado como vigente', function () {
    $career = Career::factory()->create();
    $plan = StudyPlan::factory()->inactive()->create(['career_id' => $career->id, 'is_current' => true]);
    Student::factory()->for($plan)->create();
    placeInPlan($plan, Subject::factory()->create(), 1);

    $row = app(ForecastScopeQuery::class)->subjectsFor($career)->sole();

    expect($row->current_plan_semester)->toBeNull();
});

it('CV20: una carrera inactiva no recibe nuevo ingreso aunque su plan vigente siga activo', function () {
    $career = Career::factory()->create(['is_active' => false]);
    $plan = StudyPlan::factory()->create(['career_id' => $career->id, 'is_current' => true, 'is_active' => true]);
    placeInPlan($plan, Subject::factory()->create(), 1);
    $active = Career::factory()->create();
    placeInPlan(StudyPlan::factory()->create(['career_id' => $active->id, 'is_current' => true, 'is_active' => true]), Subject::factory()->create(), 1);

    $scope = app(ForecastScopeQuery::class);

    expect($scope->subjectsFor($career)->sole()->current_plan_semester)->toBeNull()
        ->and($scope->subjectsFor($active)->sole()->current_plan_semester)->toBe(1);
});
