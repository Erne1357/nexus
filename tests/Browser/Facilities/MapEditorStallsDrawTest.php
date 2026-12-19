<?php

use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorDrawing());

/*
| La vista previa de los cajones de una fila que se traza (MP-10): con `row` en la vista previa del formulario, el motor de
| dibujo (resources/js/ubicatec/draw.js) dibuja los cajones entre los dos primeros puntos con stalls.js, y los redibuja con
| cada cambio de lado, tipo o número. La sonda `drawState()` da `rowStalls` (cajones dibujados) y `rowSide`. La losa del
| estacionamiento va de [100, 0] a [160, 30].
*/

it('al dibujar una fila se ven sus cajones al instante', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-parkings]")'));
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-parking]", "'.$parking->id.'")'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->assertScript(mapEditorFormOpen(), true)->assertScript(mapEditorDrawState('active', 'adding', 'points', 'rowStalls'), [true, true, 0, 0]);

    // Con un punto no hay fila; con dos, a 26 m, caben 10 cajones de 2.5 m y el formulario propone ese número.
    $page->script(mapEditorOnce('window.__tap(110, 15)'));
    $page->assertScript(mapEditorDrawState('points', 'rowStalls'), [1, 0]);
    $page->script(mapEditorOnce('window.__tap(136, 15)'));
    $page->wait(1)->assertValue('[data-testid=map-form-count]', '10')
        ->assertScript(mapEditorDrawState('points', 'rowStalls'), [2, 10])
        ->assertNoJavaScriptErrors();

    // Cambiar el número redibuja sin tocar el mapa; quitar el punto la borra.
    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-count]", "4")'));
    $page->assertScript('window.UbicaTec.drawState().rowStalls', 4);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-draw-undo]")'));
    $page->assertScript(mapEditorDrawState('points', 'rowStalls'), [1, 0]);
});

it('cambiar el lado redibuja los cajones del otro lado', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-parkings]")'));
    $page->script(mapEditorOnce('window.__select("[data-testid=map-filter-parking]", "'.$parking->id.'")'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->assertScript(mapEditorFormOpen(), true)->assertScript(mapEditorDrawState('active', 'adding'), [true, true]);
    $page->script(mapEditorOnce('window.__tap(110, 15)'));
    $page->assertScript(mapEditorDrawState('points'), [1]);
    $page->script(mapEditorOnce('window.__tap(136, 15)'));
    // La caja en z de lo que está dibujado: a la izquierda (al norte) abre hacia z menor; a la derecha, hacia z mayor.
    $box = '(() => { const g = document.querySelector("three-d-stage")._scene.getObjectByName("cajones_lineas").geometry; g.computeBoundingBox(); return [Math.round(g.boundingBox.min.z), Math.round(g.boundingBox.max.z)]; })()';
    // El formulario contesta con el número propuesto; la vista previa que trae sus cajones llega después.
    $page->wait(1)->assertValue('[data-testid=map-form-count]', '10')
        ->assertScript(mapEditorDrawState('rowSide', 'rowStalls'), ['left', 10])
        ->assertScript($box, [9, 15]);

    $page->script(mapEditorOnce('window.__select("[data-testid=map-form-side]", "right")'));
    $page->assertScript('window.UbicaTec.drawState().rowSide', 'right')
        ->assertScript($box, [15, 21]);

    // Al cerrar el formulario no queda ninguna malla de la vista previa.
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-areas]")'));
    $page->assertScript('window.UbicaTec.drawState().rowStalls', 0)
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("cajones_lineas") ?? null', null)
        ->assertNoJavaScriptErrors();
});
