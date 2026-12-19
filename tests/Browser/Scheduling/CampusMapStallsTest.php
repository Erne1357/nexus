<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Models\MapElement;

/*
| Los cajones de estacionamiento en el Inicio (MP-10): el visor los dibuja desde su propio trozo (stalls.js), que solo se
| descarga cuando la publicación trae filas de cajones. Sin filas, como el mapa de hoy, el Inicio no pide ni crea nada
| más. La sonda `window.UbicaTec.stalls()` contesta ceros hasta que el trozo dibujó.
*/

beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create(['username' => '19110005']);
    $this->home = fn () => visit('/login')->fill('username', '19110005')->fill('password', 'password')->press('Entrar')->assertPathIs('/mi-puesto')->navigate('/')->wait(3);
    $this->requested = 'performance.getEntriesByType("resource").some((r) => /\/stalls-[^\/]*\.js/.test(r.name))';
});

it('el Inicio dibuja las filas de cajones de la publicación', function () {
    MapElement::factory()->for($this->campus)->terrain()->create();
    MapElement::factory()->for($this->campus)->building()->create();
    $parking = MapElement::factory()->for($this->campus)->parking()->create(['name' => 'Estacionamiento principal']);
    MapElement::factory()->for($this->campus)->stallRow($parking)->create();
    app(PublishCampusMap::class)->handle($this->campus);

    // Una fila normal de 10 cajones a un lado: 11 divisiones y la línea de frente, en una sola malla; sin cajones azules no hay segunda.
    ($this->home)()
        ->assertScript('window.UbicaTec?.stalls().meshes', 1)
        ->assertScript('window.UbicaTec.stalls()', ['rows' => 1, 'lines' => 12, 'fills' => 0, 'meshes' => 1])
        ->assertScript($this->requested, true)
        ->assertNoJavaScriptErrors();
});

it('sin filas de cajones el Inicio no descarga su trozo ni dibuja nada', function () {
    // Sin publicación el Inicio muestra el mapa de los archivos, el de hoy, que no trae filas.
    ($this->home)()
        ->assertScript('window.UbicaTec?.data.BUILDINGS.length', 25)
        ->assertScript('window.UbicaTec.data.STALLS.length', 0)
        // Con el visor ya armado: una descarga en curso solo sale en la lista de recursos al terminar, y aquí no hay condición que esperar.
        ->wait(1)
        ->assertScript('window.UbicaTec.stalls()', ['rows' => 0, 'lines' => 0, 'fills' => 0, 'meshes' => 0])
        ->assertScript('["cajones_lineas", "cajones_accesibles"].some((name) => document.querySelector("three-d-stage")._scene.getObjectByName(name))', false)
        ->assertScript($this->requested, false)
        ->assertNoJavaScriptErrors();
});
