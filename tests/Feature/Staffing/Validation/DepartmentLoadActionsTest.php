<?php

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Staffing\Actions\Validation\MarkGroupsReviewed;
use App\Modules\Staffing\Actions\Validation\ResolveLoadObservation;
use App\Modules\Staffing\Actions\Validation\UnmarkGroupReviewed;
use App\Modules\Staffing\Actions\Validation\ValidateDepartmentLoad;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Notifications\LoadObservationResolved;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\Staffing\AssignmentWorld;

/*
| Actions del jefe y el JPD (tarea 1.94): marcar grupos, atender observaciones y validar la carga del departamento
| (VC-02, VC-03, VC-04, VC-S4).
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $this->cea);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $this->mark = fn (array $ids, ?Department $department = null) => app(MarkGroupsReviewed::class)->handle(
        $this->jefe, $this->world->term->id, $this->modality->id, ($department ?? $this->world->department)->id, $ids,
    );
    $this->observe = fn (array $attributes = []) => LoadObservation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => $this->modality->id,
        'career_id' => $this->isc->id,
        'department_id' => $this->world->department->id,
        'subject_id' => $this->poo->id,
        'created_by' => $this->coordinator->id,
        ...$attributes,
    ]);
});

it('VC-03: marcar varios es idempotente y no marca grupos de otro departamento', function () {
    $a = $this->world->group($this->poo, $this->isc, 'A', 3);
    $b = $this->world->group($this->poo, $this->isc, 'B', 3);
    $cancelled = $this->world->group($this->poo, $this->isc, 'C', 3, [], ['status' => GroupStatus::Cancelled]);
    $foreign = $this->world->group($this->calculo, $this->isc, 'F', 1, [], ['department_id' => $this->cea->id]);

    expect(($this->mark)([$a->id, $foreign->id, $cancelled->id, 'no-es-uuid']))->toBe(1)
        ->and(($this->mark)([$a->id, $b->id, $b->id]))->toBe(1)
        ->and(($this->mark)([$a->id, $b->id]))->toBe(0)
        ->and(($this->mark)([]))->toBe(0)
        ->and(LoadGroupReview::query()->pluck('group_id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all())
        ->and(LoadGroupReview::query()->where('group_id', $a->id)->value('reviewed_by'))->toBe($this->jefe->id);
});

it('VC-03: quitar la marca la borra y no falla si no la tenía', function () {
    $a = $this->world->group($this->poo, $this->isc, 'A', 3);
    ($this->mark)([$a->id]);

    app(UnmarkGroupReviewed::class)->handle($this->jefe, $a);
    app(UnmarkGroupReviewed::class)->handle($this->jefe, $a);

    expect(LoadGroupReview::query()->count())->toBe(0);
});

it('VC-02: atender avisa al coordinador y no se atiende dos veces', function () {
    Notification::fake();
    $observation = ($this->observe)();

    $resolved = app(ResolveLoadObservation::class)->handle($observation, $this->jefe, '  Ya agregué el grupo  ');

    expect($resolved->resolved_by)->toBe($this->jefe->id)
        ->and($resolved->resolved_at)->not->toBeNull()
        ->and($resolved->resolution_note)->toBe('Ya agregué el grupo')
        ->and($resolved->isPending())->toBeFalse();
    Notification::assertSentTo($this->coordinator, LoadObservationResolved::class);
    Notification::assertNotSentTo($this->jefe, LoadObservationResolved::class);
    expect(fn () => app(ResolveLoadObservation::class)->handle($observation, $this->jefe, null))->toThrow(ValidationException::class, 'ya fue atendida');
});

it('VC-02: no atiende una retirada ni una nota de más de 500 caracteres; la nota es opcional', function () {
    Notification::fake();
    $withdrawn = ($this->observe)(['withdrawn_at' => now(), 'withdrawn_by' => $this->coordinator->id]);
    $pending = ($this->observe)();

    expect(fn () => app(ResolveLoadObservation::class)->handle($withdrawn, $this->jefe, null))->toThrow(ValidationException::class, 'retiró')
        ->and(fn () => app(ResolveLoadObservation::class)->handle($pending, $this->jefe, str_repeat('a', 501)))->toThrow(ValidationException::class)
        ->and($pending->fresh()->isPending())->toBeTrue()
        ->and(app(ResolveLoadObservation::class)->handle($pending, $this->jefe, '   ')->resolution_note)->toBeNull();
    Notification::assertSentToTimes($this->coordinator, LoadObservationResolved::class, 1);
});

it('VC-02: atienden la observación el jefe del departamento y no el de otro', function () {
    $observation = ($this->observe)();
    $otro = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();

    expect(Gate::forUser($this->jefe)->allows('resolve', $observation))->toBeTrue()
        ->and(Gate::forUser($otro)->allows('resolve', $observation))->toBeFalse();
});

it('VC-03: valida con grupos sin revisar y lo guarda en el resumen', function () {
    $a = $this->world->group($this->poo, $this->isc, 'A', 3);
    $this->world->group($this->poo, $this->isc, 'B', 3);
    $this->world->group($this->poo, $this->isc, 'C', 3, [], ['status' => GroupStatus::Cancelled]);
    ($this->mark)([$a->id]);
    ($this->observe)();
    ($this->observe)(['resolved_at' => now(), 'resolved_by' => $this->jefe->id]);

    $validation = app(ValidateDepartmentLoad::class)->handle($this->jefe, $this->world->term->id, $this->modality->id, $this->world->department);

    expect($validation->scope)->toBe(LoadValidationScope::Department)
        ->and($validation->department_id)->toBe($this->world->department->id)
        ->and($validation->career_id)->toBeNull()
        ->and($validation->validated_by)->toBe($this->jefe->id)
        ->and($validation->summary)->toBe(['groups' => 2, 'reviewed' => 1, 'pending_observations' => 1]);

    $this->travel(1)->minutes();
    $second = app(ValidateDepartmentLoad::class)->handle($this->jefe, $this->world->term->id, $this->modality->id, $this->world->department);

    expect(LoadValidation::query()->count())->toBe(2)
        ->and(LoadValidation::query()->latestFor($this->world->term->id, $this->modality->id, LoadValidationScope::Department, $this->world->department->id)->first()->id)->toBe($second->id);
});

it('VC-04: validar no cambia el estado de la carga ni de la selección', function () {
    $group = $this->world->group($this->poo, $this->isc, 'A', 3);
    $selections = Selection::query()->count();

    app(ValidateDepartmentLoad::class)->handle($this->jefe, $this->world->term->id, $this->modality->id, $this->world->department);
    ($this->mark)([$group->id]);

    expect($this->world->load->fresh()->status)->toBe(LoadStatus::Staffing)
        ->and(Selection::query()->count())->toBe($selections)
        ->and($group->fresh()->status)->toBe($group->status);
});

it('VC-02: el aviso de «atendida» va al puesto de coordinación del autor; si ya no lo tiene, no se avisa', function () {
    $observation = ($this->observe)();
    app(ResolveLoadObservation::class)->handle($observation, $this->jefe, null);

    expect($this->coordinator->notifications()->count())->toBe(1)
        ->and($this->coordinator->notifications()->first()->data['role'])->toBe('coordinador');

    $gone = User::factory()->create();
    $other = ($this->observe)(['created_by' => $gone->id]);
    app(ResolveLoadObservation::class)->handle($other, $this->jefe, null);

    expect($gone->notifications()->count())->toBe(0);
});
