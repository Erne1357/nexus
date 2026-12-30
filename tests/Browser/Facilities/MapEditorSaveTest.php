<?php

use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Models\Building;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());

it('al guardar, el visor se suelta entero y se arma otra vez con el borrador nuevo', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->assertScript('window.UbicaTec.data.BUILDINGS.length', 1);

    // El admin lleva la cámara a un lugar (aquí, con una vista previa) y pasa a 3D: después de guardar sigue ahí. Cada
    // vuelo se espera por su condición y no por el reloj: pasar a 3D parte de donde esté el objetivo en ese instante, y la
    // cámara que se anota tiene que ser la del final del vuelo.
    $page->script(mapEditorOnce('(() => { window.UbicaTec.preview({shape: "polygon", points: [[200, 0], [240, 0], [240, 20], [200, 20]]}); return true; })()'));
    $page->assertScript('(() => { const t = document.querySelector("three-d-stage")._controls.target; return Math.hypot(t.x - 220, t.z - 10) < 0.5; })()', true);
    $page->script(mapEditorOnce('(() => { document.querySelector("#v3").click(); return true; })()'));
    $page->assertScript(mapEditorCameraStill(), true);
    $page->script(mapEditorOnce('(() => { window.UbicaTec.preview({shape: "polygon", points: []}); const stage = document.querySelector("three-d-stage"); window.__old = { api: window.UbicaTec, stage, gl: stage._renderer.getContext(), camera: stage._camera.position.toArray() }; return true; })()'));

    app(SaveMapBuilding::class)->handle($this->campus, null, ['code' => 'Z', 'name' => 'Edificio Z',
        'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 1]]);

    // Tres guardados seguidos: queda un solo visor, con el borrador recién leído.
    foreach ([1, 2, 3] as $ignored) {
        $page->script(mapEditorOnce('window.dispatchEvent(new CustomEvent("map-editor-reload"))'));
        $page->wait(3);
    }

    $page->assertScript('window.UbicaTec.data.BUILDINGS.length', 2)
        ->assertScript('window.UbicaTec !== window.__old.api', true)
        ->assertScript('document.querySelectorAll("three-d-stage").length', 1)
        ->assertScript('document.querySelectorAll("#labels .ut-lbl").length', 2)
        ->assertScript('window.__old.stage.isConnected === false && window.__old.stage._disposed === true && window.__old.stage._renderer === null', true)
        ->assertScript('window.__old.gl.isContextLost()', true)
        ->assertScript('document.querySelector("#ubicatec-root").dataset.map.includes("/editor-del-mapa/borrador.json?t=")', true)
        ->assertScript('window.UbicaTec.state.edit.tab', 'buildings')
        ->assertScript('window.UbicaTec.state.view', '3d')
        ->assertScript('(() => { const stage = document.querySelector("three-d-stage"), c = stage._camera.position, t = stage._controls.target, o = window.__old.camera; return Math.hypot(c.x - o[0], c.y - o[1], c.z - o[2]) < 0.5 && Math.hypot(t.x - 220, t.z - 10) < 0.5; })()', true);

    // Los oyentes del visor anterior ya no contestan: la vista previa solo le llega al nuevo.
    $page->assertScript('(window.dispatchEvent(new CustomEvent("map-editor-preview", {detail: {shape: "line", points: [[0, -5], [100, -5]]}})), [window.__old.api.state.preview, window.UbicaTec.state.preview.shape])', [null, 'line']);

    // Un clic lo contesta un solo visor; guardar en el formulario que abre suelta ese visor y arma otro.
    $page->script(mapEditorOnce('window.__tap(20, 10)'));
    $page->assertScript('window.__picked', [$this->building->id])->assertScript('window.__points.length', 1);
    $page->script(mapEditorOnce('(() => { window.__before = window.UbicaTec; return true; })()'));
    $page->wait(1)->assertValue('[data-testid="map-form-name"]', 'Edificio Y')->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(4)->assertScript('window.UbicaTec !== window.__before && window.UbicaTec.data.BUILDINGS.length === 2', true)
        ->assertNoJavaScriptErrors();
});

it('el admin cambia la descripción de un edificio, la publica y el Inicio la muestra', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-element-row] button")'));
    $page->wait(2)->script(mapEditorOnce('window.__type(\'textarea[wire\\\\:model="form.description"]\', "Laboratorios renovados")'));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(3)->assertSee('Cambios sin publicar')->script(mapEditorOnce('window.__click("[data-testid=map-editor-publish]")'));
    $page->wait(1)->assertSee('Se publicará el borrador')->script(mapEditorOnce('window.__click("[data-testid=map-publish-confirm]")'));
    $page->wait(3)->assertSee('Cambios sin publicar: 0')->assertNoJavaScriptErrors();

    $page->navigate('/')->wait(3)->assertScript('window.UbicaTec.data.BUILDINGS[0].desc', 'Laboratorios renovados');
});

it('el admin da de alta un edificio con «Nuevo edificio» y la lista lo muestra', function () {
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=map-editor-new]")'));
    $page->wait(2)->assertValue('[data-testid="map-form-code"]', '');

    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-code]", "Z")'));
    $page->script(mapEditorOnce('window.__type("[data-testid=map-form-name]", "Edificio Z")'));
    foreach (['form.category' => 'Salones', 'form.floors' => '1'] as $model => $value) {
        $page->script(mapEditorOnce('(() => { const field = document.querySelector(\'select[wire\\\\:model="'.$model.'"]\'); field.value = "'.$value.'"; field.dispatchEvent(new Event("change", { bubbles: true })); return true; })()'));
    }
    // 40 × 20 m a 200 m del origen, dentro del terreno.
    foreach (['31.719543, -106.419312', '31.719543, -106.418890', '31.719362, -106.418890', '31.719362, -106.419312'] as $index => $corner) {
        $page->script(mapEditorOnce('window.__type(\'[aria-label="Coordenada '.($index + 1).'"]\', "'.$corner.'")'));
    }

    // El visor dibuja las cuatro esquinas tecleadas; al guardar, la lista y el visor traen el edificio nuevo.
    $page->wait(3)->assertScript('window.UbicaTec.state.preview.points.length', 4);
    $page->script(mapEditorOnce('window.__click("[data-testid=map-form-save]")'));
    $page->wait(4)->assertScript('document.querySelectorAll("[data-testid=map-element-row]").length', 2)
        ->assertSee('Edificio Z')
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 2)
        ->assertNoJavaScriptErrors();

    expect(Building::query()->where('code', 'Z')->sole()->name)->toBe('Edificio Z');
});
