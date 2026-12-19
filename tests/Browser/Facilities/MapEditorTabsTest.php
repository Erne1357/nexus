<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());

/*
| Andadores, entradas y áreas no tienen malla que tocar: el visor elige el elemento de la pestaña activa por el punto del
| suelo. `elementAt` solo lee: no necesita `mapEditorOnce()`.
*/

it('elige el andador, el área o la entrada que corresponde a la pestaña', function () {
    $walk = MapElement::factory()->for($this->campus)->walkway()->create(['points' => mapLatLng([[0, 30], [50, 30]]), 'attributes' => ['width' => 3]]);
    $green = MapElement::factory()->for($this->campus)->create(['points' => mapLatLng([[200, 200], [220, 200], [220, 220], [200, 220]])]);
    $door = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['points' => mapLatLng([[20, 21]])]);
    $terrain = MapElement::query()->where('kind', MapElementKind::Terrain)->sole();

    ($this->editor)()
        ->assertScript('window.UbicaTec.elementAt({x: 25, z: 31.5}, "walkways")', $walk->id)
        ->assertScript('window.UbicaTec.elementAt({x: 25, z: 36}, "walkways")', null)
        ->assertScript('window.UbicaTec.elementAt({x: 210, z: 210}, "areas")', $green->id)
        ->assertScript('window.UbicaTec.elementAt({x: -250, z: -250}, "areas")', $terrain->id)
        ->assertScript('window.UbicaTec.elementAt({x: 21, z: 22}, "entrances")', $door->id)
        ->assertNoJavaScriptErrors();
});

it('entre las áreas que contienen el punto gana la más chica y al final el terreno; el ancho del andador y los 3 m de la entrada deciden', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $court = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha 1',
        'points' => mapLatLng([[100, 100], [130, 100], [130, 120], [100, 120]]), 'attributes' => ['sport' => 'basketball']]);
    // Una jardinera dentro del estacionamiento (que va de [100, 0] a [160, 30]).
    $planter = MapElement::factory()->for($this->campus)->create(['points' => mapLatLng([[110, 10], [120, 10], [120, 20], [110, 20]])]);
    $wide = MapElement::factory()->for($this->campus)->walkway()->create(['points' => mapLatLng([[0, 60], [50, 60]]), 'attributes' => ['width' => 6]]);
    MapElement::factory()->for($this->campus)->walkway()->create(['points' => mapLatLng([[0, 90], [50, 90]]), 'attributes' => ['width' => 2]]);
    $door = MapElement::factory()->entrance($this->building)->create();
    $at = fn (float $x, float $z, string $tab): string => 'window.UbicaTec.elementAt({x: '.$x.', z: '.$z.'}, "'.$tab.'")';

    ($this->editor)()
        // Áreas: el estacionamiento y la cancha; dentro del estacionamiento (y del terreno) gana él, y dentro de la jardinera, ella.
        ->assertScript($at(140, 15, 'areas'), $parking->id)
        ->assertScript($at(115, 110, 'areas'), $court->id)
        ->assertScript($at(115, 15, 'areas'), $planter->id)
        ->assertScript($at(250, 250, 'areas'), $this->terrain->id)
        ->assertScript($at(400, 400, 'areas'), null)
        // Estacionamientos: solo el estacionamiento; ni la cancha, ni la jardinera, ni el terreno.
        ->assertScript($at(140, 15, 'parkings'), $parking->id)
        ->assertScript($at(115, 15, 'parkings'), $parking->id)
        ->assertScript($at(115, 110, 'parkings'), null)
        ->assertScript($at(250, 250, 'parkings'), null)
        // Andadores: a 3 m del eje, el de 6 m de ancho se elige (3 + 1.5 m) y el de 2 m no (1 + 1.5 m).
        ->assertScript($at(25, 63, 'walkways'), $wide->id)
        ->assertScript($at(25, 93, 'walkways'), null)
        // El alcance es la mitad del ancho más 1.5 m: el de 6 m se elige a 4.4 m de su eje y a 4.6 m ya no.
        ->assertScript($at(25, 64.4, 'walkways'), $wide->id)
        ->assertScript($at(25, 64.6, 'walkways'), null)
        // Entradas: la de [20, 0] se elige a menos de 3 m, y a más no.
        ->assertScript($at(20, 2.9, 'entrances'), $door->id)
        ->assertScript($at(20, 3.2, 'entrances'), null)
        ->assertNoJavaScriptErrors();
});

it('un toque elige el elemento de la pestaña activa y nunca cambia de pestaña', function () {
    $walk = MapElement::factory()->for($this->campus)->walkway()->create(['points' => mapLatLng([[0, 30], [50, 30]])]);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-walkways]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.edit.tab', 'walkways');

    // En Andadores un toque sobre un edificio solo lee el punto: no avisa el edificio, no abre nada y la pestaña sigue ahí.
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->wait(2)->assertScript('window.__points.length', 1)->assertScript('window.__picked.length', 0)
        ->assertMissing('[data-testid=map-element-form]')
        ->assertPresent('[data-testid=tab-walkways][aria-selected=true]');

    // Un toque sobre el andador abre su formulario.
    $page->script(mapEditorOnce('window.__tap(25, 30)'));
    $page->wait(2)->assertScript('window.__picked', [$walk->id])
        ->assertValue('[data-testid="map-form-width"]', '3')
        ->assertPresent('[data-testid=tab-walkways][aria-selected=true]');

    // En Áreas, el mismo punto del suelo es del terreno.
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-areas]")'));
    $page->wait(2)->assertMissing('[data-testid=map-element-form]');
    $page->script(mapEditorOnce('window.__tap(25, 30)'));
    $page->wait(2)->assertScript('window.__picked', [$walk->id, $this->terrain->id])
        ->assertScript('document.querySelector("[data-testid=map-element-form] h2").textContent.trim()', 'Terreno del campus')
        ->assertPresent('[data-testid=tab-areas][aria-selected=true]')
        ->assertNoJavaScriptErrors();
});

it('en Entradas el visor marca dónde está cada entrada, gris la estimada; en otra pestaña no las marca', function () {
    MapElement::factory()->entrance($this->building)->create(['attributes' => ['estimated' => true]]);
    MapElement::factory()->entrance($this->building)->create(['points' => mapLatLng([[20, 20]])]);
    // Los discos del grupo `entradas` de la escena que se ven: dónde está cada uno y si es gris.
    $dots = '(() => { const dots = []; document.querySelector("three-d-stage")._scene.traverseVisible((o) => { if (o.parent?.name === "entradas") dots.push([Math.round(o.position.x) + 0, Math.round(o.position.z) + 0, o.material.color.getHexString() === "8a96a3"]); }); return dots.sort((a, b) => a[1] - b[1]); })()';
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->assertScript($dots, []);

    // Cada disco va en la coordenada guardada de su entrada: la estimada en [20, 0] y la confirmada en [20, 20].
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-entrances]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.edit.tab', 'entrances')
        ->assertScript($dots, [[20, 0, true], [20, 20, false]]);

    $page->script(mapEditorOnce('window.__click("[data-testid=tab-walkways]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.edit.tab', 'walkways')
        ->assertScript($dots, [])
        ->assertNoJavaScriptErrors();
});

it('un toque que abre un elemento deja la cámara donde está; abrirlo desde la lista la lleva a él', function () {
    $camera = '[...document.querySelector("three-d-stage")._camera.position.toArray(), ...document.querySelector("three-d-stage")._controls.target.toArray()]';
    // Cuántos metros se movió la cámara o su objetivo desde que se anotaron en `window.__cam`.
    $moved = 'Math.max(...'.$camera.'.map((v, i) => Math.abs(v - window.__cam[i])))';
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-areas]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.edit.tab', 'areas')->assertScript(mapEditorCameraStill(), true);

    // En Áreas, un toque en el suelo fuera de toda área abre el terreno: su contorno se dibuja y la cámara no se mueve.
    $page->script(mapEditorOnce('(() => { window.__cam = '.$camera.'; return window.__tap(250, 250); })()'));
    $page->assertScript('document.querySelector("[data-testid=map-element-form] h2")?.textContent.trim()', 'Terreno del campus')
        ->assertScript('window.UbicaTec.state.preview.points.length', 4);
    $page->wait(2)->assertScript($moved.' < 0.01', true);

    // Abierto desde la lista, la cámara vuela al terreno entero.
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-form-slot] button")'));
    $page->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 1);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-element-row] button")'));
    $page->assertScript($moved.' > 100', true)->assertNoJavaScriptErrors();
});
