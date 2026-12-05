<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\UpdateBuilding;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| El formulario del editor del mapa (MP-06), pestaña de edificios: coordenadas tecleadas como «lat, lng», un solo guardado
| con el catálogo (MP-09), errores de las Actions sobre el campo del formulario y aviso al visor en metros.
*/

beforeEach(function () {
    Storage::fake('map_photos');
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->admin = User::factory()->admin()->create();
    $this->corners = ['31.719543, -106.419312', '31.719543, -106.418890', '31.719362, -106.418890', '31.719362, -106.419312'];   // 40 × 20 m a 200 m del origen
    $this->form = fn (?string $id = null): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => $id]);
    $this->fill = fn (Testable $form): Testable => $form->set('form.code', 'Z')->set('form.name', 'Edificio Z')->set('form.category', 'Salones')->set('form.floors', 1);
});

it('un alta de edificio abre con 4 esquinas y deja agregar y quitar', function () {
    ($this->form)()->assertCount('form.points', 4)
        ->call('addPoint')->assertCount('form.points', 5)
        ->call('removePoint', 4)->call('removePoint', 3)->call('removePoint', 2)->assertCount('form.points', 3);
});

it('MP-09: guarda un edificio nuevo con su catálogo y avisa al visor', function () {
    ($this->fill)(($this->form)())
        ->set('form.description', 'Aulas nuevas')->set('form.points', $this->corners)
        ->assertDispatched('map-editor-preview', fn (string $name, array $detail): bool => $detail['shape'] === 'polygon' && count($detail['points']) === 4)
        ->call('saveElement')->assertHasNoErrors()
        ->assertDispatched('map-element-saved')->assertDispatched('map-editor-reload');

    $element = MapElement::query()->where('kind', MapElementKind::Building)->sole();
    expect($element->building->code)->toBe('Z')->and($element->attributes)->toMatchArray(['category' => 'Salones', 'floors' => 1, 'description' => 'Aulas nuevas']);
});

it('marca el renglón de una coordenada que no se puede leer y no guarda', function () {
    ($this->fill)(($this->form)())
        ->set('form.points', [$this->corners[0], '-106.418890, 31.719543', $this->corners[2], $this->corners[3]])
        ->call('saveElement')->assertHasErrors('form.points.1');

    expect(Building::count())->toBe(0);
});

it('MP-11: una esquina fuera del campus es un error en las coordenadas', function () {
    ($this->fill)(($this->form)())
        ->set('form.points', ['31.719543, -106.411000', '31.719543, -106.410500', '31.719362, -106.410500', '31.719362, -106.411000'])
        ->call('saveElement')->assertHasErrors('form.points');
});

it('edita, cambia la foto, la quita, oculta y vuelve a mostrar', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();

    ($this->form)($element->id)->assertSet('form.code', $element->building->code)
        ->set('photo', UploadedFile::fake()->image('frente.jpg', 2000, 1500))->call('saveElement')->assertHasNoErrors();
    expect($element->fresh()->attributes['photo'])->toStartWith("/mapa/foto/{$element->id}/");

    ($this->form)($element->id)->call('removePhoto')->call('hideElement');
    expect($element->fresh())->is_active->toBeFalse()->and($element->fresh()->attributes)->not->toHaveKey('photo');

    ($this->form)($element->id)->call('showElement');
    expect($element->fresh()->is_active)->toBeTrue();
});

it('no pisa el cambio de otra persona', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $form = ($this->form)($element->id);
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($element, ['attributes' => ['description' => 'De otra sesión']]);

    $form->set('form.description', 'La mía')->call('saveElement')->assertHasErrors('form.points');
    expect($element->fresh()->attributes['description'])->toBe('De otra sesión');
});

it('editar solo la descripción deja los puntos importados exactamente como estaban', function () {
    $points = [[31.71954312345678, -106.41931212345678], [31.71954312345678, -106.41889012345678], [31.71936212345678, -106.41889012345678], [31.71936212345678, -106.41931212345678]];
    $element = MapElement::factory()->for($this->campus)->building()->create(['points' => $points]);

    ($this->form)($element->id)->set('form.description', 'Nueva')->call('saveElement')->assertHasNoErrors();

    expect($element->fresh()->points)->toBe($points)->and($element->fresh()->attributes['description'])->toBe('Nueva');
});

it('el error de un atributo en la Action llega al campo del formulario', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();

    ($this->form)($element->id)->set('form.floors', 3)->call('saveElement')->assertHasErrors('form.floors');
});

it('MP-06: sin el permiso el formulario es 403 al montar y al guardar', function () {
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    $element = MapElement::factory()->for($this->campus)->building()->create();

    Livewire::actingAs($user)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => $element->id])->assertForbidden();
    Livewire::actingAs($user)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => null])->assertForbidden();
});

it('MP-06: quien pierde el permiso con el formulario abierto no guarda', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $form = ($this->form)($element->id);
    $other = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    $this->actingAs($other);
    $form->set('form.description', 'X')->call('saveElement')->assertForbidden();
    expect($element->fresh()->attributes)->not->toHaveKey('description');
});

it('un elemento de otro campus es 404', function () {
    $other = Campus::factory()->create(['code' => 'C2']);
    $foreign = MapElement::factory()->for($other)->building()->create();

    ($this->form)($foreign->id)->assertNotFound();
});

it('una foto que no es imagen es un error en photo y no se guarda nada', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();

    ($this->form)($element->id)->set('form.description', 'No debe quedar')->set('photo', UploadedFile::fake()->createWithContent('nota.txt', 'hola'))
        ->call('saveElement')->assertHasErrors('photo')->assertNotDispatched('map-element-saved');

    expect(Storage::disk('map_photos')->allFiles())->toBe([])->and($element->fresh()->attributes)->not->toHaveKey('description');
});

it('MP-09: un alta con una foto que no pasa no crea el edificio ni su elemento, y marca la foto', function (Closure $photo) {
    ($this->fill)(($this->form)())->set('form.points', $this->corners)->set('photo', $photo())
        ->call('saveElement')->assertHasErrors('photo')->assertNotDispatched('map-element-saved');

    expect(Building::count())->toBe(0)->and(MapElement::query()->where('kind', MapElementKind::Building)->count())->toBe(0);
})->with([
    'un archivo de texto' => [fn () => UploadedFile::fake()->createWithContent('nota.txt', 'hola')],
    'una foto de más de 10 MB' => [fn () => UploadedFile::fake()->image('grande.jpg', 100, 100)->size(15000)],
]);

it('los errores de forma llegan en una sola vuelta: campos, coordenadas y foto', function () {
    ($this->fill)(($this->form)())->set('form.name', '')
        ->set('form.points', [$this->corners[0], '-106.418890, 31.719543', $this->corners[2], ''])
        ->set('photo', UploadedFile::fake()->createWithContent('nota.txt', 'hola'))
        ->call('saveElement')->assertHasErrors(['form.name', 'form.points.1', 'form.points.3', 'photo']);

    expect(Building::count())->toBe(0);
});

it('avisa al visor en metros y la deja vacía mientras no haya 3 esquinas legibles', function () {
    ($this->form)()
        ->set('form.points', [$this->corners[0], $this->corners[1], 'x', ''])
        ->assertDispatched('map-editor-preview', fn (string $name, array $detail): bool => $detail['points'] === [])
        ->set('form.points', $this->corners)
        ->assertDispatched('map-editor-preview', fn (string $name, array $detail): bool => count($detail['points']) === 4
            && abs($detail['points'][0][0] - 200) < 0.5 && abs($detail['points'][0][1]) < 0.5);
});

it('elige los departamentos activos por clave y los guarda como lista de claves', function () {
    Department::factory()->create(['code' => 'SIS', 'is_active' => true]);
    Department::factory()->create(['code' => 'OFF', 'is_active' => false]);

    ($this->fill)(($this->form)())->set('form.points', $this->corners)->set('form.departments', ['SIS'])
        ->call('saveElement')->assertHasNoErrors();

    expect(MapElement::query()->where('kind', MapElementKind::Building)->sole()->attributes['departments'])->toBe(['SIS']);
});

it('una edición con foto que las reglas rechazan no deja ningún archivo y conserva la foto anterior', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create(['attributes' => ['category' => 'Salones', 'floors' => 1, 'photo' => '/mapa/foto/vieja/20260101000000']]);

    ($this->form)($element->id)
        ->set('form.points', ['31.719543, -106.411000', '31.719543, -106.410500', '31.719362, -106.410500', '31.719362, -106.411000'])
        ->set('photo', UploadedFile::fake()->image('frente.jpg', 800, 600))->call('saveElement')->assertHasErrors('form.points');

    expect(Storage::disk('map_photos')->allFiles())->toBe([])->and($element->fresh()->attributes['photo'])->toBe('/mapa/foto/vieja/20260101000000');
});

it('una edición con foto sobre un cambio de otra sesión se rechaza sin dejar archivo', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $form = ($this->form)($element->id);
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($element, ['attributes' => ['description' => 'De otra sesión']]);

    $form->set('photo', UploadedFile::fake()->image('frente.jpg', 800, 600))->call('saveElement')->assertHasErrors('form.points');

    expect(Storage::disk('map_photos')->allFiles())->toBe([])->and($element->fresh()->attributes)->not->toHaveKey('photo');
});

it('un alta y una edición con foto guardan exactamente un archivo y dejan su ruta en attributes.photo', function () {
    ($this->fill)(($this->form)())->set('form.points', $this->corners)->set('photo', UploadedFile::fake()->image('a.jpg', 800, 600))
        ->call('saveElement')->assertHasNoErrors()->assertDispatched('map-element-saved');

    $element = MapElement::query()->where('kind', MapElementKind::Building)->sole();
    expect(Storage::disk('map_photos')->allFiles())->toHaveCount(1)->and($element->attributes['photo'])->toStartWith("/mapa/foto/{$element->id}/");

    $this->travel(2)->seconds();
    ($this->form)($element->id)->set('photo', UploadedFile::fake()->image('b.jpg', 800, 600))->call('saveElement')->assertHasNoErrors();

    expect(Storage::disk('map_photos')->allFiles())->toHaveCount(2)->and($element->fresh()->attributes['photo'])->toStartWith("/mapa/foto/{$element->id}/");
});

it('un alta cuya foto no se guarda deja el elemento creado, avisa y sigue abierto en edición', function () {
    failingDisk('map_photos', ['put']);

    $form = ($this->fill)(($this->form)())->set('form.points', $this->corners)->set('photo', UploadedFile::fake()->image('a.jpg', 800, 600))
        ->call('saveElement')->assertHasErrors('photo')->assertDispatched('map-editor-reload')->assertDispatched('map-element-changed')
        ->assertNotDispatched('map-element-saved');

    $element = MapElement::query()->where('kind', MapElementKind::Building)->sole();
    $form->assertSet('elementId', $element->id)->assertSet('loadedAt', fn (?string $value): bool => $value !== null);
    expect($element->building->code)->toBe('Z')->and($element->attributes)->not->toHaveKey('photo');

    Storage::fake('map_photos');
    $form->set('photo', UploadedFile::fake()->image('b.jpg', 800, 600))->call('saveElement')->assertHasNoErrors()->assertDispatched('map-element-saved');

    expect($element->fresh()->attributes['photo'])->toStartWith("/mapa/foto/{$element->id}/")->and(MapElement::query()->where('kind', MapElementKind::Building)->count())->toBe(1);
});

it('ofrece los departamentos activos como «clave · nombre» y conserva los guardados que ya no están en el catálogo', function () {
    Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación', 'is_active' => true]);
    Department::factory()->create(['code' => 'OFF', 'name' => 'Cerrado', 'is_active' => false]);
    $element = MapElement::factory()->for($this->campus)->building()->create(['attributes' => ['category' => 'Salones', 'floors' => 1, 'departments' => ['SIS', 'XXX']]]);

    ($this->form)($element->id)
        ->assertViewHas('departmentOptions', fn (array $options): bool => in_array(['id' => 'SIS', 'name' => 'SIS · Sistemas y Computación'], $options, true)
            && in_array(['id' => 'XXX', 'name' => 'XXX (inactivo o fuera del catálogo)'], $options, true)
            && ! in_array('OFF', array_column($options, 'id'), true))
        ->set('form.description', 'Solo esto')->call('saveElement')->assertHasNoErrors();

    expect($element->fresh()->attributes['departments'])->toBe(['SIS', 'XXX']);
});

it('ocultar sobre un cambio de otra sesión se rechaza y el elemento sigue visible', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $form = ($this->form)($element->id);
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($element, ['attributes' => ['description' => 'De otra sesión']]);

    $form->call('hideElement')->assertHasErrors('form.points');

    expect($element->fresh()->is_active)->toBeTrue();
});

it('MP-09: no regresa la clave ni el nombre que el catálogo cambió con el formulario abierto', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $form = ($this->form)($element->id);
    app(UpdateBuilding::class)->handle($element->building, ['code' => 'NVO', 'name' => 'Nombre nuevo']);

    $form->set('form.description', 'Solo esto')->call('saveElement')->assertHasNoErrors();

    expect($element->building->fresh())->code->toBe('NVO')->name->toBe('Nombre nuevo')
        ->and($element->fresh()->attributes['description'])->toBe('Solo esto');
});

it('guardar un edificio importado sin tocar su nombre no se lo pone al elemento ni escribe el catálogo', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create(['name' => null]);
    $before = [$element->fresh()->updated_at, $element->building->fresh()->updated_at];
    $this->travel(1)->minutes();

    // Sin cambiar nada no se escribe nada: «Cambios sin publicar» no sube.
    ($this->form)($element->id)->call('saveElement')->assertHasNoErrors();
    expect([$element->fresh()->updated_at, $element->building->fresh()->updated_at])->toEqual($before);

    ($this->form)($element->id)->set('form.description', 'Nueva')->call('saveElement')->assertHasNoErrors();

    expect($element->fresh())->name->toBeNull()->and($element->fresh()->attributes['description'])->toBe('Nueva')
        ->and($element->building->fresh()->updated_at)->toEqual($before[1]);
});

it('MP-09: cambiar el nombre en el formulario renombra el edificio del catálogo y el elemento', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create(['name' => null]);

    ($this->form)($element->id)->set('form.name', 'Edificio Zeta')->call('saveElement')->assertHasNoErrors();

    expect($element->fresh()->name)->toBe('Edificio Zeta')->and($element->building->fresh()->name)->toBe('Edificio Zeta');
});

it('MP-06, MP-09: quien edita el mapa sin permiso sobre los edificios guarda una descripción, pero no crea ni renombra un edificio', function () {
    DB::table('position_permissions')->insert(['role' => Role::Personal->value, 'permission' => 'facilities.map.edit']);
    app(GrantTable::class)->refresh();
    $user = User::factory()->withRole(Role::Personal, ['org_unit_id' => communicationUnit()->id, 'campus_id' => $this->campus->id])->create();
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $name = $element->building->name;
    $form = fn (?string $id = null): Testable => Livewire::actingAs($user)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => $id]);

    expect($user->can('update', $element))->toBeTrue()->and($user->can('update', $element->building))->toBeFalse();
    $form($element->id)->assertOk()->set('form.description', 'Sí puede')->call('saveElement')->assertHasNoErrors();
    expect($element->fresh()->attributes['description'])->toBe('Sí puede');

    $form($element->id)->set('form.name', 'Otro nombre')->call('saveElement')->assertForbidden();
    ($this->fill)($form())->set('form.points', $this->corners)->call('saveElement')->assertForbidden();

    expect($element->building->fresh()->name)->toBe($name)->and(Building::count())->toBe(1);
});

it('cambiar una esquina deja las demás exactamente como estaban guardadas', function () {
    $points = [[31.71954312345678, -106.41931212345678], [31.71954312345678, -106.41889012345678], [31.71936212345678, -106.41889012345678], [31.71936212345678, -106.41931212345678]];
    $element = MapElement::factory()->for($this->campus)->building()->create(['points' => $points]);

    ($this->form)($element->id)->set('form.points.1', '31.719543, -106.418891')->call('saveElement')->assertHasNoErrors();

    expect($element->fresh()->points)->toBe([$points[0], [31.719543, -106.418891], $points[2], $points[3]]);
});

it('quitar la foto avisa a la página que el borrador cambió', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create(['attributes' => ['category' => 'Salones', 'floors' => 1, 'photo' => '/mapa/foto/vieja/20260101000000']]);

    ($this->form)($element->id)->call('removePhoto')->assertHasNoErrors()->assertDispatched('map-element-changed');

    expect($element->fresh()->attributes)->not->toHaveKey('photo');
});

it('el encabezado dice qué se edita: el elemento, o «Nuevo edificio» en un alta', function () {
    $element = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['name' => 'Edificio Y']))->create();

    ($this->form)($element->id)->assertSeeHtml('<h2 class="text-lg font-semibold">Edificio Y</h2>')->assertDontSee('Editar elemento');
    ($this->form)()->assertSeeHtml('<h2 class="text-lg font-semibold">Nuevo edificio</h2>');
});

it('un nombre tan largo como el catálogo lo permite no impide guardar', function () {
    $element = MapElement::factory()->for($this->campus)->building(Building::factory()->for($this->campus)->create(['name' => str_repeat('Edificio largo ', 12)]))->create();

    ($this->form)($element->id)->set('form.description', 'Nueva')->call('saveElement')->assertHasNoErrors();

    expect($element->fresh()->attributes['description'])->toBe('Nueva');
});
