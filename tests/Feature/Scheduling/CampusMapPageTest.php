<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| El Inicio es el mapa del campus (tarea 1.24.1): `/` con nombre `home`, para todo el que tiene sesión (D6 del usuario,
| 20 de noviembre de 2026), dentro de la app (D5); lo que era el Inicio queda en «Mi espacio › Resumen» (`/resumen`).
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C2']);
});

it('sin sesión no se ve el mapa: manda al acceso', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

it('el Inicio es el mapa del campus para cada puesto, con sus datos embebidos', function (Role $role) {
    config(['nexus.campus_map_3d' => true]);
    $user = User::factory()->withRole($role, match ($role) {
        Role::JefeDepartamento => ['campus_id' => $this->campus->id, 'department_id' => departmentKey(10)],
        default => ['campus_id' => $this->campus->id],
    })->create();

    actingAsRole($user, $role)
        ->get('/')
        ->assertOk()
        ->assertSee('data-testid="campus-map"', false)
        ->assertSee('id="ubicatec-data"', false)
        ->assertSee('Mapa del campus');
})->with([Role::Docente, Role::JefeDepartamento, Role::Alumno]);

it('lo que era el Inicio queda como Mi puesto (MN-12)', function () {
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create(['name' => 'Ana López']);

    actingAsRole($user, Role::Docente)
        ->get(route('core.my-position'))
        ->assertOk()
        ->assertSee('Tus clases de hoy, tu carga y lo que necesita tu atención.');

    actingAsRole($user, Role::Docente)
        ->get('/')
        ->assertSee(route('core.my-position'), false)
        ->assertSee('Mi puesto');
});

it('con la bandera en false no carga el visor 3D y muestra el marcador estático', function () {
    config(['nexus.campus_map_3d' => false]);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)
        ->get('/')
        ->assertOk()
        ->assertDontSee('ubicatec/main.js', false)
        ->assertDontSee('id="ubicatec-data"', false)
        ->assertSee('data-testid="campus-map-static"', false)
        ->assertSee('Mapa del campus');
});

it('un usuario con sesión pero sin puesto también ve el mapa (D6: el Inicio es para todos los que tienen sesión)', function () {
    config(['nexus.campus_map_3d' => true]);

    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('data-testid="campus-map"', false);
});

it('MP-01: un periodo sin clases abre el mapa sin error', function () {
    config(['nexus.campus_map_3d' => true]);
    Term::factory()->create(['code' => '20263', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()]);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)
        ->get('/')
        ->assertOk()
        ->assertSee('id="ubicatec-data"', false);
});

it('TP-04: el mapa sigue el periodo de consulta de la credencial; sin elegir, el en curso (TP-03)', function () {
    config(['nexus.campus_map_3d' => true]);
    $this->travelTo('2026-11-24 10:00:00');
    Building::factory()->for($this->campus)->create(['code' => 'SC', 'name' => 'Edificio Sistemas', 'map_key' => 'Edificio Sistemas']);
    $previous = Term::factory()->create(['code' => '20261', 'name' => 'Ene-Jun 2026', 'starts_on' => '2026-01-26', 'ends_on' => '2026-06-12']);
    Term::factory()->create(['code' => '20263', 'name' => 'Ago-Dic 2026', 'starts_on' => '2026-08-17', 'ends_on' => '2026-12-11']);
    Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-25', 'ends_on' => '2027-06-11']);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)
        ->get('/')
        ->assertOk()
        ->assertSee('sin clases publicadas en Ago-Dic 2026');

    actingAsRole($user, Role::Docente)
        ->withSession([Actor::VIEW_TERM => $previous->id])
        ->get('/')
        ->assertOk()
        ->assertSee('sin clases publicadas en Ene-Jun 2026')
        ->assertDontSee('sin clases publicadas en Ago-Dic 2026');
});

it('MP-02: el mapa de un periodo pasado o futuro lleva su tiempo y su aviso; el en curso, no', function () {
    config(['nexus.campus_map_3d' => true]);
    $this->travelTo('2026-11-24 10:00:00');
    $past = Term::factory()->create(['code' => '20261', 'name' => 'Ene-Jun 2026', 'starts_on' => '2026-01-26', 'ends_on' => '2026-06-12']);
    $future = Term::factory()->create(['code' => '20271', 'name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-25', 'ends_on' => '2027-06-11']);
    Term::factory()->current()->create(['code' => '20263', 'name' => 'Ago-Dic 2026', 'starts_on' => '2026-08-17', 'ends_on' => '2026-12-11']);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)->get('/')
        ->assertOk()->assertSee('"time":"current"', false)->assertDontSee('data-testid="map-time-note"', false);

    actingAsRole($user, Role::Docente)->withSession([Actor::VIEW_TERM => $past->id])->get('/')
        ->assertOk()->assertSee('"time":"past"', false)->assertSee('Periodo terminado')->assertSee('data-testid="map-time-note"', false);

    actingAsRole($user, Role::Docente)->withSession([Actor::VIEW_TERM => $future->id])->get('/')
        ->assertOk()->assertSee('"time":"future"', false)->assertSee('Periodo por empezar');
});

it('el Inicio le da al visor la dirección de la publicación del mapa', function () {
    config(['nexus.campus_map_3d' => true]);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    $url = app(CampusMapPublicationQuery::class)->url();

    actingAsRole($user, Role::Docente)->get('/')->assertOk()->assertSee('data-map="'.$url.'"', false);
});

it('MP-05: el Inicio usa la publicación viva del campus del mapa', function () {
    config(['nexus.campus_map_3d' => true]);
    $building = Building::factory()->for($this->campus)->create(['map_key' => 'Edificio Sistemas']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    MapElement::factory()->for($this->campus)->building($building)->create();
    $publication = app(PublishCampusMap::class)->handle($this->campus);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    $url = app(CampusMapPublicationQuery::class)->url($this->campus->id);

    expect($url)->toEndWith("/{$publication->hash}.json");
    actingAsRole($user, Role::Docente)->get('/')->assertOk()->assertSee('data-map="'.$url.'"', false);
});

it('sin publicación del mapa el Inicio muestra el marcador estático', function () {
    config(['nexus.campus_map_3d' => true]);
    // LegacyCampusMap es final (Mockery no la imita): una instancia real que apunta a una carpeta que no existe.
    $this->app->instance(LegacyCampusMap::class, new LegacyCampusMap(app(MapProjection::class), app(MapGeometry::class), '/no/existe'));
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)->get('/')->assertOk()
        ->assertSee('data-testid="campus-map-static"', false)->assertDontSee('id="ubicatec-root"', false);
});

it('un render del Inicio resuelve el campus del mapa una sola vez, también para el alumno', function () {
    // Como en producción antes de cargar el mapa: edificios con map_key y ningún elemento, así que cada resolución son dos lecturas.
    Building::factory()->for($this->campus)->create(['map_key' => 'Edificio Sistemas']);
    Term::factory()->create(['code' => '20263', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()]);
    $user = User::factory()->withRole(Role::Alumno, ['campus_id' => $this->campus->id])->create();
    Student::factory()->create(['campus_id' => $this->campus->id])->forceFill(['user_id' => $user->id])->save();
    actingAsRole($user, Role::Alumno);

    DB::enableQueryLog();
    Livewire::test('scheduling::pages.map')->assertOk()->assertViewHas('map', fn (array $map): bool => $map['scope'] === 'student');
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect(array_filter($queries, fn (string $sql): bool => str_starts_with($sql, 'select "campus_id" from "map_elements"')))->toHaveCount(1)
        ->and(array_filter($queries, fn (string $sql): bool => str_starts_with($sql, 'select "campus_id" from "buildings"')))->toHaveCount(1);
});

it('la cabecera del mapa lleva el icono del mapa, sin el logo del Tec ni el botón Noche (el tema decide)', function () {
    config(['nexus.campus_map_3d' => true]);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)
        ->get('/')
        ->assertOk()
        ->assertDontSee('logo_itcj', false)
        ->assertDontSee('id="vnight"', false)
        ->assertDontSee('>Noche<', false)
        ->assertSee('class="ut-mk"', false)
        ->assertSee('var(--color-base-200', false);

    expect(file_exists(public_path('ubicatec/img/logo_itcj.webp')))->toBeFalse();
});
