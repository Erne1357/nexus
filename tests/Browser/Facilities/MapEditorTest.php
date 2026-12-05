<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapCoordinate;

/*
| El modo de edición del visor en el editor del mapa (MP-06): el visor dibuja el borrador con el id de cada elemento, la
| vista previa de lo que se teclea y el contorno de lo que se abre; un clic avisa el punto del suelo y el elemento tocado
| sin abrir fichas; al guardar se suelta entero y se arma otra vez. El visor corre sin GPU: se le pregunta a
| window.UbicaTec y se le toca con eventos de puntero en el punto que da su sonda. Los botones y campos de la página se
| accionan desde el propio documento (`window.__click`, `window.__type`, `window.__select`) y no con `click`, `select` o
| `fill` de Playwright: sin GPU el visor 3D mantiene ocupado el hilo de la página, y Playwright, que espera a que el
| elemento esté estable, pasa de su límite de 5 s. Y el plugin repite cada `script` que no contesta en un segundo (hasta
| cinco): un script con efecto, como un clic o un toque, se correría varias veces; por eso va envuelto en
| `mapEditorOnce()`, que lo hace correr una sola vez.
*/

/**
 * Envuelve un script para que, si el plugin lo manda dos veces, la segunda no haga nada (devuelve lo de la primera). El
 * plugin repite cada `script` y `assertScript` que no termina en un segundo, hasta cinco, y la página los corre todos.
 */
function mapEditorOnce(string $script): string
{
    static $calls = 0;
    $key = 'k'.++$calls;

    return "(() => { window.__ran ??= {}; return '{$key}' in window.__ran ? window.__ran.{$key} : (window.__ran.{$key} = ({$script})); })()";
}

/**
 * Un script que contesta true cuando la cámara del visor ya está quieta, para esperar el fin de un vuelo con `assertScript`
 * en lugar de con el reloj. Quieta es: la misma posición y el mismo objetivo (al centímetro) en una primera lectura, en otra
 * al menos 300 ms después y en otra dos cuadros después de esa. Un vuelo avanza con el reloj pero solo se ve en cada cuadro:
 * si la página se queda sin cuadros a medio vuelo (sin GPU pasa), el primer cuadro que llega mueve la cámara y la cuenta
 * empieza otra vez. Solo lee y anota su última lectura (cada espera, la suya): repetirlo no cambia nada.
 */
function mapEditorCameraStill(): string
{
    static $calls = 0;
    $key = 's'.++$calls;

    return <<<JS
        (() => {
            const stage = document.querySelector('three-d-stage');
            const at = [...stage._camera.position.toArray(), ...stage._controls.target.toArray()];
            const frame = stage._renderer.info.render.frame, now = performance.now(), seen = (window.__still ??= {}).{$key};
            if (!seen || at.some((v, i) => Math.abs(v - seen.at[i]) >= 0.01)) {
                window.__still.{$key} = { at, now };
                return false;
            }
            if (seen.late === undefined && now - seen.now >= 300) seen.late = frame;
            return seen.late !== undefined && frame - seen.late >= 2;
        })()
        JS;
}

beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    User::factory()->admin()->create(['username' => 'admin.mapa']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    // El formulario muestra el nombre del edificio del catálogo: el elemento se liga a uno con ese nombre.
    $this->building = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Y', 'name' => 'Edificio Y']))->create();
    $this->editor = fn () => visit('/login')->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/')->navigate('/facilities/map')->wait(3);
    // Anota lo que avisa el visor y deja `window.__tap(x, z)` (un clic en el punto del suelo [x, z], en metros),
    // `window.__click(selector)`, `window.__type(selector, texto)` y `window.__select(selector, valor)`.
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
            window.__click = (selector) => {
                document.querySelector(selector).click();
                return true;
            };
            window.__type = (selector, text) => {
                const field = document.querySelector(selector);
                field.value = text;
                field.dispatchEvent(new Event('input', { bubbles: true }));
                return true;
            };
            window.__select = (selector, value) => {
                const field = document.querySelector(selector);
                field.value = value;
                field.dispatchEvent(new Event('change', { bubbles: true }));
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

it('al guardar, el visor se suelta entero y se arma otra vez con el borrador nuevo', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->assertScript('window.UbicaTec.data.BUILDINGS.length', 1);

    // El admin lleva la cámara a un lugar (aquí, con una vista previa) y pasa a 3D: después de guardar sigue ahí. Cada
    // vuelo se espera por su condición y no por el reloj: pasar a 3D parte de donde esté el objetivo en ese instante, y la
    // cámara que se anota tiene que ser la del final del vuelo.
    $page->script(mapEditorOnce('(() => { window.UbicaTec.preview({shape: "polygon", points: [[200, 0], [240, 0], [240, 20], [200, 20]]}); return true; })()'));
    $page->assertScript('(() => { const t = document.querySelector("three-d-stage")._controls.target; return Math.hypot(t.x - 220, t.z - 10) < 0.5; })()', true);
    $page->script(mapEditorOnce('(() => { document.querySelector("#v3").click(); return true; })()'));
    $page->assertScript(mapEditorCameraStill(), true);
    $page->script(mapEditorOnce('(() => { window.UbicaTec.preview({shape: "polygon", points: []}); const stage = document.querySelector("three-d-stage"); window.__old = { api: window.UbicaTec, stage, gl: stage._renderer.getContext(), camera: stage._camera.position.toArray() }; return true; })()'));

    app(SaveMapBuilding::class)->handle($this->campus, null, ['code' => 'Z', 'name' => 'Edificio Z',
        'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 1]]);

    // Tres guardados seguidos: queda un solo visor, con el borrador recién leído.
    foreach ([1, 2, 3] as $ignored) {
        $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-editor-reload"))'));
        $page->wait(3);
    }

    $page->assertScript('window.UbicaTec.data.BUILDINGS.length', 2)
        ->assertScript('window.UbicaTec !== window.__old.api', true)
        ->assertScript('document.querySelectorAll("three-d-stage").length', 1)
        ->assertScript('document.querySelectorAll("#labels .ut-lbl").length', 2)
        ->assertScript('window.__old.stage.isConnected === false && window.__old.stage._disposed === true && window.__old.stage._renderer === null', true)
        ->assertScript('window.__old.gl.isContextLost()', true)
        ->assertScript('document.querySelector("#ubicatec-root").dataset.map.includes("/facilities/map/draft.json?t=")', true)
        ->assertScript('window.UbicaTec.state.edit.tab', 'buildings')
        ->assertScript('window.UbicaTec.state.view', '3d')
        ->assertScript('(() => { const stage = document.querySelector("three-d-stage"), c = stage._camera.position, t = stage._controls.target, o = window.__old.camera; return Math.hypot(c.x - o[0], c.y - o[1], c.z - o[2]) < 0.5 && Math.hypot(t.x - 220, t.z - 10) < 0.5; })()', true);

    // Los oyentes del visor anterior ya no contestan: la vista previa solo le llega al nuevo.
    $page->assertScript('(window.dispatchEvent(new CustomEvent("map-editor-preview", {detail: {shape: "line", points: [[0, -5], [100, -5]]}})), [window.__old.api.state.preview, window.UbicaTec.state.preview.shape])', [null, 'line']);

    // Un clic lo contesta un solo visor; guardar en el formulario que abre suelta ese visor y arma otro.
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->assertScript('window.__picked', [$this->building->id])->assertScript('window.__points.length', 1);
    $page->script(mapEditorOnce('(() => { window.__before = window.UbicaTec; return true; })()'));
    $page->wait(1)->assertValue('[data-testid="map-form-name"]', 'Edificio Y')->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(4)->assertScript('window.UbicaTec !== window.__before && window.UbicaTec.data.BUILDINGS.length === 2', true)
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

    $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-editor-reload"))'));
    $page->wait(2)
        ->assertScript('document.querySelector("#ubicatec-root").dataset.map.includes("?t=")', true)
        ->assertScript('document.querySelectorAll("three-d-stage").length', 1)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('no permite gráficos 3D (WebGL)')
        ->assertSee('GPU bloqueada en la prueba');
});

it('la falla tardía de un arranque que un guardado ya reemplazó no tapa el visor nuevo', function () {
    $page = visit('/login');
    // La primera lectura del borrador falla 2.5 s después de pedirse; para entonces un guardado ya arrancó otro visor.
    $page->page()->context()->addInitScript(<<<'JS'
        const realFetch = window.fetch;
        let first = true;
        window.fetch = (url, ...rest) => {
            if (first && String(url).includes('/facilities/map/draft.json')) {
                first = false;
                return new Promise((resolve, reject) => setTimeout(() => reject(new Error('red caída en la prueba')), 2500));
            }
            return realFetch(url, ...rest);
        };
        JS);

    $page->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')->assertPathIs('/')
        ->navigate('/facilities/map')->wait(1);
    $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-editor-reload"))'));
    $page->wait(5)
        ->assertScript('document.querySelector("#ubicatec-root").classList.contains("ut-failed")', false)
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 1)
        ->assertNoJavaScriptErrors();
});

it('el admin cambia la descripción de un edificio, la publica y el Inicio la muestra', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-element-row] button")'));
    $page->wait(2)->script(mapEditorOnce('window.__type(\'textarea[wire\\\\:model="form.description"]\', "Laboratorios renovados")'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(3)->assertSee('Cambios sin publicar')->script(mapEditorOnce('window.__click("[data-testid=map-editor-publish]")'));
    $page->wait(1)->assertSee('Se publicará el borrador')->script(mapEditorOnce('window.__click("[data-testid=map-publish-confirm]")'));
    $page->wait(3)->assertSee('Cambios sin publicar: 0')->assertNoJavaScriptErrors();

    $page->navigate('/')->wait(3)->assertScript('window.UbicaTec.data.BUILDINGS[0].desc', 'Laboratorios renovados');
});

it('el admin da de alta un edificio con «Nuevo edificio» y la lista lo muestra', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->wait(2)->assertValue('[data-testid="map-form-code"]', '');

    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-code]", "Z")'));
    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-name]", "Edificio Z")'));
    foreach (['form.category' => 'Salones', 'form.floors' => '1'] as $model => $value) {
        $page->script(mapEditorOnce('(() => { const field = document.querySelector(\'select[wire\\\\:model="'.$model.'"]\'); field.value = "'.$value.'"; field.dispatchEvent(new Event("change", { bubbles: true })); return true; })()'));
    }
    // 40 × 20 m a 200 m del origen, dentro del terreno.
    foreach (['31.719543, -106.419312', '31.719543, -106.418890', '31.719362, -106.418890', '31.719362, -106.419312'] as $index => $corner) {
        $page->script(mapEditorOnce('window.__type(\'[aria-label="Coordenada '.($index + 1).'"]\', "'.$corner.'")'));
    }

    // El visor dibuja las cuatro esquinas tecleadas; al guardar, la lista y el visor traen el edificio nuevo.
    $page->wait(3)->assertScript('window.UbicaTec.state.preview.points.length', 4);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(4)->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 2)
        ->assertSee('Edificio Z')
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 2)
        ->assertNoJavaScriptErrors();

    expect(Building::query()->where('code', 'Z')->sole()->name)->toBe('Edificio Z');
});

/*
| La pestaña Espacios (MP-08, MP-09). Como los de arriba, estos casos accionan la página desde su propio documento
| (`window.__click`, `window.__type`, `window.__select`), no con las acciones de Playwright.
*/

it('en Espacios, el edificio del filtro se abre por dentro y tocar un espacio abre su formulario', function () {
    MapElement::factory()->space($this->building)->create(['key' => 'Oficina 1', 'name' => 'Oficina 1']);
    $other = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Edificio Z']))
        ->create(['points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 2]]);
    // El único espacio de «Edificio Z» está en el piso 2, y es amplio: visto desde arriba, un piso alto se desplaza unos metros.
    $upstairs = MapElement::factory()->space($other, 2)->create(['key' => 'Oficina 2', 'name' => 'Oficina 2', 'points' => mapLatLng([[205, 3], [235, 3], [235, 17], [205, 17]])]);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    // Sin edificio elegido no hay interior abierto; al elegirlo en el filtro, el visor lo abre y la lista se acota.
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-spaces]")'));
    $page->wait(2)
        ->assertScript('window.UbicaTec.state.edit.tab', 'spaces')
        ->assertScript('window.UbicaTec.state.open', null)
        ->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 2)
        ->assertMissing('[data-testid=map-editor-new]');
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-building]", "'.$this->building->building_id.'")'));
    $page->wait(2)
        ->assertScript('window.UbicaTec.state.open', $this->building->key)
        ->assertScript('window.UbicaTec.state.floor', 1)
        ->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 1)
        ->assertPresent('[data-testid=map-editor-new]');

    // Tocar otro edificio lo abre por dentro (en el piso que tiene espacios) y la lista pasa a ese edificio, sin abrir su formulario.
    $page->script(mapEditorOnce('window.__tap(220, 10)'));
    $page->wait(2)->assertScript('window.__picked', [$other->id])
        ->assertScript('window.UbicaTec.state.open', $other->key)
        ->assertScript('window.UbicaTec.state.floor', 2)
        ->assertValue('[data-testid=map-filter-building]', $other->building_id)
        ->assertSee('Oficina 2')->assertDontSee('Oficina 1')
        ->assertMissing('[data-testid=map-element-form]');

    // Tocar un espacio abre su formulario; su contorno se dibuja a la altura de su piso, sobre el interior abierto.
    $page->script(mapEditorOnce('window.__tap(222, 10)'));
    $page->wait(3)->assertScript('window.__picked', [$other->id, $upstairs->id])
        ->assertValue('[data-testid="map-form-name"]', 'Oficina 2')
        ->assertScript('window.UbicaTec.state.preview.points.length', 4)
        ->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$other->key, 2])
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("vista_previa").position.y > 6', true);

    // Con el formulario abierto un toque solo lee el punto: el interior y el formulario siguen como estaban.
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', $other->key)
        ->assertValue('[data-testid="map-form-name"]', 'Oficina 2')
        ->assertSee('Punto leído');

    // Al quitar el filtro o cambiar de pestaña el interior se cierra.
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-form-slot] button")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', $other->key);
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-building]", "")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', null);
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-building]", "'.$this->building->building_id.'")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', $this->building->key);
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-buildings]")'));
    $page->wait(2)
        ->assertScript('window.UbicaTec.state.open', null)
        ->assertScript('window.UbicaTec.state.edit.tab', 'buildings')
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

    $page->script(mapEditorOnce('window.__click("[data-testid=tab-spaces]")'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-building]", "'.$other->building_id.'")'));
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
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-building]", "")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', null);
    $page->script(mapEditorOnce('window.__tapScene(235, 0, 17)'));
    $page->assertScript($read(235, 17), 'leído')->assertNoJavaScriptErrors();
});

it('el admin da de alta una oficina en Espacios y sale en la lista y en el borrador', function () {
    $corners = array_map(fn (array $point): string => MapCoordinate::format(...$point), mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]));
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    $page->script(mapEditorOnce('window.__click("[data-testid=tab-spaces]")'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-building]", "'.$this->building->building_id.'")'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-floor]", "1")'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->wait(2)
        ->assertValue('[data-testid=map-form-building]', $this->building->building_id)
        ->assertValue('[data-testid=map-form-floor]', '1');

    $page->script(mapEditorOnce('window.__select("[data-testid=map-form-kind]", "office")'));
    $page->wait(1);
    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-name]", "Cubículo 7")'));
    foreach ($corners as $index => $corner) {
        $page->script(mapEditorOnce('window.__type(\'[aria-label="Coordenada '.($index + 1).'"]\', "'.$corner.'")'));
    }

    // El visor dibuja lo tecleado; al guardar, la lista y el borrador traen la oficina y el interior del edificio queda abierto.
    $page->wait(3)->assertScript('window.UbicaTec.state.preview.points.length', 4);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(4)
        ->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 1)
        ->assertSee('Oficina Cubículo 7')
        ->assertScript('window.UbicaTec.data.SPACES.map((s) => s.name)', ['Cubículo 7'])
        ->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$this->building->key, 1])
        ->assertNoJavaScriptErrors();

    expect(MapElement::query()->where('kind', MapElementKind::Office)->sole())->name->toBe('Cubículo 7')->floor->toBe(1)->building_id->toBe($this->building->building_id);
});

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
