<?php

use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Queries\MapElementQuery;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Publicar el borrador y volver a una versión desde el editor del mapa (MP-05, MP-12). Las faltas se calculan al abrir
| la pantalla, al guardar o cambiar un elemento y al negarse una publicación; no en cada render.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->admin = User::factory()->admin()->create();
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create();
    $this->page = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::pages.map-editor');
    // Una oficina con la esquina del edificio fuera: el borrador queda con una falta.
    $this->breakDraft = function (): void {
        MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9', 'kind' => MapElementKind::Office]);
        app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);
    };
});

it('MP-05: muestra los cambios sin publicar y publica', function () {
    ($this->page)()->assertSee('Cambios sin publicar: 2')->call('publishMap')->assertHasNoErrors()->assertSee('Cambios sin publicar: 0');

    expect(MapPublication::query()->where('is_live', true)->count())->toBe(1);
});

it('MP-12: si el borrador rompe una regla no publica, lista las faltas y marca el elemento', function () {
    ($this->breakDraft)();

    ($this->page)()->call('publishMap')->assertSet('showPublish', true)
        ->assertSee('Fuera de regla: 1')
        ->assertSee('Oficina Cubículo 9: La esquina 1 queda fuera del contorno del edificio.')
        ->call('openBuildingSpaces', $this->building->id)->assertSee('Fuera de regla');
    expect(MapPublication::count())->toBe(0);
});

it('lista las versiones y vuelve a una anterior', function () {
    $first = app(PublishCampusMap::class)->handle($this->campus);
    MapElement::factory()->for($this->campus)->create();
    app(PublishCampusMap::class)->handle($this->campus);

    ($this->page)()->set('showVersions', true)->assertSee('En uso')
        ->call('askActivation', $first->id)->call('activatePublication')
        ->assertSet('showActivation', false)->assertSet('activatingId', null)->assertSet('showVersions', false);
    expect($first->fresh()->is_live)->toBeTrue();
});

it('volver a una versión pregunta primero: hasta confirmar no cambia nada, y sin pregunta no activa nada', function () {
    $first = app(PublishCampusMap::class)->handle($this->campus);
    MapElement::factory()->for($this->campus)->create();
    $second = app(PublishCampusMap::class)->handle($this->campus);
    $date = $first->created_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H:i');

    ($this->page)()->call('activatePublication')->assertHasNoErrors();
    expect($second->fresh()->is_live)->toBeTrue();

    ($this->page)()->set('showVersions', true)->assertSeeHtml('wire:click="askActivation(')->assertDontSeeHtml('wire:click="activatePublication(')
        ->call('askActivation', $first->id)->assertSet('showActivation', true)->assertSet('activatingId', $first->id)
        ->assertSee("¿Volver a la versión del {$date}? Todos verán ese mapa.");
    expect($first->fresh()->is_live)->toBeFalse()->and($second->fresh()->is_live)->toBeTrue();
});

it('«Publicar» sigue habilitado sin cambios y publicar de nuevo no crea otra publicación', function () {
    app(PublishCampusMap::class)->handle($this->campus);

    ($this->page)()->assertSee('Cambios sin publicar: 0')->assertDontSeeHtml('data-testid="map-editor-publish" disabled')
        ->call('publishMap')->assertHasNoErrors();

    expect(MapPublication::count())->toBe(1);
});

it('quien tiene el permiso solo en otro campus no abre el editor para publicar ni volver a una versión', function () {
    $other = Campus::factory()->create(['code' => 'C2']);
    DB::table('position_permissions')->insert(['role' => Role::Subdireccion->value, 'permission' => 'facilities.map.edit']);
    app(GrantTable::class)->refresh();
    $foreign = User::factory()->withRole(Role::Subdireccion, ['campus_id' => $other->id])->create();

    Livewire::actingAs($foreign)->test('facilities::pages.map-editor')->assertForbidden();
});

it('quien pierde el permiso con la pantalla abierta recibe 403 al publicar, al pedir una versión y al volver a ella', function (string $method) {
    $publication = app(PublishCampusMap::class)->handle($this->campus);
    DB::table('position_permissions')->insert(['role' => Role::Subdireccion->value, 'permission' => 'facilities.map.edit']);
    app(GrantTable::class)->refresh();
    $user = User::factory()->withRole(Role::Subdireccion, ['campus_id' => $this->campus->id])->create();
    $page = Livewire::actingAs($user)->test('facilities::pages.map-editor');
    DB::table('position_permissions')->where('permission', 'facilities.map.edit')->delete();
    app(GrantTable::class)->refresh();

    $page->call($method, ...($method === 'askActivation' ? [$publication->id] : []))->assertForbidden();
    expect(MapPublication::query()->where('is_live', true)->count())->toBe(1);
})->with(['publishMap', 'askActivation', 'activatePublication']);

it('MP-12: sin terreno lo dice una vez, no publica y no cuenta una falta por elemento', function () {
    MapElement::query()->where('kind', MapElementKind::Terrain)->forceDelete();

    ($this->page)()->assertSee('Falta el terreno del campus.')->assertDontSee('Fuera de regla')
        ->call('publishMap')->assertSet('showPublish', true)->assertSet('publishErrors', ['Falta el terreno del campus.']);

    expect(MapPublication::count())->toBe(0);
});

it('«Fuera de regla» cuenta elementos, no mensajes: una oficina con las cuatro esquinas fuera es 1', function () {
    ($this->breakDraft)();
    // Además de las esquinas, el piso: dos faltas del mismo elemento.
    MapElement::query()->where('name', 'Cubículo 9')->update(['floor' => 2]);
    $violations = app(MapElementQuery::class)->violations($this->campus->id);

    expect(count($violations))->toBeGreaterThan(1);
    ($this->page)()->assertSee('Fuera de regla: 1')->assertDontSee('Fuera de regla: '.count($violations));
});

it('las faltas no se recalculan en cada render, sí al guardar o cambiar un elemento', function () {
    $page = ($this->page)()->assertDontSee('Fuera de regla');
    $original = $this->building->points;
    ($this->breakDraft)();

    $page->set('search', 'x')->set('search', '')->assertDontSee('Fuera de regla')
        ->dispatch('map-element-saved')->assertSee('Fuera de regla: 1');

    app(UpdateMapElement::class)->handle($this->building, ['points' => $original]);
    $page->set('search', 'y')->assertSee('Fuera de regla: 1')
        ->dispatch('map-element-changed')->assertDontSee('Fuera de regla');
});

it('volver a una versión que ya no está guardada avisa al admin y no cambia nada; la de otro campus no es suya', function () {
    $live = app(PublishCampusMap::class)->handle($this->campus);
    $gone = MapPublication::factory()->for($this->campus)->create();
    $goneId = $gone->id;
    $gone->delete();
    $foreign = MapPublication::factory()->for(Campus::factory()->create(['code' => 'C2']))->live()->create();
    $stale = MapPublication::factory()->for($this->campus)->create();

    ($this->page)()->call('askActivation', $goneId)->assertHasNoErrors()->assertSee('Esa versión ya no está guardada.')->assertSet('showActivation', false)
        ->call('askActivation', $foreign->id)->assertHasNoErrors()->assertSet('showActivation', false)->assertSet('activatingId', null);

    // La que se borra entre la pregunta y la confirmación también es un aviso.
    $page = ($this->page)()->call('askActivation', $stale->id)->assertSet('showActivation', true);
    $stale->delete();
    $page->call('activatePublication')->assertHasNoErrors()->assertSee('Esa versión ya no está guardada.')->assertSet('showActivation', false);

    expect($live->fresh()->is_live)->toBeTrue()->and($foreign->fresh()->is_live)->toBeTrue()
        ->and(MapPublication::query()->where('campus_id', $this->campus->id)->where('is_live', true)->count())->toBe(1);
});

it('«Publicar» avisa, sin impedirlo, cuando el punto de partida quedaría en el origen: ningún estacionamiento visible se llama «principal»', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create(['name' => 'Estacionamiento principal']);
    $form = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => $parking->id]);
    $warning = 'quedarán en el origen del mapa';

    // Como se importó, no hay aviso.
    ($this->page)()->set('showPublish', true)->assertDontSee($warning);

    // Renombrado desde su formulario: el aviso sale, y solo con el modal abierto.
    $form()->set('form.name', 'Estacionamiento de alumnos')->call('saveElement')->assertHasNoErrors();
    ($this->page)()->assertDontSee($warning)->set('showPublish', true)->assertSee($warning);

    // Con su nombre de vuelta pero oculto, también; y publicar sigue siendo posible.
    $form()->set('form.name', 'Estacionamiento principal')->call('saveElement')->assertHasNoErrors();
    ($this->page)()->set('showPublish', true)->assertDontSee($warning);
    $form()->call('hideElement')->assertHasNoErrors();
    ($this->page)()->set('showPublish', true)->assertSee($warning)->call('publishMap')->assertSet('showPublish', false);

    expect(MapPublication::query()->where('is_live', true)->count())->toBe(1);
});

it('publicar con un formulario abierto no lo cierra', function () {
    ($this->page)()->call('edit', $this->building->id)->call('publishMap')
        ->assertSet('editingId', $this->building->id)->assertSeeHtml('wire:key="form-buildings-'.$this->building->id.'"');

    expect(MapPublication::count())->toBe(1);
});
