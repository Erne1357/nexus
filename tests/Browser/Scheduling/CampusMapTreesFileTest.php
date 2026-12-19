<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;

/*
| Los árboles del mapa viejo (§6.6 del diseño de la ronda 2): `public/ubicatec/geo/arboles.json` guarda, una sola vez,
| los que hoy sortea el visor, para que la carga inicial los vuelva elementos del mapa. La sonda
| `window.UbicaTec.seededTrees()` contesta ese sorteo en metros con 2 decimales. Su primera lectura va con `?.`: mientras
| el visor se arma contesta undefined, que se reintenta, en lugar de un error, que falla de inmediato.
*/

it('arboles.json trae exactamente los árboles que hoy sortea el visor', function () {
    config(['nexus.campus_map_3d' => true]);
    // Sin elementos del mapa en la base, el Inicio se arma desde los archivos.
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110007']);
    $trees = json_decode(file_get_contents(public_path('ubicatec/geo/arboles.json')), true)['trees'];

    $page = visit('/login')->fill('username', '19110007')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/') // MN-12: el mapa ya no es la llegada de quien no es admin
        ->wait(3)
        ->assertScript('window.UbicaTec?.seededTrees?.().length', count($trees))
        ->assertScript('document.querySelector("three-d-stage")._scene.getObjectByName("arboles_troncos").count', count($trees))
        ->assertNoJavaScriptErrors();

    $seeded = $page->script('window.UbicaTec.seededTrees()');
    foreach ($trees as $i => [$x, $z]) {
        expect($seeded[$i][0])->toEqualWithDelta($x, 0.01, "x del árbol {$i}")
            ->and($seeded[$i][1])->toEqualWithDelta($z, 0.01, "z del árbol {$i}");
    }
});
