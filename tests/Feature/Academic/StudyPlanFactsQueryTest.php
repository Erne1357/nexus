<?php

use App\Modules\Academic\Contracts\ActiveStudyPlans;
use App\Modules\Academic\Contracts\AllStudyPlansActive;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;

/*
| 1.163 (#1134): los hechos de cada plan para la revisión de Servicios Escolares. CV21 (RE12): se exigen los planes con
| al menos un alumno activo, activos o no.
*/

it('cuenta los alumnos activos por plan y por carrera; baja temporal, baja definitiva y egresado no cuentan', function () {
    $career = Career::factory()->create();
    $a = StudyPlan::factory()->for($career)->create();
    $b = StudyPlan::factory()->for($career)->create();
    $c = StudyPlan::factory()->create();
    Student::factory()->count(3)->create(['study_plan_id' => $a->id]);
    Student::factory()->create(['study_plan_id' => $b->id]);
    foreach ([StudentStatus::BajaTemporal, StudentStatus::BajaDefinitiva, StudentStatus::Egresado] as $status) {
        Student::factory()->create(['study_plan_id' => $c->id, 'status' => $status]);
    }

    $query = app(StudyPlanFactsQuery::class);

    expect($query->activeStudents())->toBe([$a->id => 3, $b->id => 1])
        ->and($query->activeStudentsByCareer())->toBe([$career->id => 4]);
});

it('CV21: obligatorios son los planes con al menos un alumno activo, activos o no', function () {
    $activeWithStudents = StudyPlan::factory()->create();
    $inactiveWithStudents = StudyPlan::factory()->inactive()->create();
    StudyPlan::factory()->create();
    $onlyGraduates = StudyPlan::factory()->create();
    $deleted = StudyPlan::factory()->create();
    Student::factory()->create(['study_plan_id' => $activeWithStudents->id]);
    Student::factory()->create(['study_plan_id' => $inactiveWithStudents->id]);
    Student::factory()->create(['study_plan_id' => $onlyGraduates->id, 'status' => StudentStatus::Egresado]);
    Student::factory()->create(['study_plan_id' => $deleted->id]);
    $deleted->delete();

    expect(app(StudyPlanFactsQuery::class)->withActiveStudentsIds())
        ->toEqualCanonicalizing([$activeWithStudents->id, $inactiveWithStudents->id]);
});

it('CV21: sin el módulo de alumnos todos los planes activos son obligatorios', function () {
    $active = StudyPlan::factory()->create();
    StudyPlan::factory()->inactive()->create();
    app()->bind(ActiveStudyPlans::class, AllStudyPlansActive::class);

    expect(app(StudyPlanFactsQuery::class)->withActiveStudentsIds())->toBe([$active->id])
        ->and(app(StudyPlanFactsQuery::class)->activeStudents())->toBe([]);
});

it('cuenta los pendientes sin resolver por plan, también de retículas históricas, sin los de planes borrados', function () {
    $historical = StudyPlan::factory()->historical()->create();
    $live = StudyPlan::factory()->create();
    $deleted = StudyPlan::factory()->create();
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $historical->id]);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $live->id, 'resolved_at' => now()]);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $deleted->id]);
    $deleted->delete();

    $query = app(StudyPlanFactsQuery::class);

    expect($query->pendingPlacements())->toBe([$historical->id => 2])
        ->and($query->pendingPlacements([$live->id]))->toBe([]);
});

it('cuenta las materias visibles por plan, sin las borradas ni las quitadas', function () {
    $plan = StudyPlan::factory()->create();
    $other = StudyPlan::factory()->create();
    StudyPlanSubject::factory()->count(2)->create(['study_plan_id' => $plan->id]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id])->delete();
    $trashedSubject = StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id]);
    $trashedSubject->subject->delete();
    StudyPlanSubject::factory()->create(['study_plan_id' => $other->id]);

    $query = app(StudyPlanFactsQuery::class);

    expect($query->subjectCounts())->toBe([$plan->id => 2, $other->id => 1])
        ->and($query->subjectCounts([$other->id]))->toBe([$other->id => 1]);
});

it('una materia suelta no tiene lugar ni pendiente sin resolver', function () {
    $plan = StudyPlan::factory()->create();
    $placed = StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id])->subject;
    $waiting = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $plan->id])->subject;
    $resolved = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $plan->id, 'resolved_at' => now()])->subject;
    $removed = StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id]);
    $removed->delete();
    $inDeletedPlanRow = StudyPlanSubject::factory()->create();
    $inDeletedPlanRow->studyPlan->delete();
    $inDeletedPlan = $inDeletedPlanRow->subject;
    $loose = Subject::factory()->create();
    Subject::factory()->create()->delete();

    $query = app(StudyPlanFactsQuery::class);

    expect($query->looseSubjectIds())->toEqualCanonicalizing([$resolved->id, $removed->subject_id, $inDeletedPlan->id, $loose->id])
        ->and($query->looseSubjectIds([$placed->id, $waiting->id, $loose->id]))->toBe([$loose->id])
        ->and($query->looseSubjectIds([]))->toBe([]);
});

it('una materia cuyo único pendiente está en un plan borrado es suelta', function () {
    $plan = StudyPlan::factory()->create();
    $pending = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $plan->id]);
    $plan->delete();

    expect(app(StudyPlanFactsQuery::class)->looseSubjectIds([$pending->subject_id]))->toBe([$pending->subject_id]);
});
