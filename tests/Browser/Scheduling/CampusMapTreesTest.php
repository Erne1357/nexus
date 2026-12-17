<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Support\CampusMapPayload;

/*
| Los árboles en el visor (MP-15): el Inicio dibuja los de la publicación (`tr`), cada uno en su punto, con la escala que
| sale de su posición (0.7 + 0.7 × la parte fraccionaria de sin(x × 12.9898 + z × 78.233) × 43758.5453) y, si cae en una
| jardinera, sobre ella (0.4 m). Una publicación de la versión 1 no trae `tr` y el visor los sortea como antes; una lista
| vacía no dibuja ninguno. La sonda `window.UbicaTec.trees()` contesta cuántos dibujó, cuántos sobre una jardinera y de
| dónde salieron. Su primera lectura va con `?.`: mientras el visor se arma contesta undefined, que se reintenta, en
| lugar de un error, que falla de inmediato.
*/

beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create(['username' => '19110008']);
    // El mapa publicado del campus: el terreno, un edificio, un área verde de 200 × 200 m (donde el sorteo sí siembra), una
    // jardinera de [100, 40] a [104, 44] y un árbol en cada punto pedido.
    $this->publish = function (array $trees): MapPublication {
        MapElement::factory()->for($this->campus)->terrain()->create();
        MapElement::factory()->for($this->campus)->building()->create();
        MapElement::factory()->for($this->campus)->create(['points' => mapLatLng([[-250, -250], [-50, -250], [-50, -50], [-250, -50]])]);
        MapElement::factory()->for($this->campus)->planter()->create();
        foreach ($trees as $point) {
            MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([$point])]);
        }

        return app(PublishCampusMap::class)->handle($this->campus);
    };
    $this->home = fn () => visit('/login')->fill('username', '19110008')->fill('password', 'password')->press('Entrar')->assertPathIs('/mi-puesto')->navigate('/')->wait(3);
    // Por árbol, en el orden de la publicación: [x, y, z] del tronco y [x, y, z, escala] de la copa.
    $this->drawn = <<<'JS'
        (() => {
            const scene = document.querySelector("three-d-stage")._scene;
            const [trunks, crowns] = ["arboles_troncos", "arboles_copas"].map((name) => scene.getObjectByName(name));
            const at = (mesh, i) => [12, 13, 14, 0].map((k) => mesh.instanceMatrix.array[i * 16 + k]);
            return Array.from({length: trunks.count}, (_, i) => [at(trunks, i).slice(0, 3), at(crowns, i)]);
        })()
        JS;
    $this->scale = function (float $x, float $z): float {
        $value = sin($x * 12.9898 + $z * 78.233) * 43758.5453;

        return 0.7 + 0.7 * ($value - floor($value));
    };
});

it('el Inicio dibuja los árboles publicados en su lugar', function () {
    $trees = json_decode(($this->publish)([[60, 10], [70, 10], [80, -20]])->payload, true)['tr'];

    $page = ($this->home)()
        ->assertScript('window.UbicaTec?.trees?.()', ['count' => 3, 'onPlanters' => 0, 'source' => 'data'])
        ->assertNoJavaScriptErrors();

    $drawn = $page->script($this->drawn);
    expect($drawn)->toHaveCount(3);
    foreach ($trees as $i => [$x, $z]) {
        $scale = ($this->scale)($x, $z);
        [$trunk, $crown] = $drawn[$i];
        expect($trunk[0])->toEqualWithDelta($x, 0.001, "x del tronco {$i}")
            ->and($trunk[1])->toEqualWithDelta(1.5, 0.001, "y del tronco {$i}")
            ->and($trunk[2])->toEqualWithDelta($z, 0.001, "z del tronco {$i}")
            ->and($crown[0])->toEqualWithDelta($x, 0.001, "x de la copa {$i}")
            ->and($crown[1])->toEqualWithDelta(3 + 2.4 * $scale, 0.001, "y de la copa {$i}")
            ->and($crown[2])->toEqualWithDelta($z, 0.001, "z de la copa {$i}")
            ->and($crown[3])->toEqualWithDelta($scale, 0.001, "escala de la copa {$i}");
    }
});

it('un árbol sobre una jardinera se dibuja sobre ella', function () {
    // El segundo cae en la jardinera: va 0.4 m arriba, el tronco y la copa.
    $trees = json_decode(($this->publish)([[60, 10], [102, 42]])->payload, true)['tr'];

    $page = ($this->home)()
        ->assertScript('window.UbicaTec?.trees?.()', ['count' => 2, 'onPlanters' => 1, 'source' => 'data'])
        ->assertNoJavaScriptErrors();

    $drawn = $page->script($this->drawn);
    foreach ($trees as $i => [$x, $z]) {
        $lift = $x > 100 ? 0.4 : 0;
        expect($drawn[$i][0][1])->toEqualWithDelta($lift + 1.5, 0.001, "y del tronco {$i}")
            ->and($drawn[$i][1][1])->toEqualWithDelta($lift + 3 + 2.4 * ($this->scale)($x, $z), 0.001, "y de la copa {$i}");
    }
});

it('sin árboles publicados no se sortean', function () {
    ($this->publish)([]);

    ($this->home)()
        ->assertScript('window.UbicaTec?.trees?.()', ['count' => 0, 'onPlanters' => 0, 'source' => 'data'])
        // El sorteo sí sembraría en el área verde de este mapa; con la lista vacía no se crea ni la malla.
        ->assertScript('window.UbicaTec.seededTrees().length > 0', true)
        ->assertScript('["arboles_troncos", "arboles_copas"].some((name) => document.querySelector("three-d-stage")._scene.getObjectByName(name))', false)
        ->assertNoJavaScriptErrors();
});

it('una publicación de la versión 1 usa el sorteo', function () {
    // La publicación viva, como las de antes de los árboles: versión 1, sin `tr` ni `pl`.
    $publication = ($this->publish)([[60, 10]]);
    $payload = app(CampusMapPayload::class);
    $json = $payload->encode(['v' => 1] + array_diff_key(json_decode($publication->payload, true), ['tr' => 0, 'pl' => 0]));
    $publication->update(['payload' => $json, 'hash' => $payload->hash($json)]);

    ($this->home)()
        ->assertScript('window.UbicaTec?.trees?.().source', 'seeded')
        ->assertScript('window.UbicaTec.trees().count > 0', true)
        ->assertScript('window.UbicaTec.trees().count === window.UbicaTec.seededTrees().length', true)
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("arboles_troncos").count === window.UbicaTec.trees().count', true)
        ->assertNoJavaScriptErrors();
});
