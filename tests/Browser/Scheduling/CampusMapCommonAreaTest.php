<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

/*
| Las áreas comunes en el visor (MP-11): el Inicio dibuja una publicada a su altura, con su nombre a la vista; la búsqueda
| la encuentra y elegirla abre su ficha y lleva la cámara hacia ella. Las lecturas van con `?.`: mientras el visor se arma
| contestan undefined, que se reintenta.
*/

beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    pest()->browser()->timeout(20_000);
});

afterEach(fn () => pest()->browser()->timeout(5_000));

it('el Inicio dibuja un área común elevada con su nombre, la búsqueda la encuentra y la cámara va hacia ella', function () {
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110007']);
    MapElement::factory()->for($campus)->terrain()->create();
    MapElement::factory()->for($campus)->building()->create();
    // Titanic: 30 × 10 m, de [100, 40] a [130, 50], elevada 2 m; su centro queda en [115, 45].
    MapElement::factory()->for($campus)->create(['kind' => MapElementKind::CommonArea, 'key' => 'Titanic', 'name' => 'Titanic', 'points' => mapLatLng([[100, 40], [130, 40], [130, 50], [100, 50]]), 'attributes' => ['height' => 2]]);
    app(PublishCampusMap::class)->handle($campus);

    $page = visit('/login')->fill('username', '19110007')->fill('password', 'password')->press('Entrar')->assertPathIs('/')->wait(3)
        ->assertScript('(() => { const o = document.querySelector("three-d-stage")?._scene?.getObjectByName("area_comun_titanic"); if (!o) return undefined; o.geometry.computeBoundingBox(); o.updateMatrixWorld(); return Math.round(o.geometry.boundingBox.clone().applyMatrix4(o.matrixWorld).max.y); })()', 2)
        ->assertScript('[...document.querySelectorAll(".ut-rl")].some((el) => el.textContent === "Titanic")', true)
        ->fill('#q', 'titan')
        ->assertSee('Áreas comunes')
        ->click('[data-k^="c:"]')
        ->assertSee('Área común')
        ->wait(2)
        ->assertScript('window.UbicaTec.state.stack.at(-1).startsWith("c:")', true)
        // La cámara vuela a 130 m del centro y corre el objetivo un 18 % de esa distancia para dejar lugar al panel.
        ->assertScript('(() => { const [x, z] = window.UbicaTec.target(); return Math.hypot(x - 115, z - 45) < 30; })()', true)
        ->assertNoJavaScriptErrors();
});
