<?php

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\Stage;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermStage;
use App\Modules\Core\Models\User;
use Livewire\Livewire;

/*
| MN-10 (menú por puesto, tarea 1.201): quien no es admin ve la columna por puesto con las secciones de trabajo y la carga
| plegada por etapa; el admin conserva el menú por áreas y quien no tiene puesto activo, el de siempre.
*/

beforeEach(function () {
    departmentHeadFocus(false);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sistemas = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->scope = ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id];
});

function jpdInStaffing(): User
{
    CatalogReview::factory()->for(test()->term)->create();
    AcademicLoad::factory()->for(test()->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => test()->sistemas->id]);

    return User::factory()->withRole(Role::JefeProyectoDocente, test()->scope)->create();
}

it('MN-10: la JPD ve la columna por puesto y no la franja por áreas', function () {
    actingAsRole(jpdInStaffing(), Role::JefeProyectoDocente);

    $page = domOf($this->get(route('core.my-position'))->assertOk());
    $nav = $page->getElementById('nexus-menu');

    expect($nav?->hasAttribute('data-position'))->toBeTrue()
        ->and($page->querySelector('#nexus-menu [data-menu-rail]'))->toBeNull()
        ->and(textOf($nav))->toContain('Sin resultados', 'Mi puesto', 'Mapa del campus', 'Validación', 'Carga del semestre', 'Mi departamento')
        ->and($page->getElementById('nexus-menu-search')?->getAttribute('placeholder'))->toBe('Busque una pantalla…')
        ->and(textOf($page->querySelector('#nexus-menu h2[data-section="carga_semestre"]')))->toBe('Carga del semestre');
});

it('MN-10: el admin sigue viendo el menú por áreas', function () {
    $page = domOf($this->actingAs(User::factory()->admin()->create())->get('/')->assertOk());

    expect($page->getElementById('nexus-menu')?->hasAttribute('data-position'))->toBeFalse()
        ->and($page->querySelector('#nexus-menu [data-menu-rail]'))->not->toBeNull();
});

it('MN-10: un usuario sin puesto activo ve el menú de siempre', function () {
    $page = domOf($this->actingAs(User::factory()->create())->get(route('home')));

    expect($page->getElementById('nexus-menu')?->hasAttribute('data-position'))->toBeFalse();
});

it('MN-10: pinta Ahora, el cierre y Otras etapas con su cifra', function () {
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Staffing, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-22']);
    actingAsRole(jpdInStaffing(), Role::JefeProyectoDocente);

    $page = domOf(Livewire::test('core::components.position-navigation', ['route' => 'core.summary']));
    $more = $page->querySelector('details[data-more]');

    expect(textOf($page->querySelector('[data-now]')))->toContain('Ahora: Asignación', 'Cierra el viernes 22 de enero')
        ->and(textOf($more->querySelector('summary')))->toMatch('/^Otras etapas \d+$/')
        ->and($more->hasAttribute('open'))->toBeFalse();
});

it('MN-10: la pantalla actual plegada abre Otras etapas y lleva aria-current', function () {
    actingAsRole(jpdInStaffing(), Role::JefeProyectoDocente);

    $page = domOf(Livewire::test('core::components.position-navigation', ['route' => 'scheduling.editor']));
    $more = $page->querySelector('details[data-more]');
    $current = $page->querySelector('[aria-current="page"][data-e]');

    expect($more->hasAttribute('open'))->toBeTrue()
        ->and($current?->getAttribute('href'))->toBe(route('scheduling.editor'))
        ->and($more->contains($current))->toBeTrue();
});

it('MN-10: con una sola sección no hay encabezado', function () {
    $user = User::factory()->withRole(Role::JefeDepartamento, $this->scope)->create();
    departmentHeadFocus(true);
    actingAsRole($user, Role::JefeDepartamento);

    $page = domOf(Livewire::test('core::components.position-navigation'));

    expect($page->querySelectorAll('#nexus-menu h2'))->toHaveCount(0)
        ->and(textOf($page->getElementById('nexus-menu')))->toContain('Validar la carga');
});

it('MN-11: con el perfil de docente la lista es plana y sin encabezado', function () {
    $user = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    actingAsRole($user, Role::Docente);

    $page = domOf(Livewire::test('core::components.position-navigation'));

    expect($page->querySelectorAll('#nexus-menu h2'))->toHaveCount(0)
        ->and(textOf($page->getElementById('nexus-menu')))->toContain('Carga Semestre Actual')->not->toContain('Carga del semestre');
});

it('MN-10: sin periodo de carga ni cargas no hay plegado ni error', function () {
    $user = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();
    actingAsRole($user, Role::JefeProyectoDocente);

    $page = domOf(Livewire::test('core::components.position-navigation'));

    expect($page->querySelector('[data-now]'))->toBeNull()->and($page->querySelector('details[data-more]'))->toBeNull();
});

it('MN-10: la franja de tableta lleva el nombre visible de cada sección', function () {
    actingAsRole(jpdInStaffing(), Role::JefeProyectoDocente);

    $rail = domOf(Livewire::test('core::components.position-navigation'))->querySelector('[data-position-rail]');

    // La franja parte las palabras largas con guion suave (U+00AD); el texto, sin ellos, es el nombre de la sección.
    expect(str_replace("\u{00AD}", '', textOf($rail)))->toContain('Validación', 'Carga del semestre', 'Mi departamento');
});
