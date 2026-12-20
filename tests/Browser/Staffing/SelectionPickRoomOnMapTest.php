<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

/*
| Elegir salón tocándolo en el mapa 3D (tarea 14 de la orden de selección, diseño §6.5). El cajón de la oferta llega con la
| tarea 13: aquí el componente `scheduling::components.map-picker` va solo, en una ruta que existe solo en esta prueba.
*/

it('el docente en su turno elige un salón tocándolo en el mapa', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110002']);
    // Dos espacios «Aula Abierta» en un edificio: el segundo lleva la llave con #2 y es otro salón del catálogo.
    $building = Building::factory()->for($campus)->create(['code' => 'LM', 'name' => 'Laboratorio de Manufactura', 'map_key' => 'Laboratorio de manufactura']);
    Room::factory()->for($building)->create(['code' => 'LM-AA', 'name' => 'Aula Abierta', 'map_key' => 'Laboratorio de manufactura|Aula Abierta']);
    Room::factory()->for($building)->create(['code' => 'LM-AA-2', 'name' => 'Aula Abierta', 'map_key' => 'Laboratorio de manufactura|Aula Abierta#2']);

    Route::middleware(['web', 'auth'])->get('/_test/map-picker', fn () => Blade::render(
        '<!doctype html><html lang="es"><head><meta charset="utf-8">@vite([\'resources/css/app.css\', \'resources/js/app.js\'])</head><body>'
        .'<livewire:scheduling::components.map-picker :eligible="$eligible" :rejected="$rejected" /></body></html>',
        [
            'eligible' => ['Edificio Rivera Lara|105', 'Edificio Rivera Lara|106', 'Laboratorio de manufactura|Aula Abierta#2'],
            'rejected' => ['Edificio Rivera Lara|108' => 'Ocupado en ese horario'],
        ],
    ));

    $page = visit('/login')
        ->fill('username', '19110002')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/_test/map-picker')
        ->assertPresent('[data-testid="map-picker-stage"]')
        ->wait(4);

    $page->script('if (!window.__picked) { window.__picked = []; window.addEventListener("room-picked", e => window.__picked.push(e.detail.key)); } window.UbicaTec.probe("Edificio Rivera Lara|105")');
    $page->wait(2);

    $tap = <<<'JS'
        (key) => {
            const p = window.UbicaTec.probe(key);
            const stage = document.querySelector('three-d-stage');
            const o = { clientX: p.x, clientY: p.y, pointerType: 'mouse', bubbles: true };
            stage.dispatchEvent(new PointerEvent('pointerdown', o));
            stage.dispatchEvent(new PointerEvent('pointerup', o));
            return window.__picked.length;
        }
        JS;

    // Un salón rechazado no se elige: dice por qué y no emite nada.
    $page->script('('.$tap.')("Edificio Rivera Lara|108")');
    $page->assertScript('window.__picked.length', 0)
        ->assertScript('document.querySelector("#toast")?.textContent.includes("Ocupado en ese horario")', true);

    // Uno elegible emite `room-picked` con su llave de mapa.
    $page->script('('.$tap.')("Edificio Rivera Lara|105")');
    $page->assertScript('window.__picked', ['Edificio Rivera Lara|105']);

    // El espacio con la llave #2 es su propio salón del catálogo y se elige con su llave, no con la de su tocayo.
    $page->assertScript('window.UbicaTec.data.SPACES.find((s) => s.id === "Laboratorio de manufactura|Aula Abierta#2").code', 'LM-AA-2');
    // Desde la vista inclinada otros edificios tapan ese espacio: la cámara se pone justo encima antes de tocarlo.
    $page->script(<<<'JS'
        (() => {
            const key = 'Laboratorio de manufactura|Aula Abierta#2';
            const [x, z] = window.UbicaTec.data.SPACES.find((s) => s.id === key).c;
            const stage = document.querySelector('three-d-stage');
            stage._controls.target.set(x, 0, z);
            stage._camera.position.set(x, 120, z + 1);
            window.UbicaTec.probe(key);
            return true;
        })()
        JS);
    $page->wait(2)->script('('.$tap.')("Laboratorio de manufactura|Aula Abierta#2")');
    $page->assertScript('window.__picked', ['Edificio Rivera Lara|105', 'Laboratorio de manufactura|Aula Abierta#2'])
        ->assertNoJavaScriptErrors();
});
