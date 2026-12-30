<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Queries\DepartmentSubjectsQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/*
| DepartmentSubjectsQuery: la vista «Por materia» del editor de horarios (D2, confirmado el 15 de diciembre de 2026).
| Las materias cuyos grupos imparte el departamento del actor, de cualquier carrera, y sus grupos.
*/

beforeEach(function () {
    $this->term = Term::factory()->create();
    $this->campus = Campus::factory()->create();
    $this->basicas = Department::factory()->create();
    $this->sistemas = Department::factory()->create();
    $this->isc = Career::factory()->create(['code' => 'ISC', 'department_id' => $this->sistemas->id]);
    $this->imec = Career::factory()->create(['code' => 'IMEC']);
    $this->plans = [
        'ISC' => StudyPlan::factory()->create(['career_id' => $this->isc->id]),
        'IMEC' => StudyPlan::factory()->create(['career_id' => $this->imec->id]),
    ];
    $this->calculo = Subject::factory()->create(['code' => 'ACF-0901', 'name' => 'Cálculo Diferencial', 'department_id' => $this->basicas->id, 'theory_hours' => 4, 'practice_hours' => 1]);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->basicas->id])->create();
});

function subjectGroup(string $career, Subject $subject, string $code, array $attributes = []): Group
{
    return Group::factory()->create([
        'term_id' => test()->term->id,
        'campus_id' => test()->campus->id,
        'subject_id' => $subject->id,
        'owner_career_id' => test()->plans[$career]->career_id,
        'study_plan_id' => test()->plans[$career]->id,
        'semester' => 1,
        'code' => $code,
        ...$attributes,
    ]);
}

function subjectsFor(User $user, string $search = ''): array
{
    test()->actingAs($user);

    return app(DepartmentSubjectsQuery::class)->subjects(app(Actor::class), test()->term, test()->campus, modalityOf('PRES'), $search);
}

function subjectGroupsFor(User $user, string $subjectId): array
{
    test()->actingAs($user);

    return app(DepartmentSubjectsQuery::class)->groups(app(Actor::class), test()->term, test()->campus, modalityOf('PRES'), $subjectId);
}

it('lista solo las materias cuyos grupos imparte el departamento del actor, con sus grupos y los que no tienen horario', function () {
    $placed = subjectGroup('ISC', $this->calculo, 'A');
    GroupSession::factory()->for($placed)->on(1, '07:00', '09:00')->create();
    subjectGroup('IMEC', $this->calculo, 'B');
    subjectGroup('IMEC', $this->calculo, 'C', ['status' => 'cancelled']);
    subjectGroup('ISC', Subject::factory()->create(['code' => 'AED-1026', 'department_id' => $this->sistemas->id]), 'A');
    subjectGroup('ISC', $this->calculo, 'D', ['campus_id' => Campus::factory()->create()->id]);

    expect(subjectsFor($this->jefe))->toBe([
        ['id' => $this->calculo->id, 'code' => 'ACF-0901', 'name' => 'Cálculo Diferencial', 'groups' => 2, 'unscheduled' => 1],
    ]);
});

it('cuenta como del departamento el grupo que imparte aunque la materia sea de otro (GD-01)', function () {
    $structures = Subject::factory()->create(['code' => 'AED-1026', 'department_id' => $this->sistemas->id]);
    subjectGroup('IMEC', $structures, 'A', ['teaching_department_id' => $this->basicas->id]);

    expect(array_column(subjectsFor($this->jefe), 'code'))->toBe(['AED-1026'])
        ->and(subjectsFor(User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create()))->toBe([]);
});

it('busca por clave o por nombre sin distinguir mayúsculas', function () {
    subjectGroup('ISC', $this->calculo, 'A');
    subjectGroup('ISC', Subject::factory()->create(['code' => 'ACF-0902', 'name' => 'Álgebra Lineal', 'department_id' => $this->basicas->id]), 'A');

    expect(array_column(subjectsFor($this->jefe, 'acf-0901'), 'code'))->toBe(['ACF-0901'])
        ->and(array_column(subjectsFor($this->jefe, 'lineal'), 'code'))->toBe(['ACF-0902'])
        ->and(subjectsFor($this->jefe, '100%'))->toBe([]);
});

it('da los grupos de una materia en cualquier carrera, con su carrera, semestre, horas y docente', function () {
    $teacher = Teacher::factory()->create(['name' => 'Óscar Lerma']);
    $isc = subjectGroup('ISC', $this->calculo, 'A', ['teacher_id' => $teacher->id]);
    GroupSession::factory()->for($isc)->on(1, '07:00', '09:00')->create();
    $imec = subjectGroup('IMEC', $this->calculo, 'B', ['semester' => 2]);

    expect(subjectGroupsFor($this->jefe, $this->calculo->id))->toBe([
        ['id' => $imec->id, 'label' => 'ACF-0901 · B', 'career_code' => 'IMEC', 'semester' => 2, 'placed' => 0.0, 'required' => 5, 'teacher' => null],
        ['id' => $isc->id, 'label' => 'ACF-0901 · A', 'career_code' => 'ISC', 'semester' => 1, 'placed' => 2.0, 'required' => 5, 'teacher' => 'Óscar Lerma'],
    ]);
});

it('no da nada a otro departamento: ni sus materias ni los grupos de una materia ajena', function () {
    subjectGroup('ISC', $this->calculo, 'A');
    $other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();

    expect(subjectsFor($other))->toBe([])
        ->and(fn () => subjectGroupsFor($other, $this->calculo->id))->toThrow(ModelNotFoundException::class);
});

it('el coordinador de una carrera solo ve los grupos de su carrera, no los de otra', function () {
    $own = subjectGroup('ISC', $this->calculo, 'A');
    subjectGroup('IMEC', $this->calculo, 'B');
    $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->isc->id])->create();

    expect(array_column(subjectGroupsFor($coordinator, $this->calculo->id), 'id'))->toBe([$own->id]);
});

it('un id que no es de una materia del departamento da ModelNotFoundException', function () {
    subjectGroup('ISC', $this->calculo, 'A');

    expect(fn () => subjectGroupsFor($this->jefe, 'no-es-uuid'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => subjectGroupsFor($this->jefe, Subject::factory()->create()->id))->toThrow(ModelNotFoundException::class);
});
