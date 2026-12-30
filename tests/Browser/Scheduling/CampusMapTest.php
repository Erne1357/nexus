<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;

/*
| Prueba de humo del mapa real del Inicio (1.24.1, ADR-0030): con el visor 3D encendido el docente ve el mapa y su
| panel, busca y no hay errores de JavaScript.
*/

// En CI el primer render del Inicio con el mapa (arranque en frío) puede pasar de los 5 s que el plugin reintenta una
// aserción: este archivo espera hasta 20 s y lo devuelve al valor por defecto al terminar, como PlanGridTest.
beforeEach(fn () => pest()->browser()->timeout(20_000));

afterEach(fn () => pest()->browser()->timeout(5_000));

it('el docente ve el mapa del campus y no hay errores de JavaScript', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110001']);

    visit('/login')
        ->fill('username', '19110001')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/') // MN-12: el mapa ya no es la llegada de quien no es admin
        ->assertPresent('[data-testid="campus-map"]')
        ->assertSee('Mapa del campus')
        ->wait(3)
        ->assertNoJavaScriptErrors();
});

it('el visor arma el mapa completo desde la publicación', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110002']);

    visit('/login')->fill('username', '19110002')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/') // MN-12: el mapa ya no es la llegada de quien no es admin
        ->wait(3)
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 25)
        ->assertScript('window.UbicaTec.data.SPACES.length', 497)
        ->assertScript('window.UbicaTec.data.WALKS.length', 384)
        ->assertScript('window.UbicaTec.data.DOORS.filter(d => d.declared).length', 5)
        ->assertScript('window.UbicaTec.data.TERRAIN.length', 12)
        ->assertScript('window.UbicaTec.data.BUILDINGS.find(b => b.id === "Gimnasio").h', 15)
        ->assertNoJavaScriptErrors();
});

it('el Inicio une cada salón por su llave del mapa y no carga el modo de edición', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    // El segundo espacio «Aula Abierta» del edificio lleva la llave con #2: su salón del catálogo es otro que el del primero.
    $building = Building::factory()->for($campus)->create(['code' => 'LM', 'name' => 'Laboratorio de Manufactura', 'map_key' => 'Laboratorio de manufactura']);
    Room::factory()->for($building)->create(['code' => 'LM-AA-2', 'name' => 'Aula Abierta', 'map_key' => 'Laboratorio de manufactura|Aula Abierta#2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110004']);

    visit('/login')->fill('username', '19110004')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/') // MN-12: el mapa ya no es la llegada de quien no es admin
        ->wait(3)
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 25)
        ->assertScript('window.UbicaTec.data.SPACES.find((s) => s.id === "Laboratorio de manufactura|Aula Abierta#2").code', 'LM-AA-2')
        ->assertScript('window.UbicaTec.data.SPACES.find((s) => s.id === "Laboratorio de manufactura|Aula Abierta").sched === undefined', true)
        ->assertScript('typeof window.UbicaTec.enableEdit', 'undefined')
        ->assertScript('performance.getEntriesByType("resource").some((r) => /\/edit-[^\/]*\.js/.test(r.name))', false)
        ->assertNoJavaScriptErrors();
});

it('el mapa sigue el tema de la app: oscuro enciende la noche y claro el día, sin recargar', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110003']);

    // El tema lo cambia el control real de la credencial; el manejador del mapa deja `data-map-theme` en su raíz.
    // Se espera a que Alpine (que registra el oyente del tema) haya arrancado antes de tocar el control.
    // El visor pinta WebGL sin parar y a Playwright le cuesta dar el clic por «estable»; el clic va por script sobre el mismo radio.
    $marca = '(window.__sinRecarga = true)';
    $elegir = fn (string $tema) => "(document.querySelector('input[name=\"nexus-theme\"][value=\"{$tema}\"]').click(), true)";

    visit('/login')->fill('username', '19110003')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/') // MN-12: el mapa ya no es la llegada de quien no es admin
        ->assertScript('window.Alpine?.$data(document.body).menuOpen === false')
        ->wait(3)
        ->assertScript("document.documentElement.dataset.theme !== 'nexus-dark'", true)
        ->assertScript("document.querySelector('#ubicatec-root').dataset.mapTheme", 'day')
        ->assertScript($marca, true)
        ->assertScript($elegir('nexus-dark'), true)
        ->wait(2)
        ->assertScript('document.documentElement.dataset.theme', 'nexus-dark')
        ->assertScript("document.querySelector('#ubicatec-root').dataset.mapTheme", 'night')
        ->assertScript("document.querySelector('#ubicatec-root').classList.contains('ut-night')", true)
        ->assertScript('window.__sinRecarga', true)
        ->assertScript($elegir('nexus'), true)
        ->wait(2)
        ->assertScript("document.querySelector('#ubicatec-root').dataset.mapTheme", 'day')
        ->assertNoJavaScriptErrors();
});
