<?php

use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorDrawing());

/*
| Las manijas del motor de dibujo del visor (resources/js/ubicatec/draw.js) sobre un elemento ya guardado: arrastrar una
| mueve su punto, la del centro de un lado inserta otro, Supr borra la elegida y Ctrl+Z quita el último. Trazar uno nuevo
| va en MapEditorDrawTest.
*/

it('arrastrar una manija cambia solo esa coordenada del formulario', function () {
    $page = ($this->openGreen)();
    $before = $page->script($this->rows);

    // El punto 1 va 5 m al este. Mientras se arrastra, la cámara no se mueve: sus controles quedan apagados.
    $page->script(mapEditorOnce('window.__drag(100, 100, 105, 100, () => { window.__held = document.querySelector("three-d-stage")._controls.enabled; })'));
    $page->assertScript('window.__held === false && document.querySelector("three-d-stage")._controls.enabled', true)
        ->assertScript(($this->off)(0, 105, 100).' < 0.3', true)
        ->assertScript($this->rows.'[0] !== '.json_encode($before[0]), true);

    $after = $page->script($this->rows);
    $point = $page->script('window.UbicaTec.state.preview.points[0]');
    [$x, $z] = (new MapProjection)->toMeters(...MapCoordinate::parse($after[0]));

    // El renglón 1 dice dónde quedó la manija (±0.06 m: seis decimales) y los demás conservan su texto.
    expect(max(abs($x - $point[0]), abs($z - $point[1])))->toBeLessThan(0.06)
        ->and(array_slice($after, 1))->toBe(array_slice($before, 1));
    $page->assertScript(mapEditorDrawState('points', 'selected'), [4, 0])
        ->assertScript('window.__points.length', 0)
        ->assertNoJavaScriptErrors();
});

it('arrastrar la manija del centro de un lado inserta un punto', function () {
    $page = ($this->openGreen)();

    // El centro del lado de [100, 100] a [120, 100], 5 m al norte: el punto nuevo queda entre los dos y elegido.
    $page->script(mapEditorOnce('window.__drag(110, 100, 110, 95)'));
    $page->assertScript(mapEditorDrawState('points', 'handles', 'selected'), [5, 10, 1])
        ->assertScript(($this->off)(1, 110, 95).' < 0.3', true)
        ->assertScript(($this->off)(2, 120, 100).' < 0.06', true)
        ->assertScript($this->rows.'.length', 5)
        ->assertNoJavaScriptErrors();
});

it('Supr borra la manija elegida y Ctrl+Z quita el último punto', function () {
    $page = ($this->openGreen)();

    // Tocar una manija la elige; Supr la borra, y el formulario pierde ese renglón.
    $page->script(mapEditorOnce('window.__tap(120, 100)'));
    $page->assertScript(mapEditorDrawState('points', 'selected'), [4, 1]);
    $page->script(mapEditorOnce('window.__key("Delete")'));
    $page->assertScript(mapEditorDrawState('points', 'selected'), [3, null])
        ->assertScript(($this->off)(1, 120, 120).' < 0.06', true)
        ->assertScript($this->rows.'.length', 3);

    // Un polígono no baja de tres esquinas: Supr ya no borra.
    $page->script(mapEditorOnce('window.__tap(120, 120)'));
    $page->assertScript(mapEditorDrawState('points', 'selected'), [3, 1]);
    $page->script(mapEditorOnce('window.__key("Delete")'));
    $page->wait(1)->assertScript(mapEditorDrawState('points'), [3]);

    // Ctrl+Z quita el último punto.
    $page->script(mapEditorOnce('window.__key("z", true)'));
    $page->assertScript(mapEditorDrawState('points'), [2])
        ->assertScript($this->rows.'.length', 2)
        ->assertNoJavaScriptErrors();
});

it('Supr en un campo de coordenadas no borra una manija', function () {
    $page = ($this->openGreen)();
    $page->script(mapEditorOnce('window.__tap(120, 100)'));
    $page->assertScript(mapEditorDrawState('points', 'selected'), [4, 1]);

    // Con el foco en un campo, Supr y Ctrl+Z son del campo.
    $page->script(mapEditorOnce('(() => { document.querySelector(\'[aria-label="Coordenada 1"]\').focus(); return window.__key("Delete") && window.__key("z", true); })()'));
    $page->wait(1)->assertScript(mapEditorDrawState('points', 'selected'), [4, 1])
        ->assertScript($this->rows.'.length', 4);

    // Sin el foco en un campo, Supr sí borra la manija elegida.
    $page->script(mapEditorOnce('(() => { document.activeElement.blur(); return window.__key("Delete"); })()'));
    $page->assertScript(mapEditorDrawState('points'), [3])
        ->assertNoJavaScriptErrors();
});
