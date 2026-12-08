<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorDrawing());

/*
| El motor de dibujo del visor (resources/js/ubicatec/draw.js): en la vista de arriba, cada toque agrega un punto y el
| formulario recibe la lista entera (`map-points-drawn` → `drawn()`). Aquí, trazar un elemento nuevo. Mover, insertar y
| borrar puntos de uno guardado va en MapEditorDrawEditTest; cuándo dibuja y qué toma del formulario, en
| MapEditorDrawModeTest. La sonda es `window.UbicaTec.drawState()` (`mapEditorDrawState()`).
*/

it('dibujar un área verde tocando cuatro puntos llena sus coordenadas', function () {
    $page = ($this->startDrawing)('areas');
    $filled = $this->rows.'.filter((text) => text !== "").length';
    $page->script(mapEditorOnce('window.__select("[data-testid=map-form-kind]", "green")'));
    $page->assertMissing('[data-testid=map-form-name]');

    foreach ([[100, 100], [140, 100], [140, 130], [100, 130]] as $index => [$x, $z]) {
        $page->script(mapEditorOnce("window.__tap({$x}, {$z})"));
        $page->assertScript($filled, $index + 1);
    }

    // Mientras dibuja, un toque no lee el punto ni elige nada; el dibujo sigue abierto hasta «Terminar».
    $page->assertScript('window.__points.length + window.__picked.length', 0)
        ->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, true, 4]);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-draw-finish]")'));
    $page->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, false, 4])
        // Cerrado, quedan sus manijas (cuatro esquinas y el centro de cada lado) y el largo de cada lado a la vista.
        ->assertScript(mapEditorDrawState('handles'), [8])
        ->assertScript('document.querySelectorAll("#ubicatec-root .ut-mea").length', 4)
        ->assertScript($filled, 4)
        ->assertSee('Área:');

    // El dibujo nunca guarda solo: guarda el botón del formulario, por su Action.
    expect(MapElement::query()->where('kind', MapElementKind::Green)->count())->toBe(0);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->assertMissing('[data-testid=map-element-form]')
        // Guardar vuelve a armar el visor (`map-editor-reload`): mientras no está, `window.UbicaTec` no existe y el script
        // lanzaría; el script solo contesta true cuando el visor volvió y el motor quedó apagado, y assertScript reintenta.
        ->assertScript('window.UbicaTec?.drawState?.().active === false', true)
        ->assertNoJavaScriptErrors();

    expect(MapElement::query()->where('kind', MapElementKind::Green)->sole()->points)->toHaveCount(4);
});

it('tocar el primer punto cierra el polígono y el toque siguiente no agrega', function () {
    $page = ($this->startDrawing)('areas');

    foreach ([[100, 100], [140, 100], [140, 130]] as $index => [$x, $z]) {
        $page->script(mapEditorOnce("window.__tap({$x}, {$z})"));
        $page->assertScript(mapEditorDrawState('adding', 'points'), [true, $index + 1]);
    }

    $page->script(mapEditorOnce('window.__tap(100, 100)'));
    $page->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, false, 3])
        ->assertScript($this->rows.'.length', 3);

    $page->script(mapEditorOnce('window.__tap(180, 160)'));
    $page->wait(1)->assertScript(mapEditorDrawState('adding', 'points'), [false, 3])
        ->assertScript($this->rows.'.length', 3)
        ->assertScript('window.__points.length', 0)
        ->assertNoJavaScriptErrors();
});

it('un toque sobre la marca del primer punto, aunque no en su centro, cierra el polígono', function () {
    $page = ($this->startDrawing)('areas');

    foreach ([[100, 100], [140, 100], [140, 130]] as $index => [$x, $z]) {
        $page->script(mapEditorOnce("window.__tap({$x}, {$z})"));
        $page->assertScript(mapEditorDrawState('adding', 'points'), [true, $index + 1]);
    }

    // Con el campus entero a la vista, como abre el editor, 6 pixeles son más de 1.5 m y caen dentro de la marca del
    // primer punto (9 px de radio): tocar ahí es tocar el primer punto, y no agrega una esquina pegada a él.
    $page->assertScript('(() => { const a = window.UbicaTec.screenOf(100, 100), b = window.UbicaTec.screenOf(200, 100); return 6 * 100 / Math.hypot(b.x - a.x, b.y - a.y) > 1.5; })()', true);
    $page->script(mapEditorOnce('window.__tap(100, 100, 0, 6)'));
    $page->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, false, 3])
        ->assertScript($this->rows.'.length', 3)
        ->assertNoJavaScriptErrors();
});

it('un doble toque termina un andador', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    // De cerca: a esta distancia un pixel son menos de 25 cm, y medio metro se distingue.
    $page->script(mapEditorOnce('(() => { window.UbicaTec.preview({shape: "line", points: [[100, 100], [160, 140]]}); return true; })()'));
    $page->assertScript('(() => { const t = document.querySelector("three-d-stage")._controls.target; return Math.hypot(t.x - 130, t.z - 120) < 0.5; })()', true)
        ->assertScript(mapEditorCameraStill(), true);
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-walkways]")'));
    $page->assertScript('window.UbicaTec.state.edit.tab', 'walkways');
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->assertScript(mapEditorFormOpen(), true)->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, true, 0]);

    $page->script(mapEditorOnce('window.__tap(100, 100)'));
    $page->script(mapEditorOnce('window.__tap(130, 100)'));
    $page->assertScript(mapEditorDrawState('adding', 'points'), [true, 2]);

    // Un toque lento a menos de 1 m del último punto ni lo duplica ni termina.
    $page->wait(1)->script(mapEditorOnce('window.__tap(130.5, 100)'));
    $page->assertScript(mapEditorDrawState('adding', 'points'), [true, 2]);

    // El tercer punto y, enseguida, otro toque a medio metro: el doble toque termina la línea con sus tres puntos.
    $page->wait(1)->script(mapEditorOnce('(window.__tap(130, 130), window.__tap(130.5, 130))'));
    $page->assertScript(mapEditorDrawState('active', 'adding', 'points'), [true, false, 3])
        ->assertScript($this->rows.'.length', 3)
        ->assertSee('Largo:')
        ->assertNoJavaScriptErrors();
});
