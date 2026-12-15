<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;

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

/**
 * Un script que contesta, en ese orden, los campos pedidos de la sonda del motor de dibujo del visor
 * (`window.UbicaTec.drawState()`): `mapEditorDrawState('active', 'adding', 'points')` da, por ejemplo, [true, false, 4].
 */
function mapEditorDrawState(string ...$fields): string
{
    $list = implode(', ', $fields);

    return "(({ {$list} }) => [{$list}])(window.UbicaTec.drawState())";
}

/**
 * Un script que contesta true cuando el formulario del editor ya está abierto. Después de «Nuevo» se espera en dos pasos,
 * primero esto y luego el motor de dibujo: la vuelta al servidor y la primera carga del trozo de draw.js juntas pasan a
 * veces, en el CI sin GPU, de los 5 s de una sola espera.
 */
function mapEditorFormOpen(): string
{
    return 'document.querySelector("[data-testid=map-editor-form-slot]") !== null';
}

/**
 * Lo común de los casos del motor de dibujo del visor (resources/js/ubicatec/draw.js), después del mundo del editor:
 * `beforeEach(mapEditorWorld()); beforeEach(mapEditorDrawing());`. Deja:
 *
 * - `($this->startDrawing)($tab)`: abre el alta de la pestaña y espera a que el motor empiece a trazar;
 * - `($this->openGreen)()`: guarda un área verde de [100, 100] a [120, 120] y la abre desde la lista de Áreas; la cámara
 *   vuela a ella (a esa distancia un pixel son menos de 15 cm) y quedan sus ocho manijas, las cuatro esquinas y el centro de
 *   cada lado;
 * - `$this->rows`: el script que da el texto de cada renglón de coordenadas del formulario;
 * - `($this->off)($index, $x, $z)`: el script que da a cuántos metros queda de [x, z] el punto `index` del motor, en el
 *   eje en que más se aparta. Los puntos del motor se leen de `window.UbicaTec.state.preview.points`, lo que dibuja.
 *
 * Cada espera es por su condición: el formulario contesta cada cambio del dibujo desde el servidor. Al abrir un formulario
 * se espera en dos pasos (`mapEditorFormOpen()`, arriba), y cada espera es de 10 s y no de 5: en el CI sin GPU, la vuelta
 * al servidor y la primera carga de draw.js a veces pasan de 5 s. tests/Pest.php la regresa a 5 s en cada prueba.
 */
function mapEditorDrawing(): Closure
{
    return function () {
        pest()->browser()->timeout(10_000);
        $this->startDrawing = function (string $tab) {
            $page = ($this->editor)();
            $page->script(mapEditorOnce($this->listen));
            $page->script(mapEditorOnce('window.__click("[data-testid=tab-'.$tab.']")'));
            $page->assertScript('window.UbicaTec.state.edit.tab', $tab);
            $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
            $page->assertScript(mapEditorFormOpen(), true)->assertScript(mapEditorDrawState('active', 'adding', 'points', 'view'), [true, true, 0, '2d']);

            return $page;
        };
        $this->openGreen = function () {
            MapElement::factory()->for($this->campus)->create(['points' => mapLatLng([[100, 100], [120, 100], [120, 120], [100, 120]])]);
            $page = ($this->editor)();
            $page->script(mapEditorOnce($this->listen));
            $page->script(mapEditorOnce('window.__click("[data-testid=tab-areas]")'));
            // El terreno va primero en la lista; el área verde, después.
            $page->assertScript('window.UbicaTec.state.edit.tab', 'areas')->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 2);
            $page->script(mapEditorOnce('(() => { [...document.querySelectorAll("[data-testid=map-element-row] button")].at(-1).click(); return true; })()'));
            $page->assertScript(mapEditorFormOpen(), true)
                ->assertScript(mapEditorDrawState('active', 'adding', 'points', 'handles', 'selected'), [true, false, 4, 8, null])
                ->assertScript(mapEditorCameraStill(), true);

            return $page;
        };
        $this->rows = '[...document.querySelectorAll("[data-testid=map-form-point]")].map((field) => field.value)';
        $this->off = fn (int $index, float $x, float $z): string => '(() => { const p = window.UbicaTec.state.preview.points['.$index.']; return Math.max(Math.abs(p[0] - '.$x.'), Math.abs(p[1] - '.$z.')); })()';
    };
}

/**
 * Lo común de los casos del pegado de andadores (`snapPoint` en resources/js/ubicatec/draw.js), después de los otros dos:
 * `beforeEach(mapEditorWorld()); beforeEach(mapEditorDrawing()); beforeEach(mapEditorSnapping());`. Deja:
 *
 * - `$this->walk`: el otro andador, de [0, 0] a [20, 0];
 * - `($this->near)()`: abre el editor en la pestaña Andadores con la cámara de cerca sobre ese andador. Con el campus entero
 *   a la vista un pixel es cerca de un metro, y un toque «a 1.5 m» no se distingue de uno a 2.5 m; aquí son menos de 25 cm;
 * - `($this->startNear)()`: además abre el alta de un andador y espera a que el motor empiece a trazar;
 * - `($this->last)($x, $z)`: el script que da a cuántos metros queda de [x, z] el último punto puesto o soltado (`lastPoint`
 *   de la sonda, en metros sin redondear), en el eje en que más se aparta;
 * - `($this->away)($point, $x, $z)`: lo mismo, ya en PHP, de un par [lat, lng] guardado o del texto de un renglón del
 *   formulario.
 */
function mapEditorSnapping(): Closure
{
    return function () {
        $this->walk = MapElement::factory()->for($this->campus)->walkway()->create(['points' => mapLatLng([[0, 0], [20, 0]])]);
        $this->near = function () {
            $page = ($this->editor)();
            $page->script(mapEditorOnce($this->listen));
            $page->script(mapEditorOnce('(() => { window.UbicaTec.preview({shape: "line", points: [[0, -10], [30, 10]]}); return true; })()'));
            $page->assertScript('(() => { const t = document.querySelector("three-d-stage")._controls.target; return Math.hypot(t.x - 15, t.z) < 0.5; })()', true)
                ->assertScript(mapEditorCameraStill(), true)
                ->assertScript('(() => { const a = window.UbicaTec.screenOf(0, 0), b = window.UbicaTec.screenOf(20, 0); return 20 / Math.hypot(b.x - a.x, b.y - a.y) < 0.25; })()', true);
            $page->script(mapEditorOnce('window.__click("[data-testid=tab-walkways]")'));
            $page->assertScript('window.UbicaTec.state.edit.tab', 'walkways');

            return $page;
        };
        $this->startNear = function () {
            $page = ($this->near)();
            $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
            $page->assertScript(mapEditorFormOpen(), true)->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, true, 0]);

            return $page;
        };
        $this->last = fn (float $x, float $z): string => '(([x, z]) => Math.max(Math.abs(x - '.$x.'), Math.abs(z - '.$z.')))(window.UbicaTec.drawState().lastPoint)';
        $this->away = function (array|string $point, float $x, float $z): float {
            [$px, $pz] = (new MapProjection)->toMeters(...(is_string($point) ? MapCoordinate::parse($point) : $point));

            return max(abs($px - $x), abs($pz - $z));
        };
    };
}

/**
 * Lo común de los casos de la pestaña Árboles (resources/js/ubicatec/edit.js y el modo de árboles de draw.js), después
 * del mundo del editor: `beforeEach(mapEditorWorld()); beforeEach(mapEditorTrees());`. Deja `($this->trees)()`, que abre
 * el editor en Árboles, ya con el arrastre de los árboles cargado, y anota en `window.__trees` cada `map-trees-changed`,
 * en `window.__placed` cuántos `map-tree-placed` y en `window.__viewer` el visor con que abrió (si la página lo arma otra
 * vez, `window.UbicaTec` es otro).
 */
function mapEditorTrees(): Closure
{
    return function () {
        // La cámara queda de cerca sobre el suelo de [25, 0] a [75, 20] (un pixel, menos de 40 cm; con el campus entero a la
        // vista es cerca de un metro): ahí quedan medio edificio (de [0, 0] a [40, 20]) y suelo libre.
        $this->trees = function () {
            $page = ($this->editor)();
            $page->script(mapEditorOnce($this->listen));
            $page->script(mapEditorOnce(<<<'JS'
                (() => {
                    window.__trees = [];
                    window.addEventListener('map-trees-changed', (e) => window.__trees.push(e.detail));
                    window.__placed = 0;
                    window.addEventListener('map-tree-placed', () => window.__placed++);
                    window.__viewer = window.UbicaTec;
                    window.UbicaTec.preview({ shape: 'line', points: [[25, 0], [75, 20]] });
                    return true;
                })()
                JS));
            $page->assertScript('(() => { const t = document.querySelector("three-d-stage")._controls.target; return Math.hypot(t.x - 50, t.z - 10) < 0.5; })()', true)
                ->assertScript(mapEditorCameraStill(), true)
                ->assertScript('(() => { const a = window.UbicaTec.screenOf(50, 10), b = window.UbicaTec.screenOf(70, 10); return 20 / Math.hypot(b.x - a.x, b.y - a.y) < 0.4; })()', true);
            $page->script(mapEditorOnce('window.__click("[data-testid=tab-trees]")'));
            $page->assertScript('window.UbicaTec.state.edit.tab', 'trees')
                ->assertScript('window.UbicaTec?.trees?.()?.drag', true);

            return $page;
        };
    };
}

/**
 * El mundo de los casos del editor del mapa: se registra en cada archivo con `beforeEach(mapEditorWorld());`.
 */
function mapEditorWorld(): Closure
{
    return function () {
        config(['nexus.campus_map_3d' => true]);
        $this->campus = Campus::factory()->create(['code' => 'C1']);
        User::factory()->admin()->create(['username' => 'admin.mapa']);
        $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
        // El formulario muestra el nombre del edificio del catálogo: el elemento se liga a uno con ese nombre.
        $this->building = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Y', 'name' => 'Edificio Y']))->create();
        $this->editor = fn () => visit(route('login', absolute: false))->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')
            ->assertPathIs('/')->navigate(route('facilities.map', absolute: false))->wait(3);
        // Anota lo que avisa el visor y deja `window.__tap(x, z)` (un clic en el punto del suelo [x, z], en metros; con
        // `window.__tap(x, z, 0, off)`, `off` pixeles a su derecha; con `window.__tap(x, z, 0, 0, true)`, con Alt oprimido),
        // `window.__click(selector)`, `window.__type(selector, texto)` y `window.__select(selector, valor)`. Para el motor
        // de dibujo: `window.__drag(fromX, fromZ, toX, toZ, mid)` arrastra de un punto del suelo a otro (pointerdown, 5
        // pointermove y pointerup; `mid`, si llega, corre antes de soltar) y `window.__key(key, ctrl)` oprime una tecla
        // donde esté el foco.
        $this->listen = <<<'JS'
            (() => {
                window.__picked = [];
                window.__points = [];
                window.addEventListener('map-element-picked', (e) => window.__picked.push(e.detail.id));
                window.addEventListener('map-point-picked', (e) => window.__points.push(e.detail));
                window.__tap = (x, z, drag = 0, off = 0, alt = false) => {
                    const p = window.UbicaTec.screenOf(x, z);
                    const stage = document.querySelector('three-d-stage');
                    const o = { clientX: p.x + off, clientY: p.y, pointerType: 'mouse', altKey: alt, bubbles: true };
                    stage.dispatchEvent(new PointerEvent('pointerdown', o));
                    stage.dispatchEvent(new PointerEvent('pointerup', { ...o, clientX: p.x + off + drag }));
                    return true;
                };
                window.__drag = (fromX, fromZ, toX, toZ, mid) => {
                    const a = window.UbicaTec.screenOf(fromX, fromZ), b = window.UbicaTec.screenOf(toX, toZ);
                    const stage = document.querySelector('three-d-stage');
                    const at = (t) => ({ clientX: a.x + (b.x - a.x) * t, clientY: a.y + (b.y - a.y) * t, pointerType: 'mouse', bubbles: true });
                    stage.dispatchEvent(new PointerEvent('pointerdown', at(0)));
                    for (let i = 1; i <= 5; i++) stage.dispatchEvent(new PointerEvent('pointermove', at(i / 5)));
                    mid?.();
                    stage.dispatchEvent(new PointerEvent('pointerup', at(1)));
                    return true;
                };
                window.__key = (key, ctrl = false) => {
                    (document.activeElement ?? document.body).dispatchEvent(new KeyboardEvent('keydown', { key, ctrlKey: ctrl, bubbles: true, cancelable: true }));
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
    };
}
