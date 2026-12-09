<?php

use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\SaveMapSpace;
use App\Modules\Facilities\Actions\UpdateBuilding;
use App\Modules\Facilities\Actions\UpdateRoom;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| El editor del mapa (MP-06): la pantalla y el borrador que lee su visor. Los entra quien tiene facilities.map.edit en
| el campus del mapa; el borrador lleva el id de cada elemento y no se guarda en el navegador.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->admin = User::factory()->admin()->create();
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    // La lista muestra el nombre del edificio del catálogo: el elemento se liga a uno con ese nombre.
    $this->catalog = fn (string $name): Building => Building::factory()->for($this->campus)->create(['name' => $name]);
    $this->building = MapElement::factory()->for($this->campus)->building(($this->catalog)('Edificio Y'))->create();
});

it('MP-06: solo quien edita el mapa entra a la pantalla y al borrador', function (Role $role) {
    $user = User::factory()->withRole($role, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, $role)->get(route('facilities.map'))->assertForbidden();
    actingAsRole($user, $role)->get(route('facilities.map.draft'))->assertForbidden();
})->with([Role::Subdireccion, Role::Docente]);

it('MP-06: el permiso de otro campus no abre la pantalla ni el borrador de este', function () {
    $other = Campus::factory()->create(['code' => 'C2']);
    DB::table('position_permissions')->insert(['role' => Role::Subdireccion->value, 'permission' => 'facilities.map.edit']);
    app(GrantTable::class)->refresh();
    $user = User::factory()->withRole(Role::Subdireccion, ['campus_id' => $other->id])->create();

    expect($user->can('create', [MapElement::class, $other]))->toBeTrue();
    actingAsRole($user, Role::Subdireccion)->get(route('facilities.map'))->assertForbidden();
    actingAsRole($user, Role::Subdireccion)->get(route('facilities.map.draft'))->assertForbidden();
});

it('el borrador trae los elementos activos con su id y no se guarda en el navegador', function () {
    $hidden = MapElement::factory()->for($this->campus)->hidden()->create();
    $response = $this->actingAs($this->admin)->get(route('facilities.map.draft'))->assertOk()->assertHeader('Content-Type', 'application/json');

    expect($response->json('b.0.id'))->toBe($this->building->id)
        ->and($response->json('tid'))->toBe($this->terrain->id)
        ->and(collect($response->json('gr'))->pluck('id'))->not->toContain($hidden->id)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sin mapa en la base el borrador es 404', function () {
    MapElement::query()->forceDelete();

    $this->actingAs($this->admin)->get(route('facilities.map.draft'))->assertNotFound();
});

it('lista los elementos de la pestaña, marca los ocultos y busca por nombre', function () {
    MapElement::factory()->for($this->campus)->building(($this->catalog)('Bodega vieja'))->hidden()->create();

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->assertSee('Edificio Y')->assertSee('Bodega vieja')->assertSee('Oculto')
        ->set('search', 'bodega')->assertDontSee('Edificio Y')
        ->set('search', '')->set('withHidden', false)->assertDontSee('Bodega vieja')
        ->set('tab', 'areas')->assertSee('Terreno del campus')->assertDontSee('Edificio Y');
});

it('al tocar en el visor un elemento de la pestaña abre su formulario, y lee la coordenada de un punto', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->set('tab', 'areas')
        ->call('pickElement', $this->terrain->id)->assertSet('tab', 'areas')->assertSet('editingId', $this->terrain->id)
        ->call('readPoint', 0.0, -110.54)->assertSet('pointRead', '31.720543, -106.421424');
});

it('con un formulario abierto, tocar otro elemento en el visor solo lee el punto; sin formulario lo abre', function (string $open) {
    $other = MapElement::factory()->for($this->campus)->building(($this->catalog)('Edificio Z'))->create();
    $page = Livewire::actingAs($this->admin)->test('facilities::pages.map-editor');
    $open === 'edición' ? $page->call('edit', $this->building->id) : $page->call('startCreating');

    $page->call('pickElement', $other->id)
        ->assertSet('editingId', $open === 'edición' ? $this->building->id : null)
        ->assertSet('creating', $open === 'alta')
        ->assertSet('tab', 'buildings')
        ->assertSeeHtml('wire:key="form-buildings-'.($open === 'edición' ? $this->building->id : 'new').'"')
        ->call('readPoint', 0.0, -110.54)->assertSet('pointRead', '31.720543, -106.421424')
        ->call('closeForm')
        ->call('pickElement', $other->id)->assertSet('editingId', $other->id)->assertSet('tab', 'buildings');
})->with(['edición', 'alta']);

it('un id desconocido, mal formado o de otro campus no abre nada ni da error', function () {
    $foreign = MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->building()->create();

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->call('edit', $foreign->id)->assertSet('editingId', null)
        ->call('pickElement', $foreign->id)->assertSet('editingId', null)->assertSet('tab', 'buildings')
        ->call('edit', 'no-es-uuid')->assertSet('editingId', null)->assertHasNoErrors()
        ->call('edit', $this->building->id)->assertSet('editingId', $this->building->id)
        ->call('closeForm')->assertSet('editingId', null);
});

it('sin mapa en la base dice qué comando correr', function () {
    MapElement::query()->forceDelete();

    $this->actingAs($this->admin)->get(route('facilities.map'))->assertOk()
        ->assertSee('facilities:import-campus-map')->assertDontSee('data-testid="map-editor-stage"', false);
});

it('con el 3D encendido pinta el marco del visor con el borrador, y apagado un aviso', function () {
    config(['nexus.campus_map_3d' => true]);
    $this->actingAs($this->admin)->get(route('facilities.map'))->assertOk()
        ->assertSee('data-testid="map-editor-stage"', false)->assertSee(route('facilities.map.draft'), false);

    config(['nexus.campus_map_3d' => false]);
    $this->actingAs($this->admin)->get(route('facilities.map'))->assertOk()
        ->assertDontSee('data-testid="map-editor-stage"', false)->assertSee('map-editor-static', false);
});

it('la entrada del menú solo le sale a quien edita el mapa', function () {
    $this->actingAs($this->admin)->get(route('core.summary'))->assertSee(route('facilities.map'));
    $teacher = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    actingAsRole($teacher, Role::Docente)->get(route('core.summary'))->assertDontSee(route('facilities.map'));
});

it('el campus del mapa es el de los elementos y, sin ellos, el de los edificios con map_key', function () {
    $query = app(MapElementQuery::class);
    expect($query->mapCampus()?->id)->toBe($this->campus->id)->and($query->mapCampusId())->toBe($this->campus->id);

    MapElement::query()->forceDelete();
    expect($query->mapCampus())->toBeNull()->and($query->mapCampusId())->toBeNull();

    $other = Campus::factory()->create(['code' => 'C2']);
    Building::factory()->for($other)->create(['map_key' => 'edificio-z']);
    expect($query->mapCampus())->toBeNull()->and($query->mapCampusId())->toBe($other->id);
});

it('con elementos en un campus y edificios con map_key en otro, el campus del mapa es el de los elementos', function () {
    Building::factory()->for(Campus::factory()->create(['code' => 'C2']))->create(['map_key' => 'edificio-z']);

    expect(app(MapElementQuery::class)->mapCampusId())->toBe($this->campus->id);
});

it('con elementos en dos campus, el campus del mapa es el del elemento más antiguo, en el orden en que la base los guarde', function () {
    MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->parking()->create();
    // PostgreSQL escribe la versión nueva de un renglón cambiado después de las otras: sin orden, la primera fila ya es la de C2.
    MapElement::query()->where('campus_id', $this->campus->id)->update(['position' => 1]);

    $query = app(MapElementQuery::class);
    expect($query->mapCampus()?->id)->toBe($this->campus->id)->and($query->mapCampusId())->toBe($this->campus->id);
});

it('abrir un edificio o un alta pone el formulario en la columna izquierda, y guardar lo cierra', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->call('edit', $this->building->id)->assertSeeLivewire('facilities::components.map-element-form')
        ->dispatch('map-element-saved')->assertSet('editingId', null)->assertDontSeeLivewire('facilities::components.map-element-form')
        ->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form');
});

it('la pestaña de edificios ofrece «Nuevo edificio», que abre el formulario de alta; la de Estacionamientos no, hasta que se elige un estacionamiento', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->assertSeeHtml('data-testid="map-editor-new"')->assertSeeHtml('wire:click="startCreating"')->assertSee('Nuevo edificio')
        ->set('tab', 'parkings')->assertDontSeeHtml('data-testid="map-editor-new"')
        ->set('tab', 'buildings')->call('startCreating')->assertSet('creating', true)
        ->assertSeeLivewire('facilities::components.map-element-form')->assertDontSeeHtml('data-testid="map-editor-new"');
});

it('tocar en el visor un elemento de otra pestaña no hace nada: ni abre su formulario ni cambia de pestaña o de página', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    // La cancha de adentro de un edificio es de Espacios: por su lugar, no de Áreas.
    $inside = MapElement::factory()->space($this->building)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha techada']);

    $page = Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->set('tab', 'areas')->call('gotoPage', 20)->assertSet('paginators.page', 20);

    foreach ([$this->building, $walkway, $inside] as $element) {
        $page->call('pickElement', $element->id)->assertSet('tab', 'areas')->assertSet('editingId', null)->assertSet('paginators.page', 20);
    }

    $page->call('pickElement', $parking->id)->assertSet('tab', 'areas')->assertSet('editingId', $parking->id)
        ->call('closeForm')
        ->set('tab', 'walkways')->call('pickElement', $parking->id)->assertSet('tab', 'walkways')->assertSet('editingId', null)
        ->call('pickElement', $walkway->id)->assertSet('editingId', $walkway->id);
});

it('una pestaña desconocida que llega con la pantalla abierta es la de edificios', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->set('tab', 'no-existe')->assertSet('tab', 'buildings')->assertSeeHtml('aria-selected="true" data-testid="tab-buildings"');
});

it('la etiqueta de un elemento: el terreno sin su llave, el edificio con el nombre del catálogo y el tipo sin repetir', function () {
    $imported = MapElement::factory()->for($this->campus)->building(($this->catalog)('Edificio Rivera Lara'))->create(['key' => 'Edificio Rivera Lara', 'name' => null]);
    $gym = MapElement::factory()->for($this->campus)->building(($this->catalog)('Gimnasio'))->create(['name' => 'Otro nombre']);
    $unlinked = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Building, 'key' => 'Caseta']);
    $office = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9', 'kind' => MapElementKind::Office]);
    $named = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'oficina 1', 'kind' => MapElementKind::Office]);

    expect($this->terrain->label)->toBe('Terreno del campus')
        ->and($imported->label)->toBe('Edificio Rivera Lara')
        ->and($gym->label)->toBe('Edificio Gimnasio')
        ->and($unlinked->label)->toBe('Edificio Caseta')
        ->and($office->label)->toBe('Oficina Cubículo 9')
        ->and($named->label)->toBe('oficina 1');
});

it('la lista de edificios trae los nombres del catálogo sin una consulta por renglón', function () {
    MapElement::factory()->for($this->campus)->building()->count(3)->create();

    DB::enableQueryLog();
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->assertSee('Edificio Y');
    $reads = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'from "buildings"'));
    DB::disableQueryLog();

    // Una al revisar el borrador (MP-12) y una para la lista.
    expect($reads)->toHaveCount(2);
});

/*
| Las pestañas Entradas, Andadores y Áreas (tarea 1.105.7): su lista, su alta, lo que dice cada renglón y qué busca la búsqueda.
*/

it('Entradas: lista las entradas con su nombre y el de su edificio, y la búsqueda mira el edificio', function () {
    MapElement::factory()->for($this->campus)->entrance($this->building)->create(['name' => 'Entrada']);
    MapElement::factory()->for($this->campus)->walkway()->create(['key' => 'walk-12']);

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->set('tab', 'entrances')
        ->assertSee('Entrada · Edificio Y')->assertDontSee('Andador 12')->assertSee('Nueva entrada')
        ->set('search', 'edificio y')->assertSee('Entrada · Edificio Y')
        ->set('search', 'otro')->assertDontSee('Entrada · Edificio Y')
        ->set('search', '')->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form');
});

it('Entradas: el renglón dice el nombre y el edificio sin el tipo delante, y lleva «Estimada» hasta que el admin la guarda', function () {
    $entrance = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['name' => 'Acceso estimado', 'attributes' => ['estimated' => true]]);
    $page = Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->set('tab', 'entrances')
        ->assertSee('Acceso estimado · Edificio Y')->assertDontSee('Entrada Acceso')->assertSee('Estimada');

    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'entrances', 'elementId' => $entrance->id])
        ->call('saveElement')->assertHasNoErrors();

    // Guardarla la confirma y no le toca el nombre: renombrarla es del admin.
    $page->dispatch('map-element-saved')->assertSee('Acceso estimado · Edificio Y')->assertDontSee('Estimada');
    expect($entrance->fresh())->name->toBe('Acceso estimado')->and($entrance->fresh()->attributes['estimated'])->toBeFalse();
});

it('Andadores: un andador sin nombre se lista con su tipo y el número de su llave', function () {
    MapElement::factory()->for($this->campus)->walkway()->create(['key' => 'walk-12']);

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->set('tab', 'walkways')
        ->assertSee('Andador 12')->assertDontSee('walk-12')->assertSee('Nuevo andador')
        ->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form');
});

it('Áreas: una jardinera se lista como un área verde, con su tipo y el número de su llave', function () {
    MapElement::factory()->for($this->campus)->planter()->create(['key' => 'planter-3']);

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->set('tab', 'areas')->assertSee('Jardinera 3')->assertDontSee('planter-3');
});

it('Áreas: el terreno va primero, una cancha con edificio no sale, y el alta no ofrece el terreno', function () {
    MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Sur']);
    MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Green, 'key' => 'green-3']);
    MapElement::factory()->space($this->building)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Principal']);

    $rows = Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->set('tab', 'areas')
        ->assertSee('Cancha Sur')->assertSee('Área verde 3')->assertDontSee('Cancha Principal')->assertSee('Nueva área')
        ->viewData('rows');

    expect($rows->first()->kind)->toBe(MapElementKind::Terrain);
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->set('tab', 'areas')->call('edit', $this->terrain->id)->assertSeeLivewire('facilities::components.map-element-form')
        ->call('closeForm')->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form');
});

it('decisión 9: un salón se lista con la clave de su salón del catálogo, sin una consulta por renglón', function () {
    $this->actingAs($this->admin);

    foreach (['101', '102', '103'] as $code) {
        app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id,
            'floor' => 1, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]), 'room' => ['code' => $code, 'type' => 'aula', 'capacity' => 30]]);
    }

    app(UpdateRoom::class)->handle(Room::query()->where('code', '101')->sole(), ['code' => 'LAB1']);
    MapElement::factory()->for($this->campus)->entrance($this->building)->create(['name' => 'Entrada']);

    DB::enableQueryLog();
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->call('openBuildingSpaces', $this->building->id)->assertSee('Salón LAB1')->assertSee('Salón 102')
        ->set('tab', 'entrances')->assertSee('Entrada · Edificio Y');
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "rooms"')))->toHaveCount(1);
});

it('decisión 10: el nombre del edificio no lista todos sus espacios, pero sí su renglón y sus entradas', function () {
    MapElement::factory()->space($this->building)->create(['name' => 'Cubículo 1']);

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->call('openBuildingSpaces', $this->building->id)
        ->set('search', 'Edificio Y')->assertDontSee('Cubículo 1')
        ->set('search', 'cubículo')->assertSee('Cubículo 1')
        ->set('search', 'Edificio Y')->set('tab', 'buildings')->assertSee('Edificio Y');
});

/*
| La pestaña Espacios: la lista se acota por edificio y piso, el alta pide primero el edificio y el visor abre por dentro
| el edificio del filtro. `$this->other` es un segundo edificio del mapa, con dos pisos.
*/

describe('pestaña Espacios', function () {
    beforeEach(function () {
        $this->other = MapElement::factory()->for($this->campus)->building(($this->catalog)('Edificio Z'))
            ->create(['points' => mapLatLng([[100, 0], [140, 0], [140, 20], [100, 20]]), 'attributes' => ['category' => 'Salones', 'floors' => 2]]);
        $this->office = fn (MapElement $building, string $name, int $floor = 1): MapElement => MapElement::factory()->space($building, $floor)->create(['name' => $name]);
        $this->spaces = fn (array $query = []): Testable => Livewire::withQueryParams(['tab' => 'spaces', ...$query])->actingAs($this->admin)->test('facilities::pages.map-editor');
    });

    it('la barra de pestañas ya no muestra Espacios', function () {
        ($this->spaces)(['buildingFilter' => $this->other->building_id])->assertDontSeeHtml('data-testid="tab-spaces"')
            ->assertSeeHtml('data-testid="tab-buildings"')->assertSeeHtml('aria-selected="true" data-testid="tab-buildings"');
    });

    it('el formulario de un edificio con catálogo tiene las secciones Datos y Espacios', function () {
        $unlinked = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Building, 'key' => 'Caseta']);

        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => $this->building->id])
            ->assertSeeHtml('data-testid="map-building-sections"')->assertSee('Datos')->assertSee('Espacios');
        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => $unlinked->id])
            ->assertDontSeeHtml('data-testid="map-building-sections"')->assertDontSee('Espacios');
    });

    it('Espacios de un edificio lista solo sus espacios del piso elegido y ofrece Nuevo espacio', function () {
        ($this->office)($this->building, 'Cubículo Y1');
        ($this->office)($this->other, 'Cubículo Z1');
        ($this->office)($this->other, 'Cubículo Z2', 2);

        Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')->call('edit', $this->other->id)->assertSee('Datos')
            ->set('search', 'Edificio Z')->call('openBuildingSpaces', $this->other->id)->assertSet('search', '')
            ->assertSet('tab', 'spaces')->assertSet('buildingFilter', $this->other->building_id)->assertSet('floorFilter', 1)->assertSet('editingId', null)
            ->assertSee('Cubículo Z1')->assertDontSee('Cubículo Z2')->assertDontSee('Cubículo Y1')->assertSeeHtml('data-testid="map-editor-new"')
            ->set('floorFilter', 2)->assertDontSee('Cubículo Z1')->assertSee('Cubículo Z2');
    });

    it('Piso 1 | Piso 2 solo muestra los pisos que tiene el edificio', function () {
        ($this->spaces)(['buildingFilter' => $this->other->building_id])->assertSeeHtml('data-testid="map-floor-2"')->assertSet('floorFilter', 1);
        ($this->spaces)(['buildingFilter' => $this->building->building_id, 'floorFilter' => 2])->assertDontSeeHtml('data-testid="map-floor-2"')->assertSet('floorFilter', 1);
    });

    it('«← Volver» regresa al formulario del edificio', function () {
        ($this->spaces)(['buildingFilter' => $this->other->building_id])->assertSee('← Edificio Z')
            ->call('backToBuilding')->assertSet('editingId', $this->other->id)->assertSet('tab', 'buildings')
            ->assertSet('buildingFilter', null)->assertSet('floorFilter', null)->assertSet('interiorId', null);
    });

    it('tab=spaces sin un edificio válido abre Edificios', function () {
        $offMap = ($this->catalog)('Sin contorno');
        $foreign = MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->building()->create();

        ($this->spaces)()->assertSet('tab', 'buildings');
        ($this->spaces)(['buildingFilter' => 'no-existe'])->assertSet('tab', 'buildings');
        ($this->spaces)(['buildingFilter' => $offMap->id])->assertSet('tab', 'buildings');
        ($this->spaces)(['buildingFilter' => $foreign->building_id])->assertSet('tab', 'buildings')
            ->call('openBuildingSpaces', $this->other->id)->set('buildingFilter', '')->assertSet('tab', 'buildings')
            ->set('tab', 'spaces')->assertSet('tab', 'buildings');
    });

    it('lista solo los espacios del edificio y del piso de los filtros', function () {
        ($this->office)($this->building, 'Cubículo Y1');
        ($this->office)($this->other, 'Cubículo Z1');
        ($this->office)($this->other, 'Cubículo Z2', 2);

        ($this->spaces)(['buildingFilter' => $this->other->building_id])->assertDontSee('Cubículo Y1')->assertSee('Cubículo Z1')->assertDontSee('Cubículo Z2')
            ->set('floorFilter', 2)->assertDontSee('Cubículo Z1')->assertSee('Cubículo Z2');
    });

    it('MP-08: una cancha con edificio sale en Espacios y no en Áreas; una sin edificio, al revés', function () {
        MapElement::factory()->space($this->building)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Principal']);
        MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha de fútbol']);

        ($this->spaces)(['buildingFilter' => $this->building->building_id])->assertSee('Cancha Principal')->assertDontSee('Cancha de fútbol')
            ->set('tab', 'areas')->assertSee('Cancha de fútbol')->assertDontSee('Cancha Principal');
    });

    it('la búsqueda encuentra un edificio por el nombre y la clave del catálogo, y un salón por la clave de su salón', function () {
        $this->actingAs($this->admin);
        app(UpdateBuilding::class)->handle($this->building->building, ['name' => 'Centro de Cómputo', 'code' => 'CC9']);
        $classroom = app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Classroom, 'building_id' => $this->other->building_id,
            'floor' => 1, 'points' => mapLatLng([[102, 2], [108, 2], [108, 10], [102, 10]]), 'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35]]);
        // La clave cambió en Salones: el elemento conserva el nombre con que nació.
        app(UpdateRoom::class)->handle($classroom->room, ['code' => 'LAB7']);
        ($this->office)($this->other, 'Cubículo Z1');

        Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
            ->set('search', 'cómputo')->assertSee('Centro de Cómputo')->assertDontSee('Edificio Z')
            ->set('search', 'cc9')->assertSee('Centro de Cómputo')->assertDontSee('Edificio Z')
            ->call('openBuildingSpaces', $this->other->id)->set('search', 'lab7')->assertSee('Salón LAB7')->assertDontSee('Cubículo Z1');
    });

    it('«Nuevo espacio» abre el formulario con ese edificio y ese piso', function () {
        ($this->spaces)(['buildingFilter' => $this->other->building_id, 'floorFilter' => 2])
            ->assertSeeHtml('data-testid="map-editor-new"')->assertSee('Nuevo espacio')
            ->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form')
            ->assertSeeHtml('wire:key="form-spaces-new-'.$this->other->building_id.'-2"');

        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'spaces', 'parentId' => $this->other->building_id, 'floor' => 2])
            ->assertSet('form.building_id', $this->other->building_id)->assertSet('form.floor', 2);
    });

    it('un piso que el edificio no tiene en los filtros se ignora', function () {
        ($this->spaces)(['buildingFilter' => $this->other->building_id, 'floorFilter' => 7])->assertSet('floorFilter', 1)->assertSet('interiorId', $this->other->id)
            ->set('floorFilter', 3)->assertSet('floorFilter', 1);
        ($this->spaces)(['buildingFilter' => $this->other->building_id, 'floorFilter' => 2])
            ->assertSet('buildingFilter', $this->other->building_id)->assertSet('floorFilter', 2)->assertSet('interiorId', $this->other->id);
    });

    it('al tocar un edificio en el visor la lista pasa a sus espacios, y al tocar un espacio abre su formulario', function () {
        $office = ($this->office)($this->other, 'Cubículo Z1');
        ($this->office)($this->building, 'Cubículo Y1');
        $unlinked = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Building, 'key' => 'Caseta']);

        ($this->spaces)(['buildingFilter' => $this->building->building_id])->call('gotoPage', 3)
            ->call('pickElement', $this->other->id)
            ->assertSet('tab', 'spaces')->assertSet('editingId', null)->assertSet('paginators.page', 1)
            ->assertSet('buildingFilter', $this->other->building_id)->assertSet('interiorId', $this->other->id)
            ->assertSee('Cubículo Z1')->assertDontSee('Cubículo Y1')
            // Un contorno sin edificio del catálogo no tiene espacios: la lista se queda donde estaba.
            ->call('pickElement', $unlinked->id)->assertSet('buildingFilter', $this->other->building_id)->assertSet('editingId', null)->assertSet('tab', 'spaces')
            ->call('pickElement', $office->id)->assertSet('editingId', $office->id)->assertSet('tab', 'spaces')
            ->assertSee('Volver a Edificio Z')->assertDontSee('Volver a la lista')
            ->assertSeeHtml('wire:key="form-spaces-'.$office->id.'-'.$this->other->building_id.'-1"');
    });

    it('los filtros son de la pestaña Espacios: al cambiar de pestaña se quitan', function () {
        ($this->spaces)(['buildingFilter' => $this->other->building_id, 'floorFilter' => 2])->assertSeeHtml('data-testid="map-editor-filters"')
            ->set('tab', 'buildings')->assertSet('buildingFilter', null)->assertSet('floorFilter', null)->assertSet('interiorId', null)
            ->assertDontSeeHtml('data-testid="map-editor-filters"');
    });

    it('las opciones de edificio son los edificios del catálogo que están en el mapa de ese campus, por nombre', function () {
        ($this->catalog)('Sin contorno');
        MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->building()->create();
        MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Building, 'key' => 'Caseta']);

        expect(app(MapElementQuery::class)->buildingOptions($this->campus->id))->toBe([
            ['id' => $this->building->building_id, 'name' => 'Edificio Y'],
            ['id' => $this->other->building_id, 'name' => 'Edificio Z'],
        ]);
    });
});

/*
| La pestaña Estacionamientos (MP-10): la lista de filas de cajones se acota por estacionamiento de afuera, el alta pide
| primero el estacionamiento y tocarlo en el visor lo elige.
*/

describe('pestaña Estacionamientos', function () {
    beforeEach(function () {
        $this->north = MapElement::factory()->for($this->campus)->parking()->create(['name' => 'Norte']);
        $this->south = MapElement::factory()->for($this->campus)->parking()->create(['name' => 'Sur']);
        $this->northRow = MapElement::factory()->for($this->campus)->stallRow($this->north)->create(['key' => 'fila-1']);
        $this->southRow = MapElement::factory()->for($this->campus)->stallRow($this->south)->create(['key' => 'fila-2']);
        $this->parkings = fn (array $query = []): Testable => Livewire::withQueryParams(['tab' => 'parkings', ...$query])->actingAs($this->admin)->test('facilities::pages.map-editor');
    });

    it('lista las filas de todos los estacionamientos o solo las del elegido', function () {
        ($this->parkings)()->assertSee('Fila 1')->assertSee('Fila 2')
            ->set('parkingFilter', $this->south->id)->assertDontSee('Fila 1')->assertSee('Fila 2')
            ->set('parkingFilter', '')->assertSet('parkingFilter', null)->assertSee('Fila 1')->assertSee('Fila 2');
    });

    it('el filtro marca con «(oculto)» al estacionamiento oculto', function () {
        $this->south->update(['is_active' => false]);

        ($this->parkings)()->assertViewHas('parkingOptions', fn (array $options): bool => ! str_ends_with($options[0]['name'], '(oculto)') && str_ends_with($options[1]['name'], ' (oculto)'));
    });

    it('el filtro ofrece solo los estacionamientos de afuera de este campus, y uno que no lo es en la dirección se ignora', function () {
        $inside = MapElement::factory()->for($this->campus)->parking()->create(['name' => 'Techado', 'building_id' => $this->building->building_id, 'floor' => 1]);
        $other = MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->parking()->create(['name' => 'Ajeno']);

        ($this->parkings)()->assertViewHas('parkingOptions', fn (array $options): bool => array_column($options, 'id') === [$this->north->id, $this->south->id]);

        foreach ([$inside->id, $other->id, $this->northRow->id, 'no-es-uuid'] as $id) {
            ($this->parkings)(['parkingFilter' => $id])->assertSet('parkingFilter', null);
        }

        ($this->parkings)(['parkingFilter' => $this->north->id])->assertSet('parkingFilter', $this->north->id);
    });

    it('«Nueva fila» aparece solo con un estacionamiento elegido, y el alta abre el formulario', function () {
        ($this->parkings)()->assertDontSeeHtml('data-testid="map-editor-new"')->assertSee('Elige un estacionamiento para dar de alta una fila.')
            ->set('parkingFilter', $this->north->id)->assertSeeHtml('data-testid="map-editor-new"')->assertSee('Nueva fila')->assertDontSee('Elige un estacionamiento')
            ->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form');
    });

    it('tocar un estacionamiento en el visor lo elige en el filtro; tocar una fila abre su formulario', function () {
        $inside = MapElement::factory()->for($this->campus)->parking()->create(['building_id' => $this->building->building_id, 'floor' => 1]);

        ($this->parkings)()->call('pickElement', $this->south->id)->assertSet('parkingFilter', $this->south->id)->assertSet('editingId', null)->assertDontSee('Fila 1')
            ->call('pickElement', $inside->id)->assertSet('parkingFilter', $this->south->id)
            ->call('pickElement', $this->northRow->id)->assertSet('editingId', $this->northRow->id)->assertSeeLivewire('facilities::components.map-element-form');
    });

    it('cambiar de pestaña quita el filtro, y en Áreas tocar un estacionamiento abre su formulario', function () {
        ($this->parkings)(['parkingFilter' => $this->north->id])->set('tab', 'areas')->assertSet('parkingFilter', null)
            ->call('pickElement', $this->north->id)->assertSet('editingId', $this->north->id);
    });

    it('edit con un elemento de otra pestaña no abre nada', function () {
        ($this->parkings)()->call('edit', $this->north->id)->assertSet('editingId', null)->assertDontSeeLivewire('facilities::components.map-element-form')
            ->call('edit', $this->building->id)->assertSet('editingId', null)
            ->call('edit', $this->northRow->id)->assertSet('editingId', $this->northRow->id);
    });

    it('MP-06: quien no edita el mapa no entra a la pestaña', function () {
        $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

        actingAsRole($user, Role::Docente)->get(route('facilities.map', ['tab' => 'parkings']))->assertForbidden();
    });

    it('una fila se lista como «Fila», su número, su tipo y sus cajones', function () {
        $row = MapElement::factory()->for($this->campus)->stallRow($this->north)->create(['key' => 'stall_row-3', 'attributes' => ['count' => 10, 'stall' => 'accessible', 'side' => 'left', 'depth' => 5]]);

        expect($row->listLabel)->toBe('Fila 3 · Discapacitados · 10 cajones')->and($row->label)->toBe('Fila de cajones stall_row-3');
        ($this->parkings)()->assertSee('Fila 3 · Discapacitados · 10 cajones');
    });
});

it('MP-06: sin el permiso, el formulario no elimina un andador', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    Livewire::actingAs($user)->test('facilities::components.map-element-form', ['tab' => 'walkways', 'elementId' => $walkway->id])->assertForbidden();
    expect($walkway->fresh()->trashed())->toBeFalse();
});

describe('pestaña Árboles (MP-15)', function () {
    beforeEach(function () {
        $this->trees = fn () => Livewire::actingAs($this->admin)->test('facilities::pages.map-editor', ['tab' => 'trees']);
    });

    it('Árboles: addTree crea un árbol en ese punto y avisa al visor', function () {
        ($this->trees)()->call('addTree', 100.0, 50.0)
            ->assertDispatched('map-trees-changed', fn (string $event, array $params): bool => isset($params['added']['id']) && abs($params['added']['p'][0] - 100) < 0.06 && abs($params['added']['p'][1] - 50) < 0.06);

        $tree = MapElement::query()->where('kind', MapElementKind::Tree)->sole();

        expect($tree->campus_id)->toBe($this->campus->id);
    });

    it('Árboles: dentro de un edificio o fuera del terreno no crea nada y avisa por qué', function (float $x, float $z, ?string $message) {
        ($this->trees)()->call('addTree', $x, $z)
            ->assertDispatched('map-trees-changed', fn (string $event, array $params): bool => is_string($params['refused']['message']) && ($message === null || $params['refused']['message'] === $message) && ! isset($params['added']));

        expect(MapElement::query()->where('kind', MapElementKind::Tree)->count())->toBe(0);
    })->with([
        'dentro de un edificio' => [20.0, 10.0, 'Un árbol no va dentro de un edificio.'],
        'fuera del terreno' => [900.0, 900.0, null],
    ]);

    it('Árboles: moveTree y removeTree; removeTree con el id de un andador da 404 y no lo toca', function () {
        $tree = MapElement::factory()->for($this->campus)->tree()->create();
        $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
        $page = ($this->trees)();

        $page->call('moveTree', $tree->id, 120.0, 60.0)
            ->assertDispatched('map-trees-changed', fn (string $event, array $params): bool => $params['moved']['id'] === $tree->id && abs($params['moved']['p'][0] - 120) < 0.06 && abs($params['moved']['p'][1] - 60) < 0.06);
        $page->call('moveTree', $tree->id, 20.0, 10.0)
            ->assertDispatched('map-trees-changed', fn (string $event, array $params): bool => ($params['refused']['id'] ?? null) === $tree->id);
        [$x, $z] = (new MapProjection)->toMeters(...$tree->fresh()->points[0]);
        expect(abs($x - 120))->toBeLessThan(0.06)->and(abs($z - 60))->toBeLessThan(0.06);

        $page->call('removeTree', $tree->id)->assertDispatched('map-trees-changed', fn (string $event, array $params): bool => $params['removed'] === $tree->id);
        expect($tree->fresh()->trashed())->toBeTrue();

        // Cada 404 deja el componente sin snapshot válido: una página por llamada.
        ($this->trees)()->call('removeTree', $tree->id)->assertNotFound();
        ($this->trees)()->call('removeTree', $walkway->id)->assertNotFound();
        expect($walkway->fresh()->trashed())->toBeFalse();
    });

    it('Árboles: tocar un árbol lo elige y no abre el formulario', function () {
        $tree = MapElement::factory()->for($this->campus)->tree()->create();

        ($this->trees)()->call('pickElement', $tree->id)->assertSet('selectedTreeId', $tree->id)->assertSet('editingId', null)->assertSet('creating', false)
            ->call('edit', $tree->id)->assertSet('editingId', null)
            ->call('startCreating')->assertSet('creating', false)->assertDontSeeLivewire('facilities::components.map-element-form')
            ->assertSee('Quitar árbol')
            ->call('pickElement', $this->building->id)->assertSet('selectedTreeId', $tree->id)
            ->set('tab', 'areas')->assertSet('selectedTreeId', null);
    });

    it('Árboles: los árboles dentro de un edificio se cuentan y se mandan marcados', function () {
        $outside = MapElement::factory()->for($this->campus)->tree()->create();
        $inside = MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([[20, 10]])]);

        ($this->trees)()->assertSet('markedTreeIds', [$inside->id])->assertSee('2 árboles')->assertSee('1 árbol en rojo. Dentro de un edificio, un árbol no se publica')
            ->call('removeTree', $inside->id)->assertSet('markedTreeIds', [])->assertSee('1 árbol')->assertDontSee('en rojo');
        expect($outside->fresh()->trashed())->toBeFalse();
    });

    it('MP-15: un árbol que quedó fuera del terreno por más de 0.5 m también va marcado, y sigue impidiendo publicar', function () {
        MapElement::factory()->for($this->campus)->tree()->create();
        // El terreno llega a x = 300: a 0.4 m afuera cabe en la tolerancia; a 1 m, no.
        MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([[300.4, 0]])]);
        $outside = MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([[301, 0]])]);

        ($this->trees)()->assertSet('markedTreeIds', [$outside->id])->assertSet('violationIds', [$outside->id])
            ->assertSee('1 árbol en rojo. Dentro de un edificio, un árbol no se publica; fuera del terreno, impide publicar. Muévelo o quítalo.');
        expect(array_column(app(MapElementQuery::class)->violations($this->campus->id), 'message'))->toBe(['Un árbol va dentro del terreno.']);
    });

    it('Árboles: un `creating` que llega del navegador no monta el formulario', function () {
        ($this->trees)()->set('creating', true)->assertOk()->assertDontSeeLivewire('facilities::components.map-element-form')
            ->assertSeeHtml('data-testid="map-editor-trees"');
    });

    it('MP-06: sin el permiso, addTree, moveTree y removeTree dan 403', function () {
        $tree = MapElement::factory()->for($this->campus)->tree()->create();
        $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
        // Cada llamada negada deja el componente sin snapshot válido: una página por llamada.
        $denied = function (string $method, array $args) use ($user): void {
            $page = ($this->trees)();
            $this->actingAs($user);
            $page->call($method, ...$args)->assertForbidden();
            $this->actingAs($this->admin);
        };

        $denied('addTree', [100.0, 50.0]);
        $denied('moveTree', [$tree->id, 120.0, 60.0]);
        $denied('removeTree', [$tree->id]);
        expect(MapElement::query()->where('kind', MapElementKind::Tree)->count())->toBe(1)->and($tree->fresh()->trashed())->toBeFalse();
    });
});
