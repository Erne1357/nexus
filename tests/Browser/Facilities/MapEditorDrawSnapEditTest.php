<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorDrawing());
beforeEach(mapEditorSnapping());

/*
| El pegado de andadores del motor de dibujo del visor (`snapPoint` en resources/js/ubicatec/draw.js), más allá del toque:
| con Alt no se pega, lo pegado llega al formulario y se guarda, y una manija que se arrastra se pega al soltarla, con una
| marca que dice dónde y sin que cuente el andador abierto. A qué se pega un toque va en MapEditorDrawSnapTest.
*/

it('con Alt no se pega', function () {
    $page = ($this->startNear)();

    $page->script(mapEditorOnce('window.__tap(21.2, 0.8, 0, 0, true)'));
    $page->assertScript(mapEditorDrawState('points', 'snapped'), [1, null])
        ->assertScript(($this->last)(21.2, 0.8).' < 0.3', true)
        ->assertNoJavaScriptErrors();
});

it('un andador pegado se guarda con el punto del otro andador', function () {
    $page = ($this->startNear)();
    $filled = $this->rows.'.filter((text) => text !== "").length';

    $page->script(mapEditorOnce('window.__tap(21.2, 0.8)'));
    $page->assertScript($filled, 1);
    $page->script(mapEditorOnce('window.__tap(30, -12)'));
    $page->assertScript($filled, 2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-draw-finish]")'));
    $page->assertScript(mapEditorDrawState('adding', 'points'), [false, 2]);

    // El renglón 1 es el extremo del otro andador (±0.06 m: el formulario guarda seis decimales).
    expect(($this->away)($page->script($this->rows)[0], 20, 0))->toBeLessThan(0.06);

    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->assertMissing('[data-testid=map-element-form]')
        ->assertNoJavaScriptErrors();

    $saved = MapElement::query()->where('kind', MapElementKind::Walkway)->whereKeyNot($this->walk->id)->sole();
    expect($saved->points)->toHaveCount(2)
        ->and(($this->away)($saved->points[0], 20, 0))->toBeLessThan(0.06);
});

it('al arrastrar una manija de un andador guardado, él mismo no cuenta, una marca dice dónde se pega y al soltar se pega', function () {
    // A 1 m de su propio tramo y a 1.5 m de una entrada: el andador abierto no cuenta y el punto se pega a la entrada.
    MapElement::factory()->entrance($this->building)->create(['points' => mapLatLng([[16, 2.5]])]);
    $page = ($this->near)();
    $mark = 'document.querySelector("three-d-stage")._scene.getObjectByName("pegado")';

    // Tocar el andador lo abre: quedan sus dos extremos y la manija del centro de su tramo.
    $page->script(mapEditorOnce('window.__tap(10, 0)'));
    $page->assertScript(mapEditorFormOpen(), true)->assertScript(mapEditorDrawState('active', 'adding', 'points', 'handles'), [true, false, 2, 3]);
    $before = $page->script($this->rows);

    // Antes de soltar, la manija sigue al puntero y la marca está en la entrada; al soltar, la marca se va.
    $page->script(mapEditorOnce('window.__drag(20, 0, 16, 1, () => { const m = '.$mark.'; window.__mark = m ? [m.position.x, m.position.z, ...window.UbicaTec.state.preview.points[1]] : null; })'));
    $page->assertScript('(([x, z, hx, hz]) => Math.max(Math.abs(x - 16), Math.abs(z - 2.5)) < 0.001 && Math.max(Math.abs(hx - 16), Math.abs(hz - 1)) < 0.3)(window.__mark)', true)
        ->assertScript($mark.' === undefined', true)
        ->assertScript(mapEditorDrawState('points', 'handles', 'snapped'), [2, 3, 'entrance'])
        ->assertScript(($this->last)(16, 2.5).' < 0.001', true)
        ->assertScript(($this->off)(1, 16, 2.5).' < 0.001', true)
        ->assertScript($this->rows.'[1] !== '.json_encode($before[1]), true)
        ->assertNoJavaScriptErrors();

    $after = $page->script($this->rows);
    expect(($this->away)($after[1], 16, 2.5))->toBeLessThan(0.06)
        ->and($after[0])->toBe($before[0]);
});
