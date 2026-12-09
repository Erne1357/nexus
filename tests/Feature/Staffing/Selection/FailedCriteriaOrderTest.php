<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Staffing\Actions\Selection\RecomputeSelectionOrder;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Queries\SelectionOrderQuery;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-06 (decisión del usuario, confirmado el 7 de diciembre de 2026: «las personas que no cumplan con al menos 1 criterio,
| se irán hasta el final de todo, sin importar nada»): quien viene en el CSV y falla uno o más de sus cuatro criterios elige
| al final de todo, después de los que no vienen en el CSV y aunque tenga puesto administrativo.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
});

/** Un docente de la cola con su renglón del CSV: plaza, criterios fallidos y antigüedad dados. */
function criteriaTeacher(string $name, int $plazaTier, int $failed, float $seniority = 10, ?User $user = null): Teacher
{
    $world = test()->world;
    $teacher = Teacher::factory()->create(['name' => $name, 'user_id' => ($user ?? User::factory()->create())->id, 'is_active' => true]);
    TeacherDepartment::factory()->create(['teacher_id' => $teacher->id, 'department_id' => $world->department->id]);
    SelectionEntry::factory()->for($world->selection)->create([
        'teacher_id' => $teacher->id, 'source' => SelectionEntrySource::Csv, 'plaza_tier' => $plazaTier, 'tier' => $plazaTier + $failed,
        'failed_criteria' => $failed, 'auto_eval' => $failed === 0, 'seniority_years' => $seniority, 'base_hours' => 40,
    ]);

    return $teacher;
}

/** @return list<array{name: string, last: bool}> */
function criteriaOrder(): array
{
    app(RecomputeSelectionOrder::class)->handle(test()->world->selection->fresh());

    return array_map(
        fn (array $row): array => ['name' => $row['name'], 'last' => $row['last']],
        app(SelectionOrderQuery::class)->forSelection(test()->world->selection->fresh(), app(Actor::class)->forUser(test()->world->admin)),
    );
}

it('SEL-06: quien falla un criterio elige después de los que no vienen en el CSV', function () {
    criteriaTeacher('TC con una falla', 0, 1, 30);
    criteriaTeacher('Asignatura que cumple', 3, 0, 1);
    $appended = Teacher::factory()->create(['name' => 'Sin CSV', 'user_id' => User::factory()->create()->id, 'is_active' => true, 'hired_on' => '2015-01-01']);
    TeacherDepartment::factory()->create(['teacher_id' => $appended->id, 'department_id' => $this->world->department->id]);

    expect(criteriaOrder())->toBe([
        ['name' => 'Asignatura que cumple', 'last' => false],
        ['name' => 'Sin CSV', 'last' => false],
        ['name' => 'TC con una falla', 'last' => true],
    ]);
});

it('SEL-06: el puesto administrativo no salva de ir al final a quien falla un criterio', function () {
    $head = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    criteriaTeacher('Jefe con una falla', 0, 1, 30, $head);
    criteriaTeacher('Docente que cumple', 3, 0, 1);

    $rows = criteriaOrder();

    expect(array_column($rows, 'name'))->toBe(['Docente que cumple', 'Jefe con una falla'])
        ->and($this->world->entryOf(Teacher::query()->where('name', 'Jefe con una falla')->sole())->administrative_post)->toBe(Role::JefeDepartamento->label());
});

it('SEL-06: al final eligen por escalón y antigüedad, con un turno propio cada quien', function () {
    criteriaTeacher('Asignatura con dos fallas', 3, 2, 25);
    criteriaTeacher('TC con una falla y poca antigüedad', 0, 1, 2);
    criteriaTeacher('TC con una falla y mucha antigüedad', 0, 1, 20);
    criteriaTeacher('Medio tiempo que cumple', 2, 0, 1);

    expect(array_column(criteriaOrder(), 'name'))->toBe([
        'Medio tiempo que cumple',
        'TC con una falla y mucha antigüedad',
        'TC con una falla y poca antigüedad',
        'Asignatura con dos fallas',
    ]);
});
