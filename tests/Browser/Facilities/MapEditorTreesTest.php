<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapProjection;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());
beforeEach(mapEditorTrees());

/*
| La pestaña Árboles del editor del mapa en el visor (MP-15; resources/js/ubicatec/edit.js y el modo de árboles de
| draw.js): tocar suelo libre agrega un árbol, tocar uno (su copa) lo elige, arrastrarlo lo mueve y Supr quita el
| elegido. La página contesta cada cambio con `map-trees-changed` y el visor rehace solo la malla de árboles: no se arma
| otra vez (`window.__viewer` sigue siendo `window.UbicaTec`). La sonda `window.UbicaTec.trees()` dice en el editor,
| además, cuántos árboles marcó en rojo (`marked`) y si ya llegó el arrastre (`drag`). Sus lecturas van con `?.`: un
| undefined se reintenta; un error falla de inmediato. La vista (2D y 3D) y los toques que no agregan un árbol van en
| MapEditorTreesViewTest.
*/

beforeEach(function () {
    // A cuántos metros de [x, z] dibuja el visor su primer árbol, y dónde quedó guardado uno, en el eje en que más se aparta.
    $this->drawn = fn (float $x, float $z): string => '(([x, z]) => Math.max(Math.abs(x - '.$x.'), Math.abs(z - '.$z.')))(window.UbicaTec.data.TREES[0].p)';
    $this->saved = function (MapElement $tree, float $x, float $z): float {
        [$px, $pz] = (new MapProjection)->toMeters(...$tree->fresh()->points[0]);

        return max(abs($px - $x), abs($pz - $z));
    };
    $this->count = 'document.querySelector("[data-testid=map-trees-count]")?.textContent.trim()';
});

it('tocar suelo libre en Árboles agrega un árbol y Supr lo quita', function () {
    $page = ($this->trees)();
    $page->assertScript('window.UbicaTec?.trees?.()?.count', 0);

    // Suelo libre: el árbol se guarda ahí y el visor lo dibuja cuando la página contesta.
    $page->script(mapEditorOnce('window.__tap(60, 10)'));
    $page->assertScript('window.UbicaTec?.trees?.()?.count', 1)
        ->assertScript($this->count, '1 árbol')
        ->assertScript(($this->drawn)(60, 10).' < 0.5', true);
    $tree = MapElement::query()->where('kind', MapElementKind::Tree)->sole();
    expect(($this->saved)($tree, 60, 10))->toBeLessThan(0.5);

    // Sin rayo (la sonda `elementAt`), un árbol se elige hasta el radio de su copa, 1.5 m como mínimo: justo dentro sí y
    // justo fuera no.
    $page->assertScript(<<<'JS'
        (() => {
            const { p: [x, z], sc } = window.UbicaTec.data.TREES[0], reach = Math.max(1.5, 2.8 * sc);
            return [window.UbicaTec.elementAt({ x: x + reach - 0.1, z }, 'trees') !== null, window.UbicaTec.elementAt({ x: x + reach + 0.1, z }, 'trees')];
        })()
        JS, [true, null]);

    // Tocar su copa lo elige, aunque el toque caiga a más de 1.5 m de su punto (aquí a 1.8 m; ninguna copa mide menos de
    // 1.96 m de radio), y no agrega otro: la página ofrece quitarlo y el visor le pone un aro más ancho que su copa.
    $page->script(mapEditorOnce('(() => { const [x, z] = window.UbicaTec.data.TREES[0].p; return window.__tap(x + 1.8, z); })()'));
    $page->assertScript('window.__picked', [$tree->id])
        ->assertScript('!!document.querySelector("[data-testid=map-tree-remove]")', true)
        ->assertScript('(() => { const halo = document.querySelector("three-d-stage")._scene.getObjectByName("arbol_elegido"); return halo.visible && halo.scale.x > 2.8 * window.UbicaTec.data.TREES[0].sc; })()', true)
        ->assertScript('[window.__placed, window.__trees.length]', [1, 1]);

    // Supr dentro de un diálogo es del diálogo: no avisa nada.
    $page->assertScript(mapEditorOnce(<<<'JS'
        (() => {
            let removed = 0;
            const count = () => removed++;
            const dialog = document.body.appendChild(document.createElement('dialog'));
            window.addEventListener('map-tree-removed', count);
            dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Delete', bubbles: true, cancelable: true }));
            window.removeEventListener('map-tree-removed', count);
            dialog.remove();
            return removed;
        })()
        JS), 0);

    // Supr, con el árbol elegido y el foco fuera de un campo, lo quita.
    $page->script(mapEditorOnce('window.__key("Delete")'));
    $page->assertScript('window.UbicaTec?.trees?.()?.count', 0)
        ->assertScript($this->count, '0 árboles')
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("arbol_elegido")?.visible', false)
        ->assertScript('window.__viewer === window.UbicaTec', true)
        ->assertNoJavaScriptErrors();
    expect($tree->fresh()->trashed())->toBeTrue();
});

it('arrastrar un árbol lo mueve', function () {
    $tree = MapElement::factory()->for($this->campus)->tree()->create();
    $page = ($this->trees)();

    // De [60, 10], 10 m al este. Mientras se arrastra, la cámara no se mueve: sus controles quedan apagados.
    $page->script(mapEditorOnce('window.__drag(60, 10, 70, 10, () => { window.__held = document.querySelector("three-d-stage")._controls.enabled; })'));
    $page->assertScript('window.__trees.length', 1)
        ->assertScript('window.__trees[0].moved?.id', $tree->id)
        ->assertScript('window.__held === false && document.querySelector("three-d-stage")._controls.enabled', true)
        ->assertScript(($this->drawn)(70, 10).' < 0.5', true);
    expect(($this->saved)($tree, 70, 10))->toBeLessThan(0.5);

    // Un arrastre que no pasa del umbral del toque (6 px; aquí 4) es un toque: elige el árbol y no lo mueve.
    $page->script(mapEditorOnce(<<<'JS'
        (() => {
            const p = window.UbicaTec.screenOf(70, 10), stage = document.querySelector('three-d-stage');
            const at = (dx) => ({ clientX: p.x + dx, clientY: p.y, pointerType: 'mouse', bubbles: true });
            stage.dispatchEvent(new PointerEvent('pointerdown', at(0)));
            stage.dispatchEvent(new PointerEvent('pointermove', at(4)));
            stage.dispatchEvent(new PointerEvent('pointerup', at(4)));
            return true;
        })()
        JS));
    $page->assertScript('window.__picked', [$tree->id])
        ->assertScript('!!document.querySelector("[data-testid=map-tree-remove]")', true)
        ->assertScript('window.__trees.length', 1);

    // Soltarlo dentro del edificio lo rechaza la regla (MP-15): el árbol vuelve a donde estaba. El motor de dibujo solo
    // prestó su arrastre: sigue apagado.
    $page->script(mapEditorOnce('window.__drag(70, 10, 30, 10)'));
    $page->assertScript('window.__trees.length', 2)
        ->assertScript('window.__trees[1].refused?.id', $tree->id)
        ->assertScript(($this->drawn)(70, 10).' < 0.5', true)
        ->assertScript('window.UbicaTec.drawState().active', false)
        ->assertScript('window.__viewer === window.UbicaTec', true)
        ->assertNoJavaScriptErrors();
    expect(($this->saved)($tree, 70, 10))->toBeLessThan(0.5);
});

it('un árbol que quedó dentro de un edificio sale en rojo', function () {
    MapElement::factory()->for($this->campus)->tree()->create();
    MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([[20, 10]])]);
    $page = ($this->trees)();

    $page->assertScript('(({ count, marked }) => [count, marked])(window.UbicaTec?.trees?.() ?? {})', [2, 1])
        ->assertScript('!!document.querySelector("[data-testid=map-trees-marked]")', true);
    // La copa del de adentro lleva más rojo que verde; la del de afuera, al revés.
    $page->assertScript(<<<'JS'
        (() => {
            const colors = document.querySelector('three-d-stage')._scene.getObjectByName('arboles_copas').instanceColor.array;
            return window.UbicaTec.data.TREES.map((tree, i) => (colors[i * 3] > colors[i * 3 + 1] ? 'rojo' : 'verde') + (tree.p[0] < 40 ? ' adentro' : ' afuera')).sort();
        })()
        JS, ['rojo adentro', 'verde afuera']);
    // El techo de un edificio tapa esa copa: el árbol lleva además un disco rojo que no mira la profundidad, sobre su copa.
    $page->assertScript(<<<'JS'
        (() => {
            const marks = document.querySelector('three-d-stage')._scene.getObjectByName('arboles_marcados')?.children ?? [];
            return marks.map((mark) => [mark.material.depthTest, Math.hypot(mark.position.x - 20, mark.position.z - 10) < 0.1, mark.position.y > 3]);
        })()
        JS, [[false, true, true]])
        ->assertNoJavaScriptErrors();
});
