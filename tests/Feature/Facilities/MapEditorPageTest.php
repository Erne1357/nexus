<?php

use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use Livewire\Livewire;

/*
| El editor del mapa (MP-06): la pantalla y el borrador que lee su visor. Los entra quien tiene facilities.map.edit en
| el campus del mapa; el borrador lleva el id de cada elemento y no se guarda en el navegador.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->admin = User::factory()->admin()->create();
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create(['name' => 'Edificio Y']);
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
    MapElement::factory()->for($this->campus)->building()->hidden()->create(['name' => 'Bodega vieja']);

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->assertSee('Edificio Y')->assertSee('Bodega vieja')->assertSee('Oculto')
        ->set('search', 'bodega')->assertDontSee('Edificio Y')
        ->set('search', '')->set('withHidden', false)->assertDontSee('Bodega vieja')
        ->set('tab', 'areas')->assertSee('Terreno del campus')->assertDontSee('Edificio Y');
});

it('al tocar un elemento en el visor abre su formulario en su pestaña, y lee la coordenada de un punto', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->set('tab', 'areas')
        ->call('pickElement', $this->building->id)->assertSet('tab', 'buildings')->assertSet('editingId', $this->building->id)
        ->call('readPoint', 0.0, -110.54)->assertSet('pointRead', '31.720543, -106.421424');
});

it('con un formulario abierto, tocar otro elemento en el visor solo lee el punto; sin formulario lo abre', function (string $open) {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $page = Livewire::actingAs($this->admin)->test('facilities::pages.map-editor');
    $open === 'edición' ? $page->call('edit', $this->building->id) : $page->call('startCreating');

    $page->call('pickElement', $walkway->id)
        ->assertSet('editingId', $open === 'edición' ? $this->building->id : null)
        ->assertSet('creating', $open === 'alta')
        ->assertSet('tab', 'buildings')
        ->assertSeeHtml('wire:key="form-buildings-'.($open === 'edición' ? $this->building->id : 'new').'"')
        ->call('readPoint', 0.0, -110.54)->assertSet('pointRead', '31.720543, -106.421424')
        ->call('closeForm')
        ->call('pickElement', $walkway->id)->assertSet('editingId', $walkway->id)->assertSet('tab', 'walkways');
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

it('abrir un edificio o un alta pone el formulario en la columna izquierda, y guardar lo cierra', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->call('edit', $this->building->id)->assertSeeLivewire('facilities::components.map-element-form')
        ->dispatch('map-element-saved')->assertSet('editingId', null)->assertDontSeeLivewire('facilities::components.map-element-form')
        ->call('startCreating')->assertSeeLivewire('facilities::components.map-element-form');
});

it('la pestaña de edificios ofrece «Nuevo edificio», que abre el formulario de alta; las que todavía no se editan, no', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->assertSeeHtml('data-testid="map-editor-new"')->assertSeeHtml('wire:click="startCreating"')->assertSee('Nuevo edificio')
        ->set('tab', 'walkways')->assertDontSeeHtml('data-testid="map-editor-new"')
        ->set('tab', 'buildings')->call('startCreating')->assertSet('creating', true)
        ->assertSeeLivewire('facilities::components.map-element-form')->assertDontSeeHtml('data-testid="map-editor-new"');
});
