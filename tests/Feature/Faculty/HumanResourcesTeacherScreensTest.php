<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Models\Teacher;
use Livewire\Livewire;

/*
| Ficha y lista de docentes con CV25 (confirmado el 30 de diciembre de 2026): inhabilitar, registrar un fallecimiento,
| desasignar y agregar plazas son de Recursos Humanos, la Subdirección y el admin.
*/

beforeEach(function () {
    Term::factory()->current()->create(['code' => '20271']);
    $this->sc = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->teacher = Teacher::factory()->adscribedTo($this->sc)->create();
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
});

function record(User $user, array $query = [])
{
    return Livewire::withQueryParams($query)->actingAs($user)->test('faculty::pages.teacher', ['teacher' => test()->teacher->id]);
}

it('CV25: Recursos Humanos inhabilita desde la ficha', function (Role $role) {
    record(humanResourcesUser($role))
        ->assertSeeHtml('data-testid="disable-teacher"')
        ->assertSeeHtml('data-testid="deceased-teacher"')
        ->call('askDisable', 'deceased')
        ->assertSet('showDisable', true)
        ->assertSee('falleció')
        ->call('disableTeacher')
        ->assertHasNoErrors();

    expect($this->teacher->fresh()->is_active)->toBeFalse()
        ->and($this->teacher->fresh()->deactivation_reason)->toBe(TeacherDeactivationReason::Deceased);
})->with(['jefe' => Role::JefeDepartamento, 'personal' => Role::Personal]);

it('CV25: la jefatura del departamento no ve ni ejecuta «Inhabilitar» ni «Agregar plaza» en la ficha', function () {
    record($this->jefe)
        ->assertDontSeeHtml('data-testid="disable-teacher"')
        ->assertDontSeeHtml('data-testid="deceased-teacher"')
        ->call('askDisable', 'unknown')
        ->assertForbidden();

    record($this->jefe, ['tab' => 'plazas'])->assertDontSeeHtml('data-testid="add-position"')->call('createPosition')->assertForbidden();
    record($this->jefe)->call('disableTeacher')->assertForbidden();
});

it('CV25: Recursos Humanos agrega una plaza y no edita ni quita las que hay', function () {
    $this->teacher->positions()->create(['kind' => PositionKind::Asignatura, 'base_hours' => 10, 'valid_from' => now()->subYear()]);

    record(humanResourcesUser(), ['tab' => 'plazas'])
        ->assertSeeHtml('data-testid="add-position"')
        ->assertDontSeeHtml('data-testid="edit-position-0"')
        ->assertDontSeeHtml('data-testid="remove-position-0"')
        ->call('createPosition')
        ->set('kind', PositionKind::Asignatura->value)
        ->set('base_hours', '5')
        ->call('savePosition')
        ->assertHasNoErrors();

    expect($this->teacher->positions()->count())->toBe(2);
});

it('CV25: la lista ofrece «Desasignar de» a Recursos Humanos y no a la jefatura', function () {
    Livewire::actingAs(humanResourcesUser())->test('faculty::pages.teachers')
        ->assertSee('Desasignar de Sistemas y Computación')
        ->call('removeAdscription', $this->teacher->adscriptions()->sole()->id)
        ->assertHasNoErrors();

    expect($this->teacher->fresh()->is_active)->toBeFalse();

    $other = Teacher::factory()->adscribedTo($this->sc)->create();

    Livewire::actingAs($this->jefe)->test('faculty::pages.teachers')
        ->assertDontSee('Desasignar de Sistemas y Computación')
        ->call('removeAdscription', $other->adscriptions()->sole()->id)
        ->assertForbidden();
});
