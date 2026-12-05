<?php

use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

beforeEach(mapEditorWorld());

/*
| Los cajones de las filas de un estacionamiento (MP-10): el visor los dibuja en dos mallas para todo el campus, desde su
| propio trozo (stalls.js), y en la pestaña Estacionamientos un toque elige la fila antes que el estacionamiento. La sonda
| `window.UbicaTec.stalls()` contesta ceros hasta que el trozo dibujó: `assertScript` espera a que deje de hacerlo. El
| proyecto no tiene corredor de pruebas de JavaScript: la geometría de `stallStrips` se prueba aquí, por lo que queda en
| la escena.
*/

it('dibuja todos los cajones en dos mallas', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    MapElement::factory()->for($this->campus)->stallRow($parking)->create(['attributes' => ['count' => 10, 'stall' => 'normal', 'side' => 'left', 'depth' => 5]]);
    $blue = MapElement::factory()->for($this->campus)->stallRow($parking)->create(['points' => mapLatLng([[105, 20], [113, 20]]), 'attributes' => ['count' => 2, 'stall' => 'accessible', 'side' => 'both', 'depth' => 5]]);
    // Abre a la derecha (al sur): de [135, 22] a [145, 22], sus cajones llegan hasta z = 27.
    MapElement::factory()->for($this->campus)->stallRow($parking)->create(['points' => mapLatLng([[135, 22], [145, 22]]), 'attributes' => ['count' => 5, 'stall' => 'normal', 'side' => 'right', 'depth' => 5]]);
    // De una malla de la escena: cuántos vértices tiene (6 por raya o relleno) y su caja, en centímetros [x0, z0, x1, z1, y].
    $mesh = fn (string $name): string => '(() => { const g = document.querySelector("three-d-stage")._scene.getObjectByName("'.$name.'").geometry; g.computeBoundingBox(); const { min, max } = g.boundingBox; return [g.attributes.position.count, ...[min.x, min.z, max.x, max.z, max.y].map((v) => Math.round(v * 100) + 0)]; })()';

    ($this->editor)()
        ->assertScript('window.UbicaTec.stalls().rows', 3)
        ->assertScript('window.UbicaTec.stalls().lines', 23)
        ->assertScript('window.UbicaTec.stalls().fills', 4)
        ->assertScript('window.UbicaTec.stalls().meshes', 2)
        // La fila de [105, 5] a [130, 5] abre sus cajones a la izquierda (al norte, hasta z = 0) y la azul a los dos lados
        // de [105, 20]–[113, 20] (de z = 15 a z = 25); la tercera abre a la derecha, hasta z = 27. Las rayas miden 12 cm de ancho y van 3 cm sobre la losa (de 6 cm).
        ->assertScript($mesh('cajones_lineas'), [138, 10494, 0, 14506, 2700, 9])
        ->assertScript($mesh('cajones_accesibles'), [24, 10500, 1500, 11300, 2500, 8])
        ->assertScript('window.UbicaTec.elementAt({x: 109, z: 20.5}, "parkings")', $blue->id)
        // La fila se elige hasta a 1.5 m de su línea de frente; más lejos, el estacionamiento que contiene el punto.
        ->assertScript('window.UbicaTec.elementAt({x: 109, z: 21.4}, "parkings")', $blue->id)
        ->assertScript('window.UbicaTec.elementAt({x: 109, z: 21.6}, "parkings")', $parking->id)
        ->assertNoJavaScriptErrors();
});

it('en Estacionamientos un toque en una fila abre su formulario y uno lejos de toda fila deja su estacionamiento en el filtro', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create(['name' => 'Estacionamiento norte']);
    $row = MapElement::factory()->for($this->campus)->stallRow($parking)->create();
    $page = ($this->editor)();
    $page->script(mapEditorOnce($this->listen));
    $page->script(mapEditorOnce('window.__click("[data-testid=tab-parkings]")'));
    $page->assertScript('window.UbicaTec.state.edit.tab', 'parkings');

    // Dentro del estacionamiento y a 20 m de la fila: el estacionamiento queda en el filtro y no se abre nada.
    $page->script(mapEditorOnce('window.__tap(150, 25)'));
    $page->assertScript('window.__picked', [$parking->id])
        ->assertValue('[data-testid=map-filter-parking]', $parking->id)
        ->assertMissing('[data-testid=map-element-form]');

    // A 1 m de la línea de frente de la fila (de [105, 5] a [130, 5]): se abre su formulario.
    $page->script(mapEditorOnce('window.__tap(120, 6)'));
    $page->assertScript('window.__picked', [$parking->id, $row->id])
        ->assertValue('[data-testid="map-form-count"]', '10')
        ->assertScript('window.UbicaTec.state.preview.shape', 'segment')
        ->assertNoJavaScriptErrors();
});
