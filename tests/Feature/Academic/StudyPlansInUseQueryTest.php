<?php

use App\Modules\Academic\Contracts\AllStudyPlansActive;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Queries\StudyPlansInUseQuery;
use App\Modules\Students\Models\Student;

/*
| CV20: un plan de estudios inactivo solo cierra el nuevo ingreso. Los planes en uso son los activos y los que todavía
| tienen al menos un alumno activo.
*/

it('CV20: un plan cuenta si está activo o tiene alumnos activos; uno inactivo sin alumnos activos o borrado no', function () {
    $active = StudyPlan::factory()->create(['is_active' => true]);
    $inactiveWithStudents = StudyPlan::factory()->inactive()->create();
    StudyPlan::factory()->inactive()->create();
    $inactiveGraduated = StudyPlan::factory()->inactive()->create();
    $deleted = StudyPlan::factory()->create(['is_active' => true]);
    Student::factory()->for($inactiveWithStudents)->create();
    Student::factory()->for($inactiveGraduated)->create(['status' => 'egresado']);
    $deleted->delete();

    $query = app(StudyPlansInUseQuery::class);

    expect($query->ids())->toEqualCanonicalizing([$active->id, $inactiveWithStudents->id])
        ->and(StudyPlan::query()->whereIn('id', $query->query())->count())->toBe(2);
});

it('CV20: sin el módulo de alumnos cuentan todos los planes sin borrar', function () {
    $inactive = StudyPlan::factory()->inactive()->create();
    $gone = StudyPlan::factory()->create();
    $gone->delete();
    expect((new StudyPlansInUseQuery(new AllStudyPlansActive))->ids())->toBe([$inactive->id]);
});
