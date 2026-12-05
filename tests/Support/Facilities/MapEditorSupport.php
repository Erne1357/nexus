<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;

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
    };
}
