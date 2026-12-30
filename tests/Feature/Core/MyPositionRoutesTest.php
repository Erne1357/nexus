<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| MN-12 («Mi puesto», tarea 1.203): la llegada de quien no es admin, las redirecciones entre Resumen y «Mi puesto», y qué
| tablero pinta cada perfil activo. SEL-23 sigue primero (tests/Feature/Staffing/HomeDestinationTest.php).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'America/Ciudad_Juarez'));
    $this->campus = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-25', 'ends_on' => '2027-05-28']);
    $this->sistemas = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->scope = ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id];
});

it('MN-12: después de entrar, la JPD llega a Mi puesto, con su banda', function () {
    User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(['username' => 'jpd1']);

    $this->postJson('/login', ['username' => 'jpd1', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect', route('core.my-position'))
        ->assertJsonPath('band', true)
        ->assertJsonPath('page.title', 'Mi puesto');

    $this->post('/logout');

    $this->post('/login', ['username' => 'jpd1', 'password' => 'password'])->assertRedirect(route('core.my-position'));
});

it('MN-12: después de entrar, el admin llega a donde llegaba', function () {
    User::factory()->admin()->create(['username' => 'admin1']);

    $this->postJson('/login', ['username' => 'admin1', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect', url('/'));
});

it('MN-12: un usuario sin puesto activo llega a donde llegaba y no truena', function () {
    User::factory()->create(['username' => 'sin-puesto']);

    $this->postJson('/login', ['username' => 'sin-puesto', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect', url('/'));

    $this->get(route('core.my-position'))->assertOk();
});

it('MN-12: una página pedida antes de entrar no cambia', function () {
    User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(['username' => 'jpd1']);

    $this->get(route('core.terms'))->assertRedirect(route('login'));
    $this->post('/login', ['username' => 'jpd1', 'password' => 'password'])->assertRedirect(route('core.terms'));
});

it('MN-12: /resumen redirige a Mi puesto con otro puesto y no con el admin', function () {
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);
    $this->get(route('core.summary'))->assertRedirect(route('core.my-position'));

    actingAsRole(User::factory()->admin()->create(), Role::Admin);
    $this->get(route('core.summary'))->assertOk();
});

it('MN-12: /mi-puesto redirige al Resumen con el admin', function () {
    actingAsRole(User::factory()->admin()->create(), Role::Admin);

    $this->get(route('core.my-position'))->assertRedirect(route('core.summary'));
});

it('MN-12: la JPD con su perfil de docente ve su tablero de docente en Mi puesto y no el de JPD', function () {
    $user = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente);
    $teacher = domOf($this->get(route('core.my-position'))->assertOk());

    expect($teacher->querySelector('[data-testid="position-board"]'))->toBeNull()
        ->and($teacher->querySelector('[data-testid="teacher-summary"]'))->not->toBeNull();

    actingAsRole($user, Role::JefeProyectoDocente);
    $jpd = domOf($this->get(route('core.my-position'))->assertOk());

    expect($jpd->querySelector('[data-testid="position-board"]'))->not->toBeNull()
        ->and($jpd->querySelector('[data-testid="teacher-summary"]'))->toBeNull();
});

it('MN-12: el menú apunta a Mi puesto y lo marca en la pantalla actual', function () {
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);

    $page = domOf(Livewire::test('core::components.position-navigation', ['route' => 'core.my-position']));
    $link = $page->querySelector('a[href="'.route('core.my-position').'"][aria-current="page"]');

    expect($link)->not->toBeNull()
        ->and($page->querySelector('a[href="'.route('core.summary').'"]'))->toBeNull();
});
