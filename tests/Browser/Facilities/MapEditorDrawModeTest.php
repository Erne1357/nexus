<?php

use App\Modules\Facilities\Support\MapCoordinate;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorDrawing());

/*
| Cuándo dibuja el motor de dibujo del visor (resources/js/ubicatec/draw.js) y qué toma del formulario: solo en la vista de
| arriba, solo con el formulario abierto, y de las vistas previas que el formulario manda, no los puntos de la que es el eco
| de lo que el propio motor dibujó. Trazar va en MapEditorDrawTest y las manijas, en MapEditorDrawEditTest.
*/

it('en 3D no se dibuja y el visor lo dice', function () {
    $page = ($this->startDrawing)('walkways');
    $page->script(mapEditorOnce('window.__tap(100, 100)'));
    $page->script(mapEditorOnce('window.__tap(140, 100)'));
    $page->assertScript(mapEditorDrawState('points'), [2])
        ->assertScript('document.querySelectorAll("#ubicatec-root .ut-mea").length', 1)
        ->assertMissing('[data-testid=map-draw-3d]');

    // En 3D las etiquetas y las manijas se esconden, el aviso sale y un toque no agrega nada.
    $page->script(mapEditorOnce('window.__click("#v3")'));
    $page->assertScript(mapEditorDrawState('active', 'view', 'handles'), [true, '3d', 0])
        ->assertSeeIn('[data-testid=map-draw-3d]', 'Cambia a la vista de arriba para dibujar')
        ->assertScript('getComputedStyle(document.querySelector("#ubicatec-root .ut-mea")).display', 'none')
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("manijas").visible', false)
        ->assertScript(mapEditorCameraStill(), true);
    $page->script(mapEditorOnce('window.__tap(140, 140)'));
    $page->wait(1)->assertScript(mapEditorDrawState('adding', 'points'), [true, 2])
        ->assertScript('window.__points.length', 0);

    // De vuelta arriba se sigue dibujando.
    $page->script(mapEditorOnce('window.__click("#v2")'));
    $page->assertMissing('[data-testid=map-draw-3d]')->assertScript(mapEditorCameraStill(), true);
    $page->script(mapEditorOnce('window.__tap(140, 140)'));
    $page->assertScript(mapEditorDrawState('adding', 'points'), [true, 3])
        ->assertNoJavaScriptErrors();
});

it('volver a la lista a medio dibujo quita las manijas', function () {
    $page = ($this->startDrawing)('walkways');
    $page->script(mapEditorOnce('window.__tap(100, 100)'));
    $page->script(mapEditorOnce('window.__tap(140, 100)'));
    $page->assertScript(mapEditorDrawState('points'), [2])
        ->assertScript('window.UbicaTec.state.preview.points.length', 2);

    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-form-slot] button")'));
    $page->assertMissing('[data-testid=map-element-form]')
        ->assertScript(mapEditorDrawState('active', 'adding', 'points', 'handles'), [false, false, 0, 0])
        ->assertScript('window.UbicaTec.state.preview', null)
        ->assertScript('document.querySelectorAll("#ubicatec-root .ut-mea").length', 0)
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("manijas") === undefined', true);

    // Sin formulario, un toque vuelve a ser el de siempre: lee el punto y no dibuja nada.
    $page->script(mapEditorOnce('window.__tap(140, 140)'));
    $page->assertScript('window.__points.length', 1)
        ->assertScript(mapEditorDrawState('active', 'points'), [false, 0])
        ->assertScript('window.UbicaTec.state.preview', null)
        ->assertNoJavaScriptErrors();
});

it('una vista previa con echo no regresa la manija que se arrastra', function () {
    $page = ($this->openGreen)();
    // Una vista previa del formulario a medio arrastre, antes de soltar: `echo` es el eco de un dibujo anterior.
    $preview = fn (string $points, string $echo = ''): string => '() => window.dispatchEvent(new CustomEvent("map-editor-preview", {detail: {shape: "polygon", points: '.$points.', draw: true, snap: false, adding: false, stay: true'.$echo.'}}))';

    // El eco trae los puntos viejos: el motor no los toma, y al soltar el punto es el del arrastre.
    $page->script(mapEditorOnce('window.__drag(100, 100, 105, 100, '.$preview('[[100, 100], [120, 100], [120, 120], [100, 120]]', ', echo: 0').')'));
    $page->assertScript(($this->off)(0, 105, 100).' < 0.3', true)
        // El formulario contestó el arrastre: lo que siga ya no es de antes.
        ->assertScript('window.UbicaTec.drawState().seq', 1)
        ->assertScript($this->rows.'[0] !== '.json_encode(MapCoordinate::format(...mapLatLng([[100, 100]])[0])), true);

    // Lo tecleado a medio arrastre (sin `echo`) se aplica al soltar, salvo el punto que se arrastra.
    $page->wait(1)->script(mapEditorOnce('window.__drag(120, 100, 125, 100, '.$preview('[[105, 100], [120, 100], [130, 130], [100, 120]]').')'));
    $page->assertScript(($this->off)(1, 125, 100).' < 0.3', true)
        ->assertScript(($this->off)(2, 130, 130).' < 0.06', true)
        ->assertScript(mapEditorDrawState('points', 'seq'), [4, 2])
        ->assertNoJavaScriptErrors();
});
