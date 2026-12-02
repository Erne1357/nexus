<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Models\LoadObservation;
use Tests\Support\Staffing\AssignmentWorld;

/*
| LoadObservationPolicy (tarea 1.93, VC-02, VC-S1): alcance de quien edita y de quien atiende una observación.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->isc = $this->world->career('ISC');
    $this->itic = $this->world->career('ITIC');
    $this->cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $this->calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $this->cea);
    $this->observation = LoadObservation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => modalityOf('PRES')->id,
        'career_id' => $this->isc->id,
        'subject_id' => $this->calculo->id,
    ]);
});

it('VC-S1: el coordinador de la carrera edita su observación y el de otra carrera no', function () {
    $own = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $other = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->itic->id])->create();

    expect($own->can('update', $this->observation))->toBeTrue()
        ->and($other->can('update', $this->observation))->toBeFalse();
});

it('VC-S1: un coordinador con el campus desactivado no edita', function () {
    $campus = Campus::factory()->create(['code' => 'C9', 'name' => 'Campus inactivo']);
    $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $campus->id, 'career_id' => $this->isc->id])->create();
    expect($coordinator->can('update', $this->observation))->toBeTrue();

    $campus->update(['is_active' => false]);
    app()->forgetScopedInstances();

    expect(User::query()->find($coordinator->id)->can('update', $this->observation))->toBeFalse();
});

it('VC-02: atienden la observación el jefe y el JPD del departamento de la materia, no el de otro departamento', function () {
    $jefeCea = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();
    $jpdCea = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->cea->id])->create();
    $jefeSc = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    expect($jefeCea->can('resolve', $this->observation))->toBeTrue()
        ->and($jpdCea->can('resolve', $this->observation))->toBeTrue()
        ->and($jefeSc->can('resolve', $this->observation))->toBeFalse()
        ->and($jefeCea->can('update', $this->observation))->toBeFalse();
});
