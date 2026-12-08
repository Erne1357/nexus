<?php

use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorTrees());

/*
| La vista en la pestaña Árboles del editor del mapa (resources/js/ubicatec/edit.js): al abrirla el visor pasa a la vista
| de arriba, como al dibujar. En 3D el punto del suelo queda detrás de lo que se toca, así que un toque ahí nunca agrega
| un árbol; sí elige el árbol cuya copa se toca. Agregar, mover y quitar van en MapEditorTreesTest.
*/

it('abrir Árboles pasa a la vista de arriba, y en 3D un toque no agrega árboles', function () {
    $tree = MapElement::factory()->for($this->campus)->tree()->create();
    $page = ($this->trees)();
    $page->script(mapEditorOnce('window.__click("#v3")'));
    $page->assertScript('window.UbicaTec.state.view', '3d')->assertScript(mapEditorCameraStill(), true);

    // En 3D el punto del suelo queda detrás de lo que se toca: un toque en el suelo no agrega nada.
    $page->script(mapEditorOnce('window.__tap(65, 18)'));
    $page->assertScript('window.__placed', 0);

    // Un toque en una copa elige ese árbol, aunque el punto del suelo de ese toque quede metros atrás.
    $page->script(mapEditorOnce(<<<'JS'
        (() => {
            const stage = document.querySelector('three-d-stage'), camera = stage._camera, frame = stage.getBoundingClientRect();
            const [x, y, z] = stage._scene.getObjectByName('arboles_copas').instanceMatrix.array.slice(12, 15);
            camera.updateMatrixWorld();
            const at = camera.position.clone().set(x, y, z).project(camera);
            const o = { clientX: frame.left + (at.x * 0.5 + 0.5) * frame.width, clientY: frame.top + (-at.y * 0.5 + 0.5) * frame.height, pointerType: 'mouse', bubbles: true };
            stage.dispatchEvent(new PointerEvent('pointerdown', o));
            stage.dispatchEvent(new PointerEvent('pointerup', o));
            return true;
        })()
        JS));
    $page->assertScript('window.__picked', [$tree->id])
        ->assertScript('!!document.querySelector("[data-testid=map-tree-remove]")', true)
        ->assertScript('window.__placed', 0);

    // La vista se queda en 3D en otra pestaña; al volver a Árboles el visor pasa a la de arriba, como al dibujar.
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-buildings]")'));
    $page->assertScript('[window.UbicaTec.state.edit.tab, window.UbicaTec.state.view]', ['buildings', '3d']);
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-trees]")'));
    $page->assertScript('[window.UbicaTec.state.edit.tab, window.UbicaTec.state.view]', ['trees', '2d'])
        ->assertNoJavaScriptErrors();
});
