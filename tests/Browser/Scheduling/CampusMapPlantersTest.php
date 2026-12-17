<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Models\MapElement;

require_once __DIR__.'/../../Support/Facilities/MapEditorSupport.php';

/*
| Las jardineras en el visor (MP-14): el Inicio las dibuja en dos mallas para todo el campus, `jardineras` (la tapa de
| pasto) y `jardineras_borde` (el borde), que sin jardineras no se crean, y las rutas las rodean: sus celdas de la
| cuadrícula quedan bloqueadas. La sonda `window.UbicaTec.planters()` contesta cuántas dibujó y cuántas celdas bloquean.
| En el editor, que comparte el visor, la pestaña Áreas las elige por el punto del suelo. Las lecturas de la sonda van con
| `?.`: mientras el visor se arma contestan undefined, que se reintenta, en lugar de un error, que falla de inmediato.
*/

beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    $this->meshes = '["jardineras", "jardineras_borde"].map((name) => !!document.querySelector("three-d-stage")._scene.getObjectByName(name)?.isMesh)';
    // El Inicio de un docente con el mapa publicado de su campus: el terreno, un edificio y, si se pide, una jardinera de 6 × 3 m.
    $this->home = function (bool $planter) {
        $campus = Campus::factory()->create(['code' => 'C2']);
        User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110006']);
        MapElement::factory()->for($campus)->terrain()->create();
        MapElement::factory()->for($campus)->building()->create();
        if ($planter) {
            MapElement::factory()->for($campus)->planter()->create(['points' => mapLatLng([[100, 40], [106, 40], [106, 43], [100, 43]])]);
        }
        app(PublishCampusMap::class)->handle($campus);

        return visit('/login')->fill('username', '19110006')->fill('password', 'password')->press('Entrar')->assertPathIs('/mi-puesto')->navigate('/')->wait(3);
    };
});

it('el Inicio dibuja una jardinera publicada y sus celdas no se caminan', function () {
    ($this->home)(true)
        ->assertScript('window.UbicaTec?.planters?.().count', 1)
        ->assertScript('window.UbicaTec.planters().blockedCells > 0', true)
        ->assertScript($this->meshes, [true, true])
        ->assertNoJavaScriptErrors();
});

it('sin jardineras el Inicio no crea su malla', function () {
    ($this->home)(false)
        ->assertScript('window.UbicaTec?.planters?.()', ['count' => 0, 'blockedCells' => 0])
        ->assertScript($this->meshes, [false, false])
        ->assertNoJavaScriptErrors();
});

it('en Áreas, tocar una jardinera la elige', function () {
    mapEditorWorld()->call($this);
    // La jardinera, de [100, 40] a [104, 44], dentro de un área verde: entre las que contienen el punto gana la más chica.
    $green = MapElement::factory()->for($this->campus)->create(['points' => mapLatLng([[90, 30], [120, 30], [120, 60], [90, 60]])]);
    $planter = MapElement::factory()->for($this->campus)->planter()->create();

    $page = ($this->editor)()
        ->assertScript('window.UbicaTec?.elementAt?.({x: 102, z: 42}, "areas")', $planter->id)
        ->assertScript('window.UbicaTec.elementAt({x: 115, z: 50}, "areas")', $green->id);
    // Abrirla dibuja su contorno, como el de cualquier otro elemento del borrador.
    $page->script(mapEditorOnce('(() => { window.UbicaTec.enableEdit({tab: "areas", selected: "'.$planter->id.'"}); return true; })()'));
    $page->assertScript('window.UbicaTec.state.preview?.points.length', 4)
        ->assertNoJavaScriptErrors();
});
