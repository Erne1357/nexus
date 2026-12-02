<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Validación de la carga (1.93, 1.94): VC-01 validación por carrera o departamento, VC-02 observaciones del coordinador,
| VC-03 marca de grupo revisado.
*/

it('VC-02: una observación «Otra» sin nota la rechaza la base', function () {
    expect(fn () => DB::transaction(fn () => LoadObservation::factory()->create(['kind' => LoadObservationKind::Other, 'note' => null, 'quantity' => null])))
        ->toThrow(QueryException::class);

    expect(LoadObservation::factory()->create(['kind' => LoadObservationKind::Other, 'note' => 'Revisar', 'quantity' => null])->exists)->toBeTrue();
});

it('VC-02: una observación no puede estar retirada y atendida a la vez', function () {
    $user = User::factory()->create();

    expect(fn () => DB::transaction(fn () => LoadObservation::factory()->create([
        'withdrawn_at' => now(), 'withdrawn_by' => $user->id,
        'resolved_at' => now(), 'resolved_by' => $user->id,
    ])))
        ->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => LoadObservation::factory()->create(['withdrawn_at' => now(), 'withdrawn_by' => null])))
        ->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => LoadObservation::factory()->create(['quantity' => 0])))
        ->toThrow(QueryException::class);
});

it('VC-02: las observaciones pendientes y visibles se distinguen', function () {
    $user = User::factory()->create();
    $pending = LoadObservation::factory()->create();
    $withdrawn = LoadObservation::factory()->create(['withdrawn_at' => now(), 'withdrawn_by' => $user->id]);
    $resolved = LoadObservation::factory()->create(['resolved_at' => now(), 'resolved_by' => $user->id]);

    expect(LoadObservation::pending()->pluck('id')->all())->toBe([$pending->id])
        ->and(LoadObservation::visible()->pluck('id')->sort()->values()->all())->toBe(collect([$pending->id, $resolved->id])->sort()->values()->all())
        ->and($pending->isPending())->toBeTrue()
        ->and($withdrawn->isPending())->toBeFalse()
        ->and($resolved->isPending())->toBeFalse();
});

it('VC-03: un grupo tiene a lo más una marca de revisado', function () {
    $group = Group::factory()->create();
    LoadGroupReview::factory()->create(['group_id' => $group->id]);

    expect(fn () => DB::transaction(fn () => LoadGroupReview::factory()->create(['group_id' => $group->id])))
        ->toThrow(QueryException::class);
});

it('VC-01: la validación de carrera exige la carrera y no el departamento', function () {
    $career = Career::factory()->create();
    $insert = fn (array $attributes) => fn () => DB::transaction(fn () => LoadValidation::factory()->create($attributes));

    expect(LoadValidation::factory()->create(['scope' => LoadValidationScope::Career, 'career_id' => $career->id, 'department_id' => null])->exists)->toBeTrue();
    expect($insert(['scope' => LoadValidationScope::Career, 'career_id' => null, 'department_id' => null]))->toThrow(QueryException::class);
    expect($insert(['scope' => LoadValidationScope::Career, 'career_id' => $career->id, 'department_id' => $career->department_id]))->toThrow(QueryException::class);
    expect($insert(['scope' => LoadValidationScope::Department, 'career_id' => $career->id, 'department_id' => null]))->toThrow(QueryException::class);
    expect(LoadValidation::factory()->forDepartment(Department::factory()->create())->create()->exists)->toBeTrue();
});

it('VC-01: latestFor devuelve la última validación del dueño', function () {
    $career = Career::factory()->create();
    $first = LoadValidation::factory()->forCareer($career)->create(['validated_at' => now()->subDay()]);
    $last = LoadValidation::factory()->forCareer($career)->create(['term_id' => $first->term_id, 'modality_id' => $first->modality_id, 'validated_at' => now()]);

    expect(LoadValidation::latestFor($first->term_id, $first->modality_id, LoadValidationScope::Career, $career->id)->first()?->id)->toBe($last->id);
});

it('las observaciones dicen su nombre y si piden cantidad', function () {
    expect(LoadObservationKind::MissingGroup->label())->toBe('Falta un grupo')
        ->and(LoadObservationKind::Other->label())->toBe('Otra')
        ->and(LoadObservationKind::Other->needsQuantity())->toBeFalse()
        ->and(LoadObservationKind::ChangeSeats->needsQuantity())->toBeTrue();
});

it('los permisos nuevos son de fábrica del coordinador, el jefe y el JPD', function () {
    $holders = fn (StaffingPermission $permission) => collect(app(GrantTable::class)->rolesGranting($permission))->map->value->sort()->values()->all();

    expect($holders(StaffingPermission::LoadValidationCareer))->toBe([Role::Coordinador->value])
        ->and($holders(StaffingPermission::LoadValidationDepartment))->toBe(collect([Role::JefeDepartamento->value, Role::JefeProyectoDocente->value])->sort()->values()->all());
});
