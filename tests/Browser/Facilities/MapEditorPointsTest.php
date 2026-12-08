<?php

use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());

it('un clic en el visor avisa el punto del suelo y el edificio tocado, sin abrir fichas', function () {
    $other = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Edificio Z']))
        ->create(['points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]])]);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    // Arrastrar no es un clic; un clic en el suelo solo da el punto.
    $page->script(mapEditorOnce('window.__tap(20, 10, 40)'));
    $page->assertScript('window.__points.length', 0);
    $page->script(mapEditorOnce('window.__tap(200, 100)'));
    $page->assertScript('window.__points.length', 1)->assertScript('window.__picked.length', 0);

    // Un clic en el edificio da su id y el punto del suelo, en metros con 2 decimales.
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->assertScript('window.__picked', [$this->building->id])
        ->assertScript('Math.abs(window.__points[1].x - 20) < 3 && Math.abs(window.__points[1].z - 10) < 3', true)
        ->assertScript('window.__points.every((p) => p.x === +p.x.toFixed(2) && p.z === +p.z.toFixed(2))', true)
        ->assertScript('window.UbicaTec.state.stack.length', 0)
        ->assertScript('location.hash === "" && localStorage.getItem("ubicatec.recent") === null', true)
        ->assertScript('document.querySelector("#drawer").classList.contains("ut-open")', false);

    // La página abre el formulario del edificio, el visor dibuja su contorno y la coordenada leída se puede copiar.
    $page->wait(2)->assertValue('[data-testid="map-form-name"]', 'Edificio Y')
        ->assertScript('window.UbicaTec.state.preview.points.length', 4)
        ->assertSee('Punto leído');
    $page->script(mapEditorOnce('(() => { navigator.clipboard.writeText = (text) => { window.__copied = text; return Promise.resolve(); }; return true; })()'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-copy]")'));
    $page->assertScript('window.__copied === document.querySelector("[data-testid=map-editor-point] .font-mono").textContent', true)
        ->assertSee('Copiado');

    // Con el permiso negado o sin portapapeles (HTTP sin cifrar) la coordenada queda seleccionada para copiarla a mano.
    $selected = 'window.getSelection().toString() === document.querySelector("[data-testid=map-editor-point] .font-mono").textContent';
    $page->script(mapEditorOnce('(() => { navigator.clipboard.writeText = () => Promise.reject(new Error("denegado")); return true; })()'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-copy]")'));
    $page->assertScript($selected, true)->assertSee('Cópiala a mano');
    $page->script(mapEditorOnce('(() => { window.getSelection().removeAllRanges(); Object.defineProperty(navigator, "clipboard", { value: undefined, configurable: true }); return true; })()'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-copy]")'));
    $page->assertScript($selected, true);

    // Lo que se teclea en una coordenada llega al visor como vista previa.
    $page->script(mapEditorOnce('window.__type(\'[aria-label="Coordenada 1"]\', "31.720543, -106.421424")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.preview.points[0][1] < -100', true);

    // Con el formulario abierto, un clic en otro edificio solo lee el punto: el formulario y lo tecleado siguen ahí.
    $page->script(mapEditorOnce('(() => { window.__read = document.querySelector("[data-testid=map-editor-point] .font-mono").textContent; return window.__tap(220, 10); })()'));
    $page->wait(2)->assertScript('window.__picked', [$this->building->id, $other->id])
        ->assertValue('[data-testid="map-form-name"]', 'Edificio Y')
        ->assertValue('[aria-label="Coordenada 1"]', '31.720543, -106.421424')
        ->assertScript('document.querySelector("[data-testid=map-editor-point] .font-mono").textContent !== window.__read', true);

    // Al volver a la lista se borra la vista previa, y al cambiar de pestaña el visor se entera.
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-form-slot] button")'));
    $page->wait(1)->assertPresent('[data-testid="map-element-row"]')->assertScript('window.UbicaTec.state.preview', null);
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-walkways]")'));
    $page->wait(1)->assertScript('window.UbicaTec.state.edit.tab', 'walkways')
        // Con el modo apagado un clic ya no avisa nada.
        ->assertScript(mapEditorOnce('(window.UbicaTec.disableEdit(), window.__tap(200, 100), window.__points.length)'), 3)
        ->assertNoJavaScriptErrors();
});

it('con un piso alto abierto, el punto leído es el que se tocó sobre sus espacios y no el del suelo de abajo', function () {
    $other = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Edificio Z']))
        ->create(['points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 2]]);
    MapElement::factory()->space($other, 2)->create(['key' => 'Oficina 2', 'name' => 'Oficina 2', 'points' => mapLatLng([[205, 3], [235, 3], [235, 17], [205, 17]])]);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    // `window.__screen(x, y, z)`: dónde cae en pantalla un punto de la escena, sin la sonda del visor ni redondeo al pixel
    // (`off`: a cuántos pixeles del centro); `window.__tapScene(x, y, z)`: un clic ahí.
    $page->script(<<<'JS'
        (() => {
            window.__screen = (x, y, z) => {
                const stage = document.querySelector('three-d-stage'), camera = stage._camera, r = stage.getBoundingClientRect();
                camera.updateMatrixWorld();
                const v = new camera.position.constructor(x, y, z).project(camera);
                return { x: r.left + (v.x * .5 + .5) * r.width, y: r.top + (-v.y * .5 + .5) * r.height, off: Math.hypot(v.x * r.width, v.y * r.height) / 2 };
            };
            window.__tapScene = (x, y, z) => {
                const p = window.__screen(x, y, z), o = { clientX: p.x, clientY: p.y, pointerType: 'mouse', bubbles: true };
                const stage = document.querySelector('three-d-stage');
                stage.dispatchEvent(new PointerEvent('pointerdown', o));
                stage.dispatchEvent(new PointerEvent('pointerup', o));
                return true;
            };
            return true;
        })()
        JS);
    $read = fn (int $x, int $z): string => '(() => { const p = window.__points.at(-1); return Math.hypot(p.x - '.$x.', p.z - '.$z.') < 0.05 ? "leído" : JSON.stringify(p); })()';

    // Se llega a los espacios por el formulario del edificio: tocarlo en Edificios lo abre, y «Espacios» y «Piso 2» siguen.
    $page->script(mapEditorOnce('window.__tap(220, 10)'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-spaces]")'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-floor-2]")'));
    $page->wait(2)
        ->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$other->key, 2])
        // Lejos del centro de la pantalla: en el centro el suelo y el piso alto caen en el mismo pixel.
        ->assertScript('window.__screen(235, 7.9, 17).off > 20', true);

    // La esquina (235, 17) del techo de la oficina del piso 2: a 7.9 m del suelo (el piso a 6 m, su losa de .5 m y muros de 1.4 m).
    $page->script(mapEditorOnce('window.__tapScene(235, 7.9, 17)'));
    $page->assertScript($read(235, 17), 'leído')
        // La sonda de las pruebas apunta a esa misma altura: `__tap` toca lo que está dibujado.
        ->assertScript('(() => { const a = window.UbicaTec.screenOf(235, 17), b = window.__screen(235, 7.9, 17); return Math.hypot(a.x - b.x, a.y - b.y) < 1; })()', true);

    // Sin interior abierto se lee el suelo, como siempre.
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-back]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', null);
    $page->script(mapEditorOnce('window.__tapScene(235, 0, 17)'));
    $page->assertScript($read(235, 17), 'leído')->assertNoJavaScriptErrors();
});
