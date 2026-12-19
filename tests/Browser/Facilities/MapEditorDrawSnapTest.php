<?php

use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorDrawing());
beforeEach(mapEditorSnapping());

/*
| El pegado de andadores del motor de dibujo del visor (`snapPoint` en resources/js/ubicatec/draw.js): un punto de un
| andador que se pone a 2 m o menos de otro andador o de una entrada se pega, primero a un vértice, si no a un tramo y si
| no a una entrada. Aquí, a qué se pega un toque; con Alt, al guardar y al arrastrar una manija va en
| MapEditorDrawSnapEditTest. Lo exacto se lee de la sonda `window.UbicaTec.drawState()`: `snapped` (a qué se pegó el
| último punto) y `lastPoint` (dónde quedó, en metros sin redondear). El otro andador va de [0, 0] a [20, 0].
*/

it('un punto a 1.5 m del vértice de otro andador se pega a ese vértice', function () {
    $page = ($this->startNear)();

    $page->script(mapEditorOnce('window.__tap(21.2, 0.8)'));
    $page->assertScript(mapEditorDrawState('points', 'snapped'), [1, 'vertex'])
        ->assertScript(($this->last)(20, 0).' < 0.001', true);

    // El vértice va antes que el tramo: a 1 m del tramo y a 1.7 m de su otro extremo, se pega al extremo.
    $page->script(mapEditorOnce('window.__tap(1.4, 1)'));
    $page->assertScript(mapEditorDrawState('points', 'snapped'), [2, 'vertex'])
        ->assertScript(($this->last)(0, 0).' < 0.001', true)
        ->assertNoJavaScriptErrors();
});

it('a 1.5 m de la mitad de un tramo se pega al tramo', function () {
    // El tramo va antes que la entrada: esta queda a medio metro del toque, más cerca que el tramo, y no gana.
    MapElement::factory()->entrance($this->building)->create(['points' => mapLatLng([[10, 2]])]);
    $page = ($this->startNear)();

    // Al punto más cercano del tramo: en z queda exacto; en x, donde cayó el toque.
    $page->script(mapEditorOnce('window.__tap(10, 1.5)'));
    $page->assertScript(mapEditorDrawState('points', 'snapped'), [1, 'segment'])
        ->assertScript('(([x, z]) => Math.abs(x - 10) < 0.3 && Math.abs(z) < 0.001)(window.UbicaTec.drawState().lastPoint)', true)
        ->assertNoJavaScriptErrors();
});

it('a 1.5 m de una entrada se pega a la entrada', function () {
    MapElement::factory()->entrance($this->building)->create(['points' => mapLatLng([[40, 10]])]);
    $page = ($this->startNear)();

    $page->script(mapEditorOnce('window.__tap(41.2, 10.8)'));
    $page->assertScript(mapEditorDrawState('points', 'snapped'), [1, 'entrance'])
        ->assertScript(($this->last)(40, 10).' < 0.001', true)
        ->assertNoJavaScriptErrors();
});

it('a más de 2 m no se pega', function () {
    $page = ($this->startNear)();

    $page->script(mapEditorOnce('window.__tap(10, 2.5)'));
    $page->assertScript(mapEditorDrawState('points', 'snapped'), [1, null])
        ->assertScript(($this->last)(10, 2.5).' < 0.3', true)
        ->assertNoJavaScriptErrors();
});
