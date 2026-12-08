<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorTrees());

/*
| La vista en la pestaña Árboles del editor del mapa (resources/js/ubicatec/edit.js) y los toques que no agregan un
| árbol. Al abrirla el visor pasa a la vista de arriba, como al dibujar. En 3D el punto del suelo queda detrás de lo que
| se toca, así que un toque ahí nunca agrega un árbol: elige el árbol cuya copa se toca o, si no toca ninguna, deja el
| aviso del dibujo. En la vista de arriba tampoco agrega nada un toque sobre un edificio, ni un segundo toque en el mismo
| punto antes de que la página conteste el primero. Agregar, mover y quitar van en MapEditorTreesTest. La sonda del
| aviso y la del mensaje del visor leen con `?.`: un undefined se reintenta; un error falla de inmediato.
*/

beforeEach(function () {
    $this->notice = 'document.querySelector("[data-testid=map-draw-3d]")?.textContent ?? null';
});

it('dos toques seguidos en el mismo punto agregan un solo árbol', function () {
    $page = ($this->trees)();

    // Un doble clic: el segundo toque cae antes de que la página conteste el primero.
    $page->script(mapEditorOnce('window.__tap(60, 10) && window.__tap(60, 10)'));
    $page->assertScript('window.__trees?.length', 1)
        ->assertScript('[window.__placed, window.UbicaTec?.trees?.()?.count]', [1, 1]);

    // Ya contestado, el lugar no queda cerrado: fuera de la copa de ese árbol (a lo sumo 3.92 m), otro toque agrega otro.
    $page->script(mapEditorOnce('window.__tap(68, 10)'));
    $page->assertScript('window.UbicaTec?.trees?.()?.count', 2)
        ->assertScript('window.__placed', 2)
        ->assertNoJavaScriptErrors();
    expect(MapElement::query()->where('kind', MapElementKind::Tree)->count())->toBe(2);
});

it('un toque sobre un edificio no agrega un árbol, y el visor dice por qué', function () {
    $page = ($this->trees)();

    // El edificio va de [0, 0] a [40, 20]. El toque no llega a la página: ahí no hay árbol que guardar ni que rechazar.
    $page->script(mapEditorOnce('window.__tap(30, 10)'));
    $page->assertScript('document.querySelector("#ubicatec-root #toast")?.textContent ?? null', 'Un árbol no va dentro de un edificio.')
        ->assertScript('[window.__placed, window.__trees?.length]', [0, 0])
        ->assertNoJavaScriptErrors();
    expect(MapElement::query()->where('kind', MapElementKind::Tree)->count())->toBe(0);
});

it('abrir Árboles pasa a la vista de arriba, y en 3D un toque no agrega árboles y el visor lo dice', function () {
    $tree = MapElement::factory()->for($this->campus)->tree()->create();
    $page = ($this->trees)();
    $page->script(mapEditorOnce('window.__click("#v3")'));
    $page->assertScript('window.UbicaTec.state.view', '3d')->assertScript(mapEditorCameraStill(), true);

    // En 3D el punto del suelo queda detrás de lo que se toca: un toque en el suelo no agrega nada, y el visor lo dice con
    // el aviso del dibujo.
    $page->assertScript($this->notice, null);
    $page->script(mapEditorOnce('window.__tap(65, 18)'));
    $page->assertScript($this->notice, 'Cambia a la vista de arriba para dibujar')
        ->assertScript('window.__placed', 0);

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

    // La vista se queda en 3D en otra pestaña, ya sin el aviso; al volver a Árboles el visor pasa a la de arriba, como al dibujar.
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-buildings]")'));
    $page->assertScript('[window.UbicaTec.state.edit.tab, window.UbicaTec.state.view]', ['buildings', '3d'])
        ->assertScript($this->notice, null);
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-trees]")'));
    $page->assertScript('[window.UbicaTec.state.edit.tab, window.UbicaTec.state.view]', ['trees', '2d']);

    // Sin salir de la pestaña, el aviso dura lo que la vista 3D: volver a la de arriba lo quita.
    $page->script(mapEditorOnce('window.__click("#v3")'));
    $page->assertScript('window.UbicaTec.state.view', '3d')->assertScript(mapEditorCameraStill(), true);
    $page->script(mapEditorOnce('window.__tap(65, 18)'));
    $page->assertScript($this->notice, 'Cambia a la vista de arriba para dibujar');
    $page->script(mapEditorOnce('window.__click("#v2")'));
    $page->assertScript('[window.UbicaTec.state.view, '.$this->notice.']', ['2d', null])
        ->assertScript('window.__placed', 0)
        ->assertNoJavaScriptErrors();
});
