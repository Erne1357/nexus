<?php

use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());

it('el visor del editor dibuja el borrador y la vista previa de lo tecleado', function () {
    $space = MapElement::factory()->space($this->building)->create(['key' => 'Oficina 1', 'name' => 'Oficina 1']);
    $green = MapElement::factory()->for($this->campus)->create();
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $entrance = MapElement::factory()->entrance($this->building)->create();
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $stalls = MapElement::factory()->stallRow($parking)->create();

    ($this->editor)()
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 1)
        ->assertScript('window.UbicaTec.data.BUILDINGS[0].eid', $this->building->id)
        ->assertScript('window.UbicaTec.data.SPACES[0].eid', $space->id)
        ->assertScript('window.UbicaTec.data.TERRAIN_ID', $this->terrain->id)
        ->assertScript('window.UbicaTec.data.GROUNDS[0].eid', $parking->id)
        ->assertScript('window.UbicaTec.data.WALKS[0].eid', $walkway->id)
        ->assertScript('window.UbicaTec.data.DOORS[0].eid', $entrance->id)
        // Un área verde del borrador llega como {id, p} y queda como sus puntos, con su id.
        ->assertScript('window.UbicaTec.data.GREENS[0].eid', $green->id)
        ->assertScript('Array.isArray(window.UbicaTec.data.GREENS[0]) && window.UbicaTec.data.GREENS[0].length === 4', true)
        ->assertScript('window.UbicaTec.state.view', '2d')
        ->assertScript('window.UbicaTec.state.edit.tab', 'buildings')
        ->assertScript('typeof window.UbicaTec.preview', 'function')
        ->assertScript('(window.UbicaTec.preview({shape: "polygon", points: [[200, 0], [240, 0], [240, 20], [200, 20]]}), window.UbicaTec.state.preview.points.length)', 4)
        ->assertScript('(window.UbicaTec.preview({shape: "polygon", points: []}), window.UbicaTec.state.preview)', null)
        // Lo que no es una lista de pares [x, z] finitos borra la vista previa que había, sin error.
        ->assertScript('(window.UbicaTec.preview({shape: "polygon", points: [[0, 0], [10, 0], [10, 10]]}), window.UbicaTec.preview({shape: "polygon", points: "x"}), window.UbicaTec.state.preview)', null)
        ->assertScript('(window.UbicaTec.preview({shape: "polygon", points: [[0, 0], [10, 0], [10, 10]]}), window.UbicaTec.preview({shape: "polygon", points: [[0, 0], null]}), window.UbicaTec.state.preview)', null)
        ->assertScript('(window.UbicaTec.preview({shape: "point", points: [[null, null]]}), window.UbicaTec.state.preview)', null)
        ->assertScript('(window.dispatchEvent(new CustomEvent("map-editor-preview", {detail: {shape: "line", points: [[0, -5], [100, -5]]}})), window.UbicaTec.state.preview.shape)', 'line')
        // Lo que el formulario abre se dibuja con su forma: una línea, un punto o los dos extremos de una fila de cajones.
        ->assertScript('(window.UbicaTec.enableEdit({tab: "walkways", selected: "'.$walkway->id.'"}), [window.UbicaTec.state.preview.shape, window.UbicaTec.state.preview.points.length])', ['line', 2])
        ->assertScript('(window.UbicaTec.enableEdit({tab: "entrances", selected: "'.$entrance->id.'"}), [window.UbicaTec.state.preview.shape, window.UbicaTec.state.preview.points.length])', ['point', 1])
        ->assertScript('(window.UbicaTec.enableEdit({tab: "parkings", selected: "'.$stalls->id.'"}), [window.UbicaTec.state.preview.shape, window.UbicaTec.state.preview.points.length])', ['segment', 2])
        ->assertScript('(window.UbicaTec.enableEdit({tab: "areas", selected: "'.$green->id.'"}), [window.UbicaTec.state.preview.shape, window.UbicaTec.state.preview.points.length])', ['polygon', 4])
        ->assertScript('performance.getEntriesByType("resource").some((r) => /\/edit-[^\/]*\.js/.test(r.name))', true)
        ->assertNoJavaScriptErrors();
});

it('tocar un edificio en el visor abre su formulario', function () {
    $page = ($this->editor)();

    $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-element-picked", {detail: {id: "'.$this->building->id.'"}}))'));
    $page->wait(1)->assertValue('[data-testid="map-form-name"]', 'Edificio Y');

    $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-point-picked", {detail: {x: 0, z: -110.54}}))'));
    $page->wait(1)->assertSee('31.720543, -106.421424')->assertNoJavaScriptErrors();
});

it('con el interior de un edificio abierto, un clic en un espacio avisa el espacio', function () {
    $space = MapElement::factory()->space($this->building)->create(['key' => 'Oficina 1', 'name' => 'Oficina 1']);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    // La sonda del visor abre el interior del edificio en el piso del espacio.
    $page->script(mapEditorOnce('(() => { window.UbicaTec.probe('.json_encode($this->building->key.'|Oficina 1').'); return true; })()'));
    $page->wait(1)->script(mapEditorOnce('window.__tap(5, 6)'));
    $page->assertScript('window.__picked', [$space->id])
        ->assertScript('window.UbicaTec.state.stack.length', 0)
        // El marco del editor no guarda lugar para el panel ni muestra «Usted está aquí» (ni su globo en la escena).
        ->assertScript('getComputedStyle(document.querySelector("#ubicatec-root")).getPropertyValue("--peek").trim()', '0px')
        ->assertScript('getComputedStyle(document.querySelector("#pin")).display', 'none')
        ->assertScript('(() => { let cones = 0; document.querySelector("three-d-stage")._scene.traverseVisible((o) => { if (o.geometry?.type === "ConeGeometry") cones++; }); return cones; })()', 0)
        // En un marco angosto el visor anota en el propio marco el lugar del panel: el del editor sigue en cero.
        ->resize(1200, 800)->wait(1)
        ->assertScript('document.querySelector("#ubicatec-root").style.getPropertyValue("--peek") !== ""', true)
        ->assertScript('getComputedStyle(document.querySelector("#ubicatec-root")).getPropertyValue("--peek").trim()', '0px')
        ->assertNoJavaScriptErrors();
});

it('sin WebGL el editor dice por qué no hay visor, también después de guardar', function () {
    $page = visit(route('login', absolute: false));
    // Un navegador sin WebGL: getContext devuelve null y avisa el motivo, como Chrome con la GPU bloqueada.
    $page->page()->context()->addInitScript(<<<'JS'
        const getContext = HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext = function (type, ...rest) {
            if (!String(type).startsWith('webgl')) return getContext.call(this, type, ...rest);
            this.dispatchEvent(new WebGLContextEvent('webglcontextcreationerror', { statusMessage: 'GPU bloqueada en la prueba' }));
            return null;
        };
        JS);

    $page->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')->assertPathIs('/')
        ->navigate(route('facilities.map', absolute: false))->wait(2)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('GPU bloqueada en la prueba');

    $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-editor-reload"))'));
    $page->wait(2)
        ->assertScript('document.querySelector("#ubicatec-root").dataset.map.includes("?t=")', true)
        ->assertScript('document.querySelectorAll("three-d-stage").length', 1)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('no permite gráficos 3D (WebGL)')
        ->assertSee('GPU bloqueada en la prueba');
});

it('la falla tardía de un arranque que un guardado ya reemplazó no tapa el visor nuevo', function () {
    $page = visit(route('login', absolute: false));
    // La primera lectura del borrador falla 2.5 s después de pedirse; para entonces un guardado ya arrancó otro visor.
    $page->page()->context()->addInitScript(<<<'JS'
        const realFetch = window.fetch;
        let first = true;
        window.fetch = (url, ...rest) => {
            if (first && String(url).includes('/editor-del-mapa/borrador.json')) {
                first = false;
                return new Promise((resolve, reject) => setTimeout(() => reject(new Error('red caída en la prueba')), 2500));
            }
            return realFetch(url, ...rest);
        };
        JS);

    $page->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')->assertPathIs('/')
        ->navigate(route('facilities.map', absolute: false))->wait(1);
    $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-editor-reload"))'));
    $page->wait(5)
        ->assertScript('document.querySelector("#ubicatec-root").classList.contains("ut-failed")', false)
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 1)
        ->assertNoJavaScriptErrors();
});
