<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;

/*
| MapElementPolicy (MP-06): solo el admin edita y publica el mapa del campus. El permiso facilities.map.edit no se
| concede de fábrica a ningún otro puesto.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->element = MapElement::factory()->for($this->campus)->create();
});

it('MP-06: el admin edita y publica el mapa', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('viewAny', MapElement::class))->toBeTrue()
        ->and($admin->can('create', [MapElement::class, $this->campus]))->toBeTrue()
        ->and($admin->can('update', $this->element))->toBeTrue()
        ->and($admin->can('publish', [MapElement::class, $this->campus]))->toBeTrue();
});

it('MP-06: la Subdirección, el jefe de departamento y el docente no editan el mapa', function (Role $role) {
    $user = User::factory()->withRole($role, match ($role) {
        Role::JefeDepartamento => ['campus_id' => $this->campus->id, 'department_id' => departmentKey(10)],
        default => ['campus_id' => $this->campus->id],
    })->create();

    expect($user->can('viewAny', MapElement::class))->toBeFalse()
        ->and($user->can('update', $this->element))->toBeFalse()
        ->and($user->can('publish', [MapElement::class, $this->campus]))->toBeFalse();
})->with([Role::Subdireccion, Role::JefeDepartamento, Role::Docente]);

it('la Subdirección conserva sus permisos de edificios y salones', function () {
    $user = User::factory()->withRole(Role::Subdireccion, ['campus_id' => $this->campus->id])->create();

    expect($user->can('viewAny', Building::class))->toBeTrue()
        ->and($user->can('create', [Room::class, $this->campus]))->toBeTrue();
});

it('solo quien tiene facilities.map.edit elimina un elemento del mapa', function () {
    $docente = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    expect(User::factory()->admin()->create()->can('delete', $this->element))->toBeTrue()
        ->and($docente->can('delete', $this->element))->toBeFalse();
});
