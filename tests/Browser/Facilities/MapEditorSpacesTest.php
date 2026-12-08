<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapCoordinate;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());

/*
| La pestaña Espacios (MP-08, MP-09). Como los de arriba, estos casos accionan la página desde su propio documento
| (`window.__click`, `window.__type`, `window.__select`), no con las acciones de Playwright.
*/

it('en Espacios, el edificio del filtro se abre por dentro y tocar un espacio abre su formulario', function () {
    MapElement::factory()->space($this->building)->create(['key' => 'Oficina 1', 'name' => 'Oficina 1']);
    $other = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Edificio Z']))
        ->create(['points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 2]]);
    // El único espacio de «Edificio Z» está en el piso 2, y es amplio: visto desde arriba, un piso alto se desplaza unos metros.
    $upstairs = MapElement::factory()->space($other, 2)->create(['key' => 'Oficina 2', 'name' => 'Oficina 2', 'points' => mapLatLng([[205, 3], [235, 3], [235, 17], [205, 17]])]);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    // Espacios ya no está en la barra: se entra por el formulario del edificio, y sin entrar no hay interior abierto.
    $page->assertMissing('[data-testid=tab-spaces]')->assertScript('window.UbicaTec.state.open', null);
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->wait(2)->assertPresent('[data-testid=map-building-sections]');
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-spaces]")'));
    $page->wait(2)
        ->assertScript('window.UbicaTec.state.edit.tab', 'spaces')
        ->assertScript('window.UbicaTec.state.open', $this->building->key)
        ->assertScript('window.UbicaTec.state.floor', 1)
        ->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 1)
        ->assertPresent('[data-testid=map-editor-new]');

    // Tocar otro edificio lo abre por dentro (en su piso 1, aunque no tenga espacios) y la lista pasa a ese edificio, sin abrir su formulario.
    $page->script(mapEditorOnce('window.__tap(220, 10)'));
    $page->wait(2)->assertScript('window.__picked', [$this->building->id, $other->id])
        ->assertScript('window.UbicaTec.state.open', $other->key)
        ->assertScript('window.UbicaTec.state.floor', 1)
        ->assertMissing('[data-testid=map-element-form]');
    $page->script(mapEditorOnce('window.__click("[data-testid=map-floor-2]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.floor', 2)
        ->assertSee('Oficina 2')->assertDontSee('Oficina 1');

    // Tocar un espacio abre su formulario; su contorno se dibuja a la altura de su piso, sobre el interior abierto.
    $page->script(mapEditorOnce('window.__tap(222, 10)'));
    $page->wait(3)->assertScript('window.__picked', [$this->building->id, $other->id, $upstairs->id])
        ->assertValue('[data-testid="map-form-name"]', 'Oficina 2')
        ->assertScript('window.UbicaTec.state.preview.points.length', 4)
        ->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$other->key, 2])
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("vista_previa").position.y > 6', true);

    // Con el formulario abierto un toque solo lee el punto: el interior y el formulario siguen como estaban.
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', $other->key)
        ->assertValue('[data-testid="map-form-name"]', 'Oficina 2')
        ->assertSee('Punto leído');

    // «← Edificio» vuelve al formulario del edificio y cierra el interior.
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-form-slot] button")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.open', $other->key);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-back]")'));
    $page->wait(2)
        ->assertScript('window.UbicaTec.state.open', null)
        ->assertScript('window.UbicaTec.state.edit.tab', 'buildings')
        ->assertPresent('[data-testid=map-building-sections]')
        ->assertNoJavaScriptErrors();
});

it('el admin da de alta una oficina en Espacios y sale en la lista y en el borrador', function () {
    $corners = array_map(fn (array $point): string => MapCoordinate::format(...$point), mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]));
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-spaces]")'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->wait(2)
        ->assertValue('[data-testid=map-form-building]', $this->building->building_id)
        ->assertValue('[data-testid=map-form-floor]', '1');

    $page->script(mapEditorOnce('window.__select("[data-testid=map-form-kind]", "office")'));
    $page->wait(1);
    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-name]", "Cubículo 7")'));
    foreach ($corners as $index => $corner) {
        $page->script(mapEditorOnce('window.__type(\'[aria-label="Coordenada '.($index + 1).'"]\', "'.$corner.'")'));
    }

    // El visor dibuja lo tecleado; al guardar, la lista y el borrador traen la oficina y el interior del edificio queda abierto.
    $page->wait(3)->assertScript('window.UbicaTec.state.preview.points.length', 4);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(4)
        ->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 1)
        ->assertSee('Oficina Cubículo 7')
        ->assertScript('window.UbicaTec.data.SPACES.map((s) => s.name)', ['Cubículo 7'])
        ->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$this->building->key, 1])
        ->assertNoJavaScriptErrors();

    expect(MapElement::query()->where('kind', MapElementKind::Office)->sole())->name->toBe('Cubículo 7')->floor->toBe(1)->building_id->toBe($this->building->building_id);
});

it('«Piso 1» y «Piso 2» llevan al visor a ese piso, también el que no tiene espacios', function () {
    $other = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Edificio Z']))
        ->create(['points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 2]]);
    MapElement::factory()->space($other, 2)->create(['key' => 'Oficina 2', 'name' => 'Oficina 2', 'points' => mapLatLng([[205, 3], [235, 3], [235, 17], [205, 17]])]);
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));

    $page->script(mapEditorOnce('window.__tap(220, 10)'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-spaces]")'));
    $page->wait(2)->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$other->key, 1]);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-floor-2]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.floor', 2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-floor-1]")'));
    $page->wait(2)->assertScript('window.UbicaTec.state.floor', 1)
        ->assertScript('window.UbicaTec.state.open', $other->key)
        ->assertNoJavaScriptErrors();
});

it('un edificio sin ningún espacio se abre por dentro en el piso elegido', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->wait(2);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-building-spaces]")'));
    $page->wait(2)->assertScript('[window.UbicaTec.state.open, window.UbicaTec.state.floor]', [$this->building->key, 1])
        ->assertNoJavaScriptErrors();
});
