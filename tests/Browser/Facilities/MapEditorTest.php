<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;

/*
| El modo de edición del visor en el editor del mapa (MP-06): el visor dibuja el borrador con el id de cada elemento, la
| vista previa de lo que se teclea y el contorno de lo que se abre; un clic avisa el punto del suelo y el elemento tocado
| sin abrir fichas; al guardar se suelta entero y se arma otra vez. El visor corre sin GPU: se le pregunta a
| window.UbicaTec y se le toca con eventos de puntero en el punto que da su sonda.
*/

beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    User::factory()->admin()->create(['username' => 'admin.mapa']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    // El formulario muestra el nombre del edificio del catálogo: el elemento se liga a uno con ese nombre.
    $this->building = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Y', 'name' => 'Edificio Y']))->create();
    $this->editor = fn () => visit('/login')->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/')->navigate('/facilities/map')->wait(3);
    // Anota lo que avisa el visor y deja `window.__tap(x, z)`: un clic en el punto del suelo [x, z] (metros).
    $this->listen = <<<'JS'
        (() => {
            window.__picked = [];
            window.__points = [];
            window.addEventListener('map-element-picked', (e) => window.__picked.push(e.detail.id));
            window.addEventListener('map-point-picked', (e) => window.__points.push(e.detail));
            window.__tap = (x, z, drag = 0) => {
                const p = window.UbicaTec.screenOf(x, z);
                const stage = document.querySelector('three-d-stage');
                const o = { clientX: p.x, clientY: p.y, pointerType: 'mouse', bubbles: true };
                stage.dispatchEvent(new PointerEvent('pointerdown', o));
                stage.dispatchEvent(new PointerEvent('pointerup', { ...o, clientX: p.x + drag }));
                return true;
            };
            return true;
        })()
        JS;
});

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

    $page->script('window.dispatchEvent(new CustomEvent("map-element-picked", {detail: {id: "'.$this->building->id.'"}}))');
    $page->wait(1)->assertValue('[data-testid="map-form-name"]', 'Edificio Y');

    $page->script('window.dispatchEvent(new CustomEvent("map-point-picked", {detail: {x: 0, z: -110.54}}))');
    $page->wait(1)->assertSee('31.720543, -106.421424')->assertNoJavaScriptErrors();
});

it('un clic en el visor avisa el punto del suelo y el edificio tocado, sin abrir fichas', function () {
    $other = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Edificio Z']))
        ->create(['points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]])]);
    $page = ($this->editor)();
    $page->script($this->listen);

    // Arrastrar no es un clic; un clic en el suelo solo da el punto.
    $page->script('window.__tap(20, 10, 40)');
    $page->assertScript('window.__points.length', 0);
    $page->script('window.__tap(200, 100)');
    $page->assertScript('window.__points.length', 1)->assertScript('window.__picked.length', 0);

    // Un clic en el edificio da su id y el punto del suelo, en metros con 2 decimales.
    $page->script('window.__tap(20, 10)');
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
    $page->script('(() => { navigator.clipboard.writeText = (text) => { window.__copied = text; return Promise.resolve(); }; return true; })()');
    $page->click('[data-testid="map-editor-copy"]')
        ->assertScript('window.__copied === document.querySelector("[data-testid=map-editor-point] .font-mono").textContent', true)
        ->assertSee('Copiado');

    // Lo que se teclea en una coordenada llega al visor como vista previa.
    $page->fill('[aria-label="Coordenada 1"]', '31.720543, -106.421424')->wait(2)
        ->assertScript('window.UbicaTec.state.preview.points[0][1] < -100', true);

    // Con el formulario abierto, un clic en otro edificio solo lee el punto: el formulario y lo tecleado siguen ahí.
    $page->script('(() => { window.__read = document.querySelector("[data-testid=map-editor-point] .font-mono").textContent; return window.__tap(220, 10); })()');
    $page->wait(2)->assertScript('window.__picked', [$this->building->id, $other->id])
        ->assertValue('[data-testid="map-form-name"]', 'Edificio Y')
        ->assertValue('[aria-label="Coordenada 1"]', '31.720543, -106.421424')
        ->assertScript('document.querySelector("[data-testid=map-editor-point] .font-mono").textContent !== window.__read', true);

    // Al volver a la lista se borra la vista previa, y al cambiar de pestaña el visor se entera.
    $page->click('Volver a la lista')->wait(1)->assertScript('window.UbicaTec.state.preview', null);
    $page->click('[data-testid="tab-walkways"]')->wait(1)
        ->assertScript('window.UbicaTec.state.edit.tab', 'walkways')
        // Con el modo apagado un clic ya no avisa nada.
        ->assertScript('(window.UbicaTec.disableEdit(), window.__tap(200, 100), window.__points.length)', 3)
        ->assertNoJavaScriptErrors();
});

it('con el interior de un edificio abierto, un clic en un espacio avisa el espacio', function () {
    $space = MapElement::factory()->space($this->building)->create(['key' => 'Oficina 1', 'name' => 'Oficina 1']);
    $page = ($this->editor)();
    $page->script($this->listen);

    // La sonda del visor abre el interior del edificio en el piso del espacio.
    $page->script('(() => { window.UbicaTec.probe('.json_encode($this->building->key.'|Oficina 1').'); return true; })()');
    $page->wait(1)->script('window.__tap(5, 6)');
    $page->assertScript('window.__picked', [$space->id])
        ->assertScript('window.UbicaTec.state.stack.length', 0)
        ->assertNoJavaScriptErrors();
});

it('al guardar, el visor se suelta entero y se arma otra vez con el borrador nuevo', function () {
    $page = ($this->editor)();
    $page->script($this->listen);
    $page->assertScript('window.UbicaTec.data.BUILDINGS.length', 1);
    $page->script('(() => { const stage = document.querySelector("three-d-stage"); window.__old = { api: window.UbicaTec, stage, gl: stage._renderer.getContext() }; return true; })()');

    app(SaveMapBuilding::class)->handle($this->campus, null, ['code' => 'Z', 'name' => 'Edificio Z',
        'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 1]]);

    // Tres guardados seguidos: queda un solo visor, con el borrador recién leído.
    foreach ([1, 2, 3] as $ignored) {
        $page->script('window.dispatchEvent(new CustomEvent("map-editor-reload"))');
        $page->wait(3);
    }

    $page->assertScript('window.UbicaTec.data.BUILDINGS.length', 2)
        ->assertScript('window.UbicaTec !== window.__old.api', true)
        ->assertScript('document.querySelectorAll("three-d-stage").length', 1)
        ->assertScript('document.querySelectorAll("#labels .ut-lbl").length', 2)
        ->assertScript('window.__old.stage.isConnected === false && window.__old.stage._disposed === true && window.__old.stage._renderer === null', true)
        ->assertScript('window.__old.gl.isContextLost()', true)
        ->assertScript('document.querySelector("#ubicatec-root").dataset.map.includes("/facilities/map/draft.json?t=")', true)
        ->assertScript('window.UbicaTec.state.edit.tab', 'buildings');

    // Los oyentes del visor anterior ya no contestan: la vista previa solo le llega al nuevo.
    $page->assertScript('(window.dispatchEvent(new CustomEvent("map-editor-preview", {detail: {shape: "line", points: [[0, -5], [100, -5]]}})), [window.__old.api.state.preview, window.UbicaTec.state.preview.shape])', [null, 'line']);

    // Un clic lo contesta un solo visor; guardar en el formulario que abre suelta ese visor y arma otro.
    $page->script('window.__tap(20, 10)');
    $page->assertScript('window.__picked', [$this->building->id])->assertScript('window.__points.length', 1);
    $page->script('(() => { window.__before = window.UbicaTec; return true; })()');
    $page->wait(1)->click('[data-testid="map-form-save"]')->wait(4)
        ->assertScript('window.UbicaTec !== window.__before && window.UbicaTec.data.BUILDINGS.length === 2', true)
        ->assertNoJavaScriptErrors();
});

it('sin WebGL el editor dice por qué no hay visor, también después de guardar', function () {
    $page = visit('/login');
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
        ->navigate('/facilities/map')->wait(2)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('GPU bloqueada en la prueba');

    $page->script('window.dispatchEvent(new CustomEvent("map-editor-reload"))');
    $page->wait(2)
        ->assertScript('document.querySelector("#ubicatec-root").dataset.map.includes("?t=")', true)
        ->assertScript('document.querySelectorAll("three-d-stage").length', 1)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('no permite gráficos 3D (WebGL)')
        ->assertSee('GPU bloqueada en la prueba');
});
