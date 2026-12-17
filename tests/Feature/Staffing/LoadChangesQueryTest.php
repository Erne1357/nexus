<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\Validation\MarkGroupsReviewed;
use App\Modules\Staffing\Actions\Validation\ValidateDepartmentLoad;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Queries\DepartmentLoadReviewQuery;
use App\Modules\Staffing\Queries\LoadChangesQuery;
use App\Modules\Staffing\Support\GroupFingerprint;
use Tests\Support\Staffing\AssignmentWorld;

/*
| VC-08: LoadChangesQuery dice qué cambió en un grupo desde que se revisó y qué cambió en la carga desde que se validó, con la
| huella que guardan las marcas y las validaciones (GroupFingerprint) y, sin huella, con la bitácora.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->a = $this->world->group($this->poo, $this->isc, 'A', 2, [[1, '09:00', '10:00'], [3, '09:00', '10:00']], ['capacity' => 30]);
    $this->b = $this->world->group($this->poo, $this->isc, 'B', 2, [[2, '11:00', '12:00']], ['capacity' => 30]);
    $this->user = User::factory()->create();
    $this->changes = fn () => app(LoadChangesQuery::class);
    $this->fresh = fn (Group ...$groups) => Group::query()->whereIn('id', array_map(fn (Group $group) => $group->id, $groups))->get();
    $this->review = fn (Group $group, ?array $snapshot = null, $at = null) => LoadGroupReview::factory()->create([
        'group_id' => $group->id,
        'reviewed_by' => $this->user->id,
        'reviewed_at' => $at ?? now(),
        'snapshot' => $snapshot,
    ]);
    $this->mark = fn (Group ...$groups) => app(MarkGroupsReviewed::class)->handle($this->user, $this->world->term->id, $this->modality->id, $this->world->department->id, array_map(fn (Group $group) => $group->id, $groups));
    $this->validate = fn () => app(ValidateDepartmentLoad::class)->handle($this->user, $this->world->term->id, $this->modality->id, $this->world->department);
    $this->board = fn () => app(DepartmentLoadReviewQuery::class)->board($this->world->term->id, $this->modality->id, $this->world->department->id);
});

it('VC-08: la huella trae letra, cupo, sesiones con salón, docente y espacio, en orden estable', function () {
    $room = Room::factory()->for(Building::factory()->create(['campus_id' => $this->world->campus->id]))->create(['code' => 'CC-01']);
    $teacher = $this->world->teacher('Ana Pérez');
    $this->poo->forceFill(['required_space' => RequiredSpace::SalaComputo])->save();
    $this->a->sessions()->orderBy('day')->first()->update(['room_id' => $room->id]);
    $this->a->update(['teacher_id' => $teacher->id]);

    $print = GroupFingerprint::of(Group::query()->findOrFail($this->a->id));

    expect($print)->toBe([
        'letter' => 'A',
        'canceled' => false,
        'capacity' => 30,
        'sessions' => [
            ['day' => 1, 'start' => '09:00', 'end' => '10:00', 'room' => 'CC-01'],
            ['day' => 3, 'start' => '09:00', 'end' => '10:00', 'room' => null],
        ],
        'teacher_id' => $teacher->id,
        'teacher' => 'Ana Pérez',
        'space' => 'Sala de cómputo',
    ]);
});

it('VC-08: una marca con huella dice qué cambió; si todo vuelve a quedar igual, no dice nada', function () {
    $mark = ($this->review)($this->a, GroupFingerprint::of($this->a));
    $this->a->update(['capacity' => 35]);

    expect(($this->changes)()->sinceReviews(collect([$mark->fresh()]), ($this->fresh)($this->a)))->toBe([$this->a->id => ['Cupo 30 → 35']]);

    $this->a->update(['capacity' => 30]);

    expect(($this->changes)()->sinceReviews(collect([$mark->fresh()]), ($this->fresh)($this->a)))->toBe([]);
});

it('VC-08: una marca vieja sin huella usa la bitácora: la descripción de lo registrado después; sin entradas, nada', function () {
    $this->travelTo(now()->subHour());
    $old = ($this->review)($this->a);
    $other = ($this->review)($this->b);
    $this->travelBack();
    activity()->performedOn($this->a)->log('Cambió la capacidad del grupo A de 30 a 35');

    $result = ($this->changes)()->sinceReviews(collect([$old, $other]), ($this->fresh)($this->a, $this->b));

    expect($result)->toBe([$this->a->id => ['Cambió la capacidad del grupo A de 30 a 35']]);
});

it('VC-08: lo registrado antes de la marca no cuenta', function () {
    activity()->performedOn($this->a)->log('Cambió la capacidad del grupo A de 25 a 30');
    $this->travel(5)->minutes();
    $mark = ($this->review)($this->a);

    expect(($this->changes)()->sinceReviews(collect([$mark]), ($this->fresh)($this->a)))->toBe([]);
});

it('VC-08: marcar revisado guarda la huella; volver a marcar un grupo que cambió la renueva y quita el «Cambió»', function () {
    expect(($this->mark)($this->a))->toBe(1);
    $mark = LoadGroupReview::query()->where('group_id', $this->a->id)->sole();
    expect($mark->snapshot['capacity'])->toBe(30);

    expect(($this->mark)($this->a))->toBe(0); // sin cambios, no hace nada

    $this->a->update(['capacity' => 35]);
    expect(($this->board)()->changes)->toBe([$this->a->id => ['Cupo 30 → 35']])
        ->and(($this->mark)($this->a))->toBe(1)
        ->and($mark->fresh()->snapshot['capacity'])->toBe(35)
        ->and(($this->board)()->changes)->toBe([])
        ->and(LoadGroupReview::query()->count())->toBe(1);
});

it('VC-08: la validación guarda la huella de cada grupo y dice cambios, grupos nuevos y cancelados', function () {
    $validation = ($this->validate)();
    expect(array_keys($validation->snapshot['groups']))->toEqualCanonicalizing([$this->a->id, $this->b->id]);

    $this->a->update(['capacity' => 35]);
    $new = $this->world->group($this->poo, $this->isc, 'C', 2, [[4, '07:00', '08:00']]);
    $this->b->update(['status' => GroupStatus::Cancelled]);

    $board = ($this->board)();

    expect($board->validationChanges)->toBe([
        'changed' => [$this->a->id => ['Cupo 30 → 35']],
        'added' => [$new->id],
        'canceled' => [$this->b->id],
        'canceled_text' => [$this->b->id => 'Se canceló el grupo B'],
        'removed' => [],
        'removed_text' => [],
    ])->and($board->changedSinceValidation())->toBeTrue();
});

it('VC-08: «Validar de nuevo» guarda una validación con la huella de hoy y quita el aviso', function () {
    ($this->validate)();
    $this->a->update(['capacity' => 35]);
    expect(($this->board)()->changedSinceValidation())->toBeTrue();

    $this->travel(1)->minutes();
    ($this->validate)();

    expect(LoadValidation::query()->count())->toBe(2)
        ->and(($this->board)()->changedSinceValidation())->toBeFalse();
});

it('VC-08: una validación vieja sin huella usa la bitácora, los grupos nuevos y los cancelados después', function () {
    Group::query()->update(['created_at' => now()->subDay()]);
    $validation = LoadValidation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => $this->modality->id,
        'scope' => 'department',
        'career_id' => null,
        'department_id' => $this->world->department->id,
        'validated_by' => $this->user->id,
        'validated_at' => now()->subHour(),
        'snapshot' => null,
    ]);
    activity()->performedOn($this->a)->log('Cambió el salón de L de CC-01 a CC-02');
    $new = $this->world->group($this->poo, $this->isc, 'C', 2, [[4, '07:00', '08:00']]);
    $this->b->update(['status' => GroupStatus::Cancelled]);
    activity()->performedOn($this->b)->event('cancelled')->log('Canceló el grupo B');

    $result = ($this->changes)()->sinceValidation($validation, ($this->fresh)($this->a, $new));

    expect($result)->toBe([
        'changed' => [$this->a->id => ['Cambió el salón de L de CC-01 a CC-02']],
        'added' => [$new->id],
        'canceled' => [$this->b->id],
        'canceled_text' => [$this->b->id => 'Se canceló el grupo B'],
        'removed' => [],
        'removed_text' => [],
    ]);
});

it('VC-08: una validación vieja sin huella y sin entradas posteriores no marca nada', function () {
    Group::query()->update(['created_at' => now()->subDay()]);
    $validation = LoadValidation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => $this->modality->id,
        'scope' => 'department',
        'career_id' => null,
        'department_id' => $this->world->department->id,
        'validated_by' => $this->user->id,
        'validated_at' => now()->subHour(),
        'snapshot' => null,
    ]);
    $this->a->sessions()->update(['starts_at' => '10:00', 'ends_at' => '11:00']); // sin Action no hay entrada de bitácora

    expect(($this->changes)()->sinceValidation($validation, ($this->fresh)($this->a, $this->b)))->toBe(['changed' => [], 'added' => [], 'canceled' => [], 'canceled_text' => [], 'removed' => [], 'removed_text' => []]);
});

it('VC-08: un cambio de docente o de salón después de validar NO marca a la coordinadora y SÍ al departamento (huella)', function () {
    $career = LoadValidation::factory()->forCareer($this->isc)->create(['validated_by' => $this->user->id, 'term_id' => $this->world->term->id, 'modality_id' => $this->modality->id, 'validated_at' => now()]);
    $career->update(['snapshot' => ['groups' => [$this->a->id => GroupFingerprint::of($this->a), $this->b->id => GroupFingerprint::of($this->b)]]]);
    $department = ($this->validate)();

    $teacher = $this->world->teacher('Ana Pérez');
    $this->a->update(['teacher_id' => $teacher->id]);
    $this->poo->forceFill(['required_space' => RequiredSpace::Laboratorio])->save();
    $groups = ($this->fresh)($this->a, $this->b);

    expect(($this->changes)()->sinceValidation($career->fresh(), $groups)['changed'])->toBe([])
        ->and(($this->changes)()->sinceValidation($department->fresh(), $groups)['changed'])->toHaveKey($this->a->id);

    $this->a->update(['capacity' => 35]);

    expect(($this->changes)()->sinceValidation($career->fresh(), ($this->fresh)($this->a))['changed'])->toBe([$this->a->id => ['Cupo 30 → 35']]);
});

it('VC-08: con la bitácora, la coordinadora solo cuenta grupo, horario y cupo según el evento; el departamento todo', function () {
    Group::query()->update(['created_at' => now()->subDay()]);
    $at = now()->subHour();
    $career = LoadValidation::factory()->forCareer($this->isc)->create(['validated_by' => $this->user->id, 'term_id' => $this->world->term->id, 'modality_id' => $this->modality->id, 'validated_at' => $at, 'snapshot' => null]);
    $department = LoadValidation::factory()->forDepartment($this->world->department)->create(['validated_by' => $this->user->id, 'term_id' => $this->world->term->id, 'modality_id' => $this->modality->id, 'validated_at' => $at, 'snapshot' => null]);
    activity()->performedOn($this->a)->event('teacher_assigned')->log('Asignó a Ana');
    activity()->performedOn($this->a)->event('session_room_assigned')->log('Cambió el salón');
    activity()->performedOn($this->a)->event('updated')->log('Algo sin clasificar');
    activity()->performedOn($this->b)->event('capacity_updated')->log('Cambió la capacidad del grupo B de 30 a 35');
    $groups = ($this->fresh)($this->a, $this->b);

    expect(($this->changes)()->sinceValidation($career, $groups)['changed'])->toBe([$this->b->id => ['Cambió la capacidad del grupo B de 30 a 35']])
        ->and(array_keys(($this->changes)()->sinceValidation($department, $groups)['changed']))->toEqualCanonicalizing([$this->a->id, $this->b->id]);
});

it('VC-08: con muchas entradas de bitácora cita las 2 más recientes y «y N cambios más»', function () {
    Group::query()->update(['created_at' => now()->subDay()]);
    $mark = ($this->review)($this->a, null, now()->subHour());
    foreach (['uno', 'dos', 'tres', 'cuatro'] as $i => $text) {
        $this->travel(1)->seconds();
        activity()->performedOn($this->a)->log($text);
    }

    expect(($this->changes)()->sinceReviews(collect([$mark]), ($this->fresh)($this->a)))->toBe([$this->a->id => ['cuatro', 'tres', 'y 2 cambios más']]);
});

it('VC-08: sin huella, un grupo creado y cancelado después de validar no cuenta, ni como nuevo ni como cancelado', function () {
    Group::query()->update(['created_at' => now()->subDay()]);
    $validation = LoadValidation::factory()->create([
        'term_id' => $this->world->term->id, 'modality_id' => $this->modality->id, 'scope' => 'department', 'career_id' => null,
        'department_id' => $this->world->department->id, 'validated_by' => $this->user->id, 'validated_at' => now()->subHour(), 'snapshot' => null,
    ]);
    $ghost = $this->world->group($this->poo, $this->isc, 'C', 2, [[4, '07:00', '08:00']]);
    $ghost->update(['status' => GroupStatus::Cancelled]);
    activity()->performedOn($ghost)->event('cancelled')->log('Canceló el grupo C');

    expect(($this->changes)()->sinceValidation($validation, ($this->fresh)($this->a, $this->b)))
        ->toMatchArray(['added' => [], 'canceled' => [], 'canceled_text' => []]);
});

it('VC-08: sin huella, un grupo cancelado desde antes de validar no cuenta aunque algo mueva su updated_at', function () {
    Group::query()->update(['created_at' => now()->subDay()]);
    $this->b->update(['status' => GroupStatus::Cancelled]);
    activity()->performedOn($this->b)->event('cancelled')->log('Canceló el grupo B');
    $validation = LoadValidation::factory()->create([
        'term_id' => $this->world->term->id, 'modality_id' => $this->modality->id, 'scope' => 'department', 'career_id' => null,
        'department_id' => $this->world->department->id, 'validated_by' => $this->user->id, 'validated_at' => now()->addMinute(), 'snapshot' => null,
    ]);
    $this->travel(5)->minutes();
    $this->b->touch();

    expect(($this->changes)()->sinceValidation($validation, ($this->fresh)($this->a)))->toMatchArray(['canceled' => [], 'canceled_text' => []]);
});

it('VC-08: con huella, un grupo que salió de la carga sin cancelarse (reasignado) dice «Salió de tu carga»', function () {
    $validation = ($this->validate)();
    $other = $this->world->career('ISA');
    $this->b->update(['study_plan_id' => StudyPlan::factory()->create(['career_id' => $other->id])->id, 'owner_career_id' => $other->id]);

    $result = ($this->changes)()->sinceValidation($validation->fresh(), ($this->fresh)($this->a));

    expect($result['removed'])->toBe([$this->b->id])
        ->and($result['removed_text'])->toBe([$this->b->id => 'Salió de tu carga el grupo B'])
        ->and($result['canceled'])->toBe([]);
});
