<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use Livewire\Livewire;

/*
| MN-11 (perfiles separados, tarea 1.202): lo personal solo sale con el perfil de docente o alumno, y la ficha del puesto
| ofrece «Cambiar a <otro puesto>» (con dos puestos) o «Cambiar de puesto» (con tres o más). Las pantallas siguen abriendo
| por enlace: Actor::allowsAny no cambia.
*/

beforeEach(function () {
    departmentHeadFocus(false);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sistemas = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->scope = ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id];
    CatalogReview::factory()->for($this->term)->create();
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => $this->sistemas->id]);
});

function jpdAndTeacher(): User
{
    return User::factory()->withRole(Role::JefeProyectoDocente, test()->scope)->withRole(Role::Docente, ['campus_id' => test()->campus->id])->create();
}

it('MN-11: con dos puestos la ficha ofrece Cambiar a Docente y el cambio deja el perfil de docente activo', function () {
    $user = jpdAndTeacher();
    actingAsRole($user, Role::JefeProyectoDocente);

    $page = domOf($this->get(route('core.my-position'))->assertOk());
    $button = $page->querySelector('#nexus-menu button[data-switch="direct"]');

    expect(textOf($button))->toContain('Cambiar a Docente');

    Livewire::test('core::components.position-navigation', ['route' => 'core.my-position'])
        ->call('switchTo', Role::Docente->value)
        ->assertRedirect(route('core.my-position'));

    expect(session(Actor::ACTIVE_ROLE))->toBe(Role::Docente->value)
        ->and($user->fresh()->last_role)->toBe(Role::Docente);
});

it('MN-11: con tres puestos la ficha abre el selector de la credencial', function () {
    $user = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->withRole(Role::Docente, ['campus_id' => $this->campus->id])->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => Career::factory()->create()->id])->create();
    actingAsRole($user, Role::JefeProyectoDocente);

    $button = domOf($this->get(route('core.my-position'))->assertOk())->querySelector('#nexus-menu button[data-switch="selector"]');

    expect(textOf($button))->toContain('Cambiar de puesto')
        ->and($button?->getAttribute('x-on:click'))->toContain('toggleCard()');
});

it('MN-11: con un solo puesto no hay enlace de cambio', function () {
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);

    $page = domOf($this->get(route('core.my-position'))->assertOk());

    expect($page->querySelector('#nexus-menu [data-switch]'))->toBeNull();
});

it('MN-11: la JPD con su perfil de JPD no encuentra Mi carga en el buscador ni en las páginas recientes', function () {
    actingAsRole(jpdAndTeacher(), Role::JefeProyectoDocente);

    $page = domOf($this->get(route('core.my-position'))->assertOk());
    $entries = collect($page->querySelectorAll('#nexus-menu [data-e]'))->map(fn ($node) => $node->getAttribute('data-e'))->all();

    expect($entries)->not->toContain('Carga Semestre Actual', 'Oferta Académica', 'Orden de selección')
        ->and(textOf($page->getElementById('nexus-menu')))->not->toContain('Carga Semestre Actual');
});

it('MN-11: la pantalla Mi carga sigue abriendo por enlace con el perfil de JPD', function () {
    actingAsRole(jpdAndTeacher(), Role::JefeProyectoDocente);

    $this->get(route('staffing.my-load'))->assertOk();
});
