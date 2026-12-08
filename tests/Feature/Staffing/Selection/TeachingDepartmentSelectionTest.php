<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Actions\TeachingDepartment\SetGroupTeachingDepartment;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\Violation;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Queries\SelectionGroupsQuery;
use App\Modules\Staffing\Queries\SelectionRoomOptionsQuery;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| GD-01 en la orden de selección (tarea 1.120, confirmado el 8 de diciembre de 2026). El caso de la prueba de Sistemas:
| un grupo de ISIC con materia de otro departamento (carga de apoyo) salía en la selección de Sistemas con un salón de
| Sistemas en verde («Le queda justo»), y al tomarlo la Action pedía un préstamo (HC-10) que estaba apagado. Ahora el
| departamento que imparte decide los salones propios: SEL-01 ofrece los del que imparte y la Action acepta lo mismo
| que el indicador. Con Sistemas como el que imparte, el grupo es de Sistemas en todo. Nombres y claves ficticios.
*/

beforeEach(function () {
    Queue::fake();
    $this->freezeTime();
    $this->world = SelectionWorld::create();
    $this->sistemas = $this->world->department;
    $this->cea = Department::factory()->create(['name' => 'Ciencias Económico Administrativas']);
    $this->basicas = Department::factory()->create(['name' => 'Ciencias Básicas']);
    $this->ceaLoad = AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create([
        'term_id' => $this->world->term->id, 'modality_id' => $this->world->selection->modality_id, 'department_id' => $this->cea->id,
    ]);
    $this->world->selection->loads()->attach($this->ceaLoad->id);
    $this->isic = Career::factory()->create(['code' => 'ISIC', 'department_id' => $this->sistemas->id]);
    $this->teacher = $this->world->teacher(base: 5, name: 'Docente Ficticio');
    $this->etica = $this->world->group('G', [[1, '13:00', '14:00'], [2, '13:00', '14:00'], [3, '13:00', '14:00'], [4, '13:00', '14:00']], attributes: [
        'subject_id' => Subject::factory()->create(['code' => 'ACH-2307', 'name' => 'Taller de Ética', 'department_id' => $this->cea->id])->id,
        'department_id' => $this->cea->id,
        'owner_career_id' => $this->isic->id,
    ]);
    $this->room704 = $this->world->room('704', capacity: 30);
    $this->admin = User::factory()->admin()->create();
});

function teachingRoomOptions(Group $group): array
{
    return app(SelectionRoomOptionsQuery::class)->forGroup(test()->world->selection, $group->fresh());
}

function teachingPick(Group $group, ?Room $room, ?Teacher $teacher = null): void
{
    $teacher ??= test()->teacher;
    app(PickSelectionGroup::class)->handle(test()->world->selection, $teacher, $group->fresh(), $room, $teacher->user);
}

function roomOf(Department $department, string $code): Room
{
    $room = Room::factory()->create(['building_id' => test()->world->building->id, 'code' => $code, 'capacity' => 30, 'department_id' => $department->id]);
    confirmRooms(test()->world->term->id, $department->id, [$room]);

    return $room;
}

/**
 * @return list<Violation>
 */
function hc10Of(Group $group): array
{
    $validator = app(ScheduleValidator::class);
    $validator->forget();

    return array_values(array_filter($validator->validateGroup($group->fresh())->violations(), fn (Violation $violation): bool => $violation->rule === 'HC-10'));
}

it('GD-01, SEL-01 y HC-10: con Sistemas como el que imparte, el grupo de la carga de apoyo se toma en el 704 sin préstamo y sin choque HC-10', function () {
    app(SetGroupTeachingDepartment::class)->handle($this->etica, $this->sistemas, $this->admin);

    $options = teachingRoomOptions($this->etica);
    teachingPick($this->etica, $this->room704);

    expect(array_column($options['eligible'], 'code'))->toBe(['704'])
        ->and($this->etica->fresh()->teacher_id)->toBe($this->teacher->id)
        ->and(GroupSession::query()->where('group_id', $this->etica->id)->pluck('room_id')->unique()->all())->toBe([$this->room704->id])
        ->and(InterdepartmentalAgreement::query()->count())->toBe(0)
        ->and(hc10Of($this->etica))->toBe([]);
});

it('GD-01: el grupo que imparte Sistemas entra a su selección aunque la carga de la materia no esté incluida', function () {
    $this->world->selection->loads()->detach($this->ceaLoad->id);

    expect(app(SelectionGroupsQuery::class)->of($this->world->selection)->pluck('groups.id')->all())->not->toContain($this->etica->id);

    app(SetGroupTeachingDepartment::class)->handle($this->etica, $this->sistemas, $this->admin);

    expect(app(SelectionGroupsQuery::class)->of($this->world->selection)->pluck('groups.id')->all())->toContain($this->etica->id);
    teachingPick($this->etica, $this->room704);
    expect($this->etica->fresh()->teacher_id)->toBe($this->teacher->id);
});

it('SEL-01: sin departamento que imparte, el indicador nunca ofrece un salón que la Action rechace', function () {
    $propio = roomOf($this->cea, 'E1');
    $options = teachingRoomOptions($this->etica);
    $eligible = array_column($options['eligible'], 'id');

    expect(array_column($options['eligible'], 'code'))->toBe(['E1'])
        ->and($eligible)->not->toContain($this->room704->id);

    foreach (Room::query()->whereKey($eligible)->get() as $room) {
        DB::beginTransaction();

        try {
            teachingPick($this->etica, $room);
            expect($this->etica->fresh()->teacher_id)->toBe($this->teacher->id, "El salón {$room->code} se ofrecía y la Action lo rechazó.");
        } finally {
            DB::rollBack();
        }
    }

    $errors = [];

    try {
        teachingPick($this->etica, $this->room704);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors['room'] ?? null)->toBe(['El salón 704 no se ofrece para este grupo.'])
        ->and($this->etica->fresh()->teacher_id)->toBeNull()
        ->and($propio->exists)->toBeTrue();
});

it('SEL-01: sin salón propio del que imparte, el grupo de la carga de apoyo se toma sin salón', function () {
    expect(teachingRoomOptions($this->etica)['eligible'])->toBe([]);

    teachingPick($this->etica, null);

    expect($this->etica->fresh()->teacher_id)->toBe($this->teacher->id);
});

it('SEL-01: el salón de un tercer departamento nunca se ofrece ni se acepta', function () {
    app(SetGroupTeachingDepartment::class)->handle($this->etica, $this->sistemas, $this->admin);
    $tercero = roomOf($this->basicas, 'B1');

    $manager = app(SelectionRoomOptionsQuery::class)->forManager($this->world->selection, $this->etica->fresh());
    $offered = [...array_column(teachingRoomOptions($this->etica)['eligible'], 'id'), ...array_column($manager['recommended'], 'id'), ...array_column($manager['others'], 'id')];

    expect($offered)->not->toContain($tercero->id)
        ->and(fn () => teachingPick($this->etica, $tercero))->toThrow(ValidationException::class);
});

it('GD-01: el jefe de Sistemas asigna con «Asignar a…» el grupo que imparte Sistemas con su salón, sin préstamo; el jefe de la materia no', function () {
    app(SetGroupTeachingDepartment::class)->handle($this->etica, $this->sistemas, $this->admin);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create();
    $jefeCea = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();

    expect(Gate::forUser($jefeCea)->allows('create', [GroupTeacherAssignment::class, $this->etica->fresh()]))->toBeFalse()
        ->and(Gate::forUser($jefe)->allows('create', [GroupTeacherAssignment::class, $this->etica->fresh()]))->toBeTrue();

    Livewire::actingAs($jefe)->test('staffing::components.selection-group-drawer', ['selectionId' => $this->world->selection->id])
        ->call('open', $this->etica->id)
        ->set('teacherId', $this->teacher->id)
        ->set('roomId', $this->room704->id)
        ->call('assign')
        ->assertHasNoErrors();

    expect($this->etica->fresh()->teacher_id)->toBe($this->teacher->id)
        ->and(GroupSession::query()->where('group_id', $this->etica->id)->pluck('room_id')->unique()->all())->toBe([$this->room704->id])
        ->and(InterdepartmentalAgreement::query()->count())->toBe(0)
        ->and(hc10Of($this->etica))->toBe([]);
});
