<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\SaveMapSpace;
use App\Modules\Facilities\Actions\UpdateBuilding;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Actions\UpdateRoom;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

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

/*
| La pestaña Espacios del mismo formulario: un espacio interior y, si es salón o laboratorio, su salón del catálogo en un
| solo guardado (SaveMapSpace, MP-08 y MP-09). `$this->spaces` abre el formulario sobre «Edificio Y» (40 × 20 m, un piso).
*/

describe('pestaña Espacios', function () {
    beforeEach(function () {
        $this->building = MapElement::factory()->for($this->campus)->building()->create(['key' => 'Edificio Y']);
        $text = fn (array $meters): array => array_map(fn (array $point): string => MapCoordinate::format(...$point), mapLatLng($meters));
        $this->inside = $text([[2, 2], [8, 2], [8, 10], [2, 10]]);
        $this->beside = $text([[12, 2], [18, 2], [18, 10], [12, 10]]);
        $this->spaces = fn (?string $id = null, ?User $user = null): Testable => Livewire::actingAs($user ?? $this->admin)
            ->test('facilities::components.map-element-form', ['tab' => 'spaces', 'elementId' => $id, 'parentId' => $this->building->building_id, 'floor' => 1]);
        // Un salón ya guardado con su salón del catálogo, como lo deja el formulario.
        $this->classroom = function (array $room = []): MapElement {
            $this->actingAs($this->admin);

            return app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id,
                'floor' => 1, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]), 'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35, ...$room]]);
        };
    });

    it('MP-09: el formulario de un salón pide los datos del catálogo y lo da de alta en los dos lados', function () {
        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'spaces', 'elementId' => null, 'parentId' => $this->building->building_id])
            ->assertSet('form.building_id', $this->building->building_id)
            ->set('form.kind', 'classroom')->assertSet('form.room_type', 'aula')
            ->set('form.floor', 1)->set('form.room_code', '910')->set('form.capacity', 35)->set('form.points', $this->inside)
            ->call('saveElement')->assertHasNoErrors()->assertDispatched('map-element-saved');

        expect(Room::query()->sole())->code->toBe('910')->map_key->toBe('Edificio Y|910')->capacity->toBe(35)->name->toBeNull()->department_id->toBeNull()
            ->and(MapElement::query()->where('kind', MapElementKind::Classroom)->sole())->floor->toBe(1)->building_id->toBe($this->building->building_id);
    });

    it('MP-08: un espacio fuera de su edificio es un error en las coordenadas', function () {
        ($this->spaces)()->assertSet('form.floor', 1)
            ->set('form.kind', 'office')->set('form.name', 'Cubículo 1')
            ->set('form.points', $this->corners)->call('saveElement')->assertHasErrors('form.points');

        expect(MapElement::query()->where('kind', MapElementKind::Office)->count())->toBe(0);
    });

    it('el tipo cambia el formulario entre sus dos formas y propone el tipo de salón mientras el admin no elija otro', function () {
        ($this->spaces)()
            ->assertViewHas('withRoom', false)->assertSeeHtml('wire:model="form.name"')->assertDontSeeHtml('wire:model="form.room_code"')
            ->set('form.kind', 'classroom')->assertViewHas('withRoom', true)->assertSet('form.room_type', 'aula')->assertSeeHtml('wire:model="form.room_code"')
            ->set('form.kind', 'laboratory')->assertSet('form.room_type', 'laboratorio')
            ->set('form.room_type', 'taller')->set('form.kind', 'classroom')->assertSet('form.room_type', 'taller')
            ->set('form.kind', 'restroom')->assertViewHas('withRoom', false)->assertDontSeeHtml('wire:model="form.room_code"');
    });

    it('al cruzar entre las dos formas «Nombre» se vacía, y de vuelta en la forma con que se abrió trae el guardado', function () {
        ($this->spaces)()->set('form.kind', 'office')->set('form.name', 'Cubículo 1')
            ->set('form.kind', 'restroom')->assertSet('form.name', 'Cubículo 1')
            ->set('form.kind', 'classroom')->assertSet('form.name', null)
            ->set('form.name', 'Aula magna')->set('form.kind', 'laboratory')->assertSet('form.name', 'Aula magna')
            ->set('form.kind', 'office')->assertSet('form.name', null);

        $office = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9']);
        ($this->spaces)($office->id)->assertSet('form.name', 'Cubículo 9')
            ->set('form.kind', 'classroom')->assertSet('form.name', null)
            ->set('form.kind', 'office')->assertSet('form.name', 'Cubículo 9');
    });

    it('MP-09: una oficina que pasa a salón toma el salón del catálogo sin ponerle el nombre de la oficina', function () {
        $office = MapElement::factory()->for($this->campus)->space($this->building)->create(['key' => 'Cubículo 1', 'name' => 'Cubículo 1']);
        $room = Room::factory()->for($this->campus)->for(Building::factory()->for($this->campus)->create(), 'building')->create(['code' => '910', 'name' => 'Aula vieja', 'map_key' => null]);

        ($this->spaces)($office->id)->set('form.kind', 'classroom')->set('form.room_code', '910')->set('form.capacity', 30)
            ->call('saveElement')->assertHasNoErrors()->assertDispatched('map-element-saved');

        expect($office->fresh())->kind->toBe(MapElementKind::Classroom)->key->toBe('Cubículo 1')->name->toBe('910')->room_id->toBe($room->id)
            ->and($room->fresh())->name->toBe('Aula vieja')->capacity->toBe(30)->map_key->toBe('Edificio Y|Cubículo 1')->building_id->toBe($this->building->building_id);
    });

    it('el formulario de Espacios no abre un elemento que no es de su pestaña', function () {
        ($this->spaces)($this->building->id)->assertNotFound();
    });

    it('MP-09: un salón borrado que ya ocupa el lugar del espacio en el mapa es un error a la vista, en la clave del salón', function () {
        Room::factory()->for($this->campus)->for($this->building->building, 'building')->create(['code' => '900', 'map_key' => 'Edificio Y|X1'])->delete();
        $legacy = MapElement::factory()->for($this->campus)->space($this->building)->create(['kind' => MapElementKind::Classroom, 'key' => 'X1', 'name' => 'X1']);

        ($this->spaces)($legacy->id)->set('form.room_code', '920')->set('form.room_type', 'aula')->set('form.capacity', 30)
            ->call('saveElement')->assertHasErrors('form.room_code')->assertSee('ya ocupa este lugar del mapa')->assertNotDispatched('map-element-saved');

        expect(Room::count())->toBe(0)->and($legacy->fresh()->room_id)->toBeNull();
    });

    it('un error de la Action sobre un campo que la pestaña no muestra sale en las coordenadas: no se pierde', function () {
        $office = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9']);
        $this->app->instance(SaveMapSpace::class, new class
        {
            public function handle(): never
            {
                throw ValidationException::withMessages(['code' => 'Falta de la clave.', 'building_id' => 'Falta del edificio.']);
            }
        });

        // En una edición el edificio es de solo lectura: su error también va a las coordenadas.
        $editing = ($this->spaces)($office->id)->set('form.description', 'Otra')->call('saveElement')
            ->assertHasNoErrors(['form.code', 'form.building_id'])->assertSee('Falta de la clave.');
        expect($editing->errors()->get('form.points'))->toBe(['Falta de la clave.', 'Falta del edificio.']);

        // En un alta el edificio se elige: su error sale en su campo.
        ($this->spaces)()->set('form.kind', 'office')->set('form.name', 'Cubículo 1')->set('form.points', $this->beside)->call('saveElement')
            ->assertHasErrors(['form.points', 'form.building_id'])->assertHasNoErrors('form.code');
    });

    it('MP-09: cambiar solo la capacidad de un salón no regresa lo que Salones cambió con el formulario abierto', function () {
        $space = ($this->classroom)(['name' => 'Aula uno']);
        $form = ($this->spaces)($space->id)->assertSet('form.room_code', '910')->assertSet('form.capacity', 35)->assertSet('form.name', 'Aula uno')->assertSet('form.room_type', 'aula');
        app(UpdateRoom::class)->handle($space->room()->first(), ['code' => '911', 'name' => 'Aula renombrada']);

        $form->set('form.capacity', 40)->call('saveElement')->assertHasNoErrors();

        expect($space->room()->first())->capacity->toBe(40)->code->toBe('911')->name->toBe('Aula renombrada')->map_key->toBe('Edificio Y|910');
    });

    it('MP-09: quitar el dueño de un salón ligado lo deja sin dueño y no toca lo demás', function () {
        $owner = Department::factory()->create(['code' => 'SIS']);
        $space = ($this->classroom)(['department_id' => $owner->id]);

        // El select manda '' en «Sin dueño».
        ($this->spaces)($space->id)->assertSet('form.department_id', $owner->id)
            ->set('form.department_id', '')->call('saveElement')->assertHasNoErrors();

        expect($space->room()->first())->department_id->toBeNull()->code->toBe('910')->capacity->toBe(35);
    });

    it('MP-08: cambiar el piso de un espacio lo pasa a ese piso y no toca lo demás', function () {
        $tall = MapElement::factory()->for($this->campus)->building()->create(['attributes' => ['category' => 'Salones', 'floors' => 2]]);
        $office = MapElement::factory()->space($tall)->create(['name' => 'Cubículo 9']);
        $points = $office->fresh()->points;

        // El select manda el piso como texto.
        ($this->spaces)($office->id)->assertSet('form.floor', 1)->set('form.floor', '2')->call('saveElement')->assertHasNoErrors();

        expect($office->fresh())->floor->toBe(2)->name->toBe('Cubículo 9')->points->toBe($points);
    });

    it('editar solo la descripción de un salón deja sus puntos y su salón exactamente como estaban', function () {
        $space = ($this->classroom)();
        $points = $space->fresh()->points;
        $room = $space->room()->first();
        $this->travel(1)->minutes();

        ($this->spaces)($space->id)->set('form.description', 'Con proyector')->call('saveElement')->assertHasNoErrors();

        expect($space->fresh()->points)->toBe($points)->and($space->fresh()->attributes['description'])->toBe('Con proyector')
            ->and($space->room()->first()->only(['code', 'name', 'type', 'capacity', 'department_id', 'map_key', 'updated_at']))
            ->toEqual($room->only(['code', 'name', 'type', 'capacity', 'department_id', 'map_key', 'updated_at']));
    });

    it('MP-09: guardar un espacio sobre un cambio de otra sesión se rechaza y no toca su salón', function () {
        $space = ($this->classroom)();
        $form = ($this->spaces)($space->id);
        $this->travel(1)->minutes();
        app(UpdateMapElement::class)->handle($space, ['attributes' => ['description' => 'De otra sesión']]);

        $form->set('form.capacity', 50)->call('saveElement')->assertHasErrors('form.points')->assertNotDispatched('map-element-saved');

        expect($space->room()->first()->capacity)->toBe(35);
    });

    it('MP-06, MP-09: quien edita el mapa sin permiso sobre los salones guarda un baño y una descripción, pero no crea, toma ni cambia un salón', function () {
        $space = ($this->classroom)();
        Room::factory()->for($this->campus)->for(Building::factory()->for($this->campus)->create(), 'building')->create(['code' => '930', 'capacity' => 20, 'map_key' => null]);
        DB::table('position_permissions')->insert(['role' => Role::Personal->value, 'permission' => 'facilities.map.edit']);
        app(GrantTable::class)->refresh();
        $user = User::factory()->withRole(Role::Personal, ['org_unit_id' => communicationUnit()->id, 'campus_id' => $this->campus->id])->create();
        $newClassroom = fn (string $code): Testable => ($this->spaces)(null, $user)->set('form.kind', 'classroom')->set('form.room_code', $code)->set('form.capacity', 30)->set('form.points', $this->beside);

        expect($user->can('update', $space))->toBeTrue()->and($user->can('update', $space->room()->first()))->toBeFalse();

        ($this->spaces)(null, $user)->assertOk()->set('form.kind', 'restroom')->set('form.name', 'Baños')->set('form.points', $this->beside)->call('saveElement')->assertHasNoErrors();
        ($this->spaces)($space->id, $user)->set('form.description', 'Sí puede')->call('saveElement')->assertHasNoErrors();
        expect(MapElement::query()->where('kind', MapElementKind::Restroom)->count())->toBe(1)->and($space->fresh()->attributes['description'])->toBe('Sí puede');

        ($this->spaces)($space->id, $user)->set('form.capacity', 50)->call('saveElement')->assertForbidden();
        $newClassroom('920')->call('saveElement')->assertForbidden();
        $newClassroom('930')->call('saveElement')->assertForbidden();

        expect($space->room()->first()->capacity)->toBe(35)->and(Room::count())->toBe(2)
            ->and(Room::query()->where('code', '930')->sole())->capacity->toBe(20)->map_key->toBeNull();

        // Un salón que Salones pasó a otro edificio se queda ahí: una descripción no escribe el catálogo ni pide su permiso.
        $elsewhere = Building::factory()->for($this->campus)->create();
        app(UpdateRoom::class)->handle($space->room()->first(), ['building_id' => $elsewhere->id]);
        ($this->spaces)($space->id, $user)->set('form.description', 'Otra')->call('saveElement')->assertOk()->assertHasNoErrors();
        expect($space->room()->first()->building_id)->toBe($elsewhere->id)->and($space->fresh()->attributes['description'])->toBe('Otra');
    });

    it('MP-08, MP-09: los errores de la Action caen en su campo: una clave que ya está en el mapa, un piso que el edificio no tiene, una capacidad en cero y un dueño desactivado', function () {
        ($this->classroom)();
        $closed = Department::factory()->create(['code' => 'OFF', 'is_active' => false]);

        ($this->spaces)()->set('form.kind', 'classroom')->set('form.room_code', '910')->set('form.capacity', 30)->set('form.points', $this->beside)
            ->call('saveElement')->assertHasErrors('form.room_code')->assertSee('El salón 910 ya está en el mapa.');
        ($this->spaces)()->set('form.kind', 'office')->set('form.name', 'Cubículo 1')->set('form.floor', 2)->set('form.points', $this->beside)
            ->call('saveElement')->assertHasErrors('form.floor');
        ($this->spaces)()->set('form.kind', 'classroom')->set('form.room_code', '920')->set('form.capacity', 0)->set('form.points', $this->beside)
            ->call('saveElement')->assertHasErrors('form.capacity');
        ($this->spaces)()->set('form.kind', 'classroom')->set('form.room_code', '920')->set('form.capacity', 30)->set('form.department_id', $closed->id)->set('form.points', $this->beside)
            ->call('saveElement')->assertHasErrors('form.department_id')->assertHasNoErrors('form.points');

        expect(Room::count())->toBe(1)->and(MapElement::query()->where('kind', MapElementKind::Office)->count())->toBe(0);
    });

    it('MP-09: al tomar un salón del catálogo el formulario no le borra el nombre ni el dueño que el admin no llenó', function () {
        $owner = Department::factory()->create(['code' => 'SIS']);
        $room = Room::factory()->for($this->campus)->for(Building::factory()->for($this->campus)->create(), 'building')
            ->create(['code' => '910', 'name' => 'Aula vieja', 'department_id' => $owner->id, 'map_key' => null]);

        ($this->spaces)()->set('form.kind', 'classroom')->set('form.room_code', '910')->set('form.capacity', 30)->set('form.points', $this->inside)
            ->call('saveElement')->assertHasNoErrors();

        expect($room->fresh())->name->toBe('Aula vieja')->department_id->toBe($owner->id)->capacity->toBe(30)->map_key->toBe('Edificio Y|910')
            ->building_id->toBe($this->building->building_id);
    });

    it('un salón heredado sin salón del catálogo guarda su descripción sin pedirlo', function () {
        $legacy = MapElement::factory()->for($this->campus)->space($this->building)->create(['kind' => MapElementKind::Classroom, 'key' => '101', 'name' => '101']);

        ($this->spaces)($legacy->id)->assertSet('form.room_code', null)->assertSet('form.name', null)
            ->set('form.description', 'Heredado')->call('saveElement')->assertHasNoErrors();

        expect($legacy->fresh())->room_id->toBeNull()->name->toBe('101')->and($legacy->fresh()->attributes['description'])->toBe('Heredado')->and(Room::count())->toBe(0);
    });

    it('una cancha interior se edita aquí sin campos de catálogo y conserva su deporte', function () {
        $court = MapElement::factory()->for($this->campus)->space($this->building)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Principal', 'attributes' => ['sport' => 'basketball']]);

        // Sin «Deporte»: la publicación no lo lleva para una cancha interior, y el guardado deja el que tenía.
        ($this->spaces)($court->id)->assertSet('form.kind', 'court')->assertViewHas('withRoom', false)->assertDontSeeHtml('wire:model="form.sport"')
            ->set('form.name', 'Cancha techada')->set('form.synonyms', 'duela')->call('saveElement')->assertHasNoErrors();

        expect($court->fresh())->kind->toBe(MapElementKind::Court)->name->toBe('Cancha techada')
            ->and($court->fresh()->attributes)->toEqual(['sport' => 'basketball', 'synonyms' => 'duela']);
    });

    it('el encabezado de un alta dice «Nuevo espacio» y el edificio de un espacio que ya existe es de solo lectura', function () {
        $office = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9']);

        ($this->spaces)()->assertSeeHtml('<h2 class="text-lg font-semibold">Nuevo espacio</h2>')->assertSeeHtml('wire:model="form.building_id"');
        ($this->spaces)($office->id)->assertSeeHtml('<h2 class="text-lg font-semibold">Oficina Cubículo 9</h2>')->assertDontSeeHtml('wire:model="form.building_id"')
            ->assertViewHas('buildingName', $this->building->building->name);
    });
});

/*
| Las pestañas Entradas, Andadores y Áreas del mismo formulario (tarea 1.105.7): se guardan con CreateMapElement y
| UpdateMapElement y mandan solo lo que cambió; no llevan foto, y el terreno del campus no se oculta.
*/

describe('pestañas Entradas, Andadores y Áreas', function () {
    beforeEach(function () {
        $this->building = MapElement::factory()->for($this->campus)->building()->create(['key' => 'Edificio Y']);
        $this->texts = fn (array $meters): array => array_map(fn (array $point): string => MapCoordinate::format(...$point), mapLatLng($meters));
        $this->tab = fn (string $tab, ?string $id = null, ?string $parent = null, ?User $user = null): Testable => Livewire::actingAs($user ?? $this->admin)
            ->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => $id, 'parentId' => $parent]);
    });

    it('da de alta una entrada, un andador y una cancha desde su pestaña', function () {
        $building = MapElement::factory()->for($this->campus)->building()->create();
        $at = fn (array $meters): array => collect($meters)->map(fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m)))->all();
        $form = fn (string $tab, ?string $parent = null): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => null, 'parentId' => $parent]);

        $form('entrances', $building->building_id)->assertSet('form.name', 'Entrada')->assertCount('form.points', 1)->set('form.points', $at([[20, 21]]))->call('saveElement')->assertHasNoErrors();
        $form('walkways')->assertSet('form.width', 3)->assertCount('form.points', 2)->set('form.points', $at([[0, 30], [50, 30]]))->call('saveElement')->assertHasNoErrors();
        $form('areas')->set('form.kind', 'court')->set('form.name', 'Cancha nueva')->set('form.sport', 'basketball')->set('form.points', $at([[200, 100], [230, 100], [230, 115], [200, 115]]))->call('saveElement')->assertHasNoErrors();

        expect(MapElement::query()->where('kind', MapElementKind::Entrance)->sole()->attributes['estimated'])->toBeFalse()
            ->and(MapElement::query()->where('kind', MapElementKind::Walkway)->sole()->attributes['width'])->toEqual(3)
            ->and(MapElement::query()->where('kind', MapElementKind::Court)->sole()->attributes['sport'])->toBe('basketball');
    });

    it('una cancha de voleibol se guarda con su deporte', function () {
        $at = fn (array $meters): array => collect($meters)->map(fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m)))->all();

        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => null, 'parentId' => null])
            ->set('form.kind', 'court')->set('form.name', 'Canchas de Volleyball')->set('form.sport', 'volleyball')
            ->set('form.points', $at([[200, 100], [216, 100], [216, 108], [200, 108]]))->call('saveElement')->assertHasNoErrors();

        expect(MapElement::query()->where('kind', MapElementKind::Court)->sole()->attributes['sport'])->toBe('volleyball');
    });

    it('una entrada lejos de su edificio y un andador demasiado angosto son errores en su campo', function () {
        $building = MapElement::factory()->for($this->campus)->building()->create();
        $at = fn (array $meters): array => collect($meters)->map(fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m)))->all();
        $form = fn (string $tab, ?string $parent = null): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => null, 'parentId' => $parent]);

        $form('entrances', $building->building_id)->set('form.points', $at([[20, 35]]))->call('saveElement')->assertHasErrors('form.points');
        $form('walkways')->set('form.width', 0.3)->set('form.points', $at([[0, 30], [50, 30]]))->call('saveElement')->assertHasErrors('form.width');
    });

    it('el terreno del campus se edita pero no se oculta ni se da de alta otro', function () {
        $terrain = MapElement::query()->where('kind', MapElementKind::Terrain)->sole();

        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => $terrain->id])
            ->assertDontSee('Ocultar del mapa')->call('hideElement')->assertForbidden();
        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => null])
            ->assertDontSee('Terreno del campus');
    });

    it('el formulario del terreno solo tiene sus esquinas y se guarda', function () {
        $terrain = MapElement::query()->where('kind', MapElementKind::Terrain)->sole();
        $corners = ($this->texts)([[-300, -300], [310, -300], [300, 300], [-300, 300]]);

        ($this->tab)('areas', $terrain->id)->assertDontSee('Nombre')->assertDontSee('Tipo')->assertSeeHtml('data-testid="map-form-point"')
            ->set('form.points', $corners)->call('saveElement')->assertHasNoErrors();

        expect($terrain->fresh()->points[1][1])->toBe(MapCoordinate::parse($corners[1])[1]);
    });

    it('decisión 5: guardar una entrada manda estimated en false aunque nada cambie; el edificio es de solo lectura', function () {
        $entrance = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['attributes' => ['estimated' => true]]);

        ($this->tab)('entrances', $entrance->id)->assertDontSeeHtml('wire:model="form.building_id"')->assertSeeHtml('data-testid="map-form-building"')
            ->call('saveElement')->assertHasNoErrors();

        expect($entrance->fresh()->attributes['estimated'])->toBeFalse();
    });

    it('decisión 5: una entrada sin edificio es un error en el edificio', function () {
        ($this->tab)('entrances')->set('form.points', ($this->texts)([[20, 0]]))->set('form.building_id', null)->call('saveElement')->assertHasErrors('form.building_id');
    });

    it('decisión 5: el edificio de la entrada llega preseleccionado con parentId y se elige entre los del mapa', function () {
        ($this->tab)('entrances', null, $this->building->building_id)->assertSet('form.building_id', $this->building->building_id)
            ->assertViewHas('buildingOptions', fn (array $options): bool => array_column($options, 'id') === [$this->building->building_id]);
    });

    it('decisión 7: el tipo del área es de solo lectura al editar y el terreno nunca se ofrece', function () {
        $court = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Sur', 'attributes' => ['sport' => 'soccer']]);

        ($this->tab)('areas', $court->id)->assertSet('form.sport', 'soccer')->assertDontSeeHtml('wire:model.live="form.kind"')
            ->set('form.kind', 'green')->set('form.sport', 'basketball')->call('saveElement')->assertHasNoErrors();
        expect($court->fresh())->kind->toBe(MapElementKind::Court)->and($court->fresh()->attributes['sport'])->toBe('basketball');

        ($this->tab)('areas')->assertViewHas('kindOptions', fn (array $options): bool => array_column($options, 'id') === ['parking', 'court', 'green', 'planter', 'common_area'])
            ->set('form.kind', 'terrain')->set('form.points', ($this->texts)([[200, 100], [230, 100], [230, 115], [200, 115]]))->call('saveElement')->assertHasErrors('form.kind');
    });

    it('decisión 7: un área verde no lleva nombre y el deporte es solo de la cancha', function () {
        ($this->tab)('areas')->assertViewHas('withName', true)->assertViewHas('withSport', false)
            ->set('form.kind', 'court')->assertViewHas('withSport', true)
            ->set('form.kind', 'green')->assertViewHas('withName', false)->assertViewHas('withSport', false)
            ->set('form.points', ($this->texts)([[200, 100], [230, 100], [230, 115], [200, 115]]))->call('saveElement')->assertHasNoErrors();

        expect(MapElement::query()->where('kind', MapElementKind::Green)->sole()->name)->toBeNull();
    });

    it('un área común de Áreas pide nombre y no lleva deporte', function () {
        ($this->tab)('areas')->set('form.kind', 'common_area')->assertViewHas('withName', true)->assertViewHas('withSport', false)
            ->set('form.points', ($this->texts)([[200, 100], [230, 100], [230, 115], [200, 115]]))->call('saveElement')->assertHasErrors('form.name')
            ->assertViewHas('withHeight', true)->set('form.name', 'Titanic')->set('form.height', '1.2')->call('saveElement')->assertHasNoErrors();

        expect(MapElement::query()->where('kind', MapElementKind::CommonArea)->sole())->name->toBe('Titanic')->attributes->toBe(['height' => 1.2]);
    });

    it('una cancha de Áreas pide su deporte: sin elegirlo no se da de alta, y la que no lo tenía se guarda al elegirlo', function () {
        ($this->tab)('areas')->set('form.kind', 'court')->assertDontSee('Sin deporte')
            ->set('form.name', 'Cancha nueva')->set('form.points', ($this->texts)([[200, 100], [230, 100], [230, 115], [200, 115]]))
            ->call('saveElement')->assertHasErrors('form.sport');
        expect(MapElement::query()->where('kind', MapElementKind::Court)->count())->toBe(0);

        $bare = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Sur']);
        ($this->tab)('areas', $bare->id)->call('saveElement')->assertHasErrors('form.sport')
            ->set('form.sport', 'soccer')->call('saveElement')->assertHasNoErrors();
        expect($bare->fresh()->attributes['sport'])->toBe('soccer');
    });

    it('el formulario de una entrada estimada dice, junto a «Guardar», que guardarla la confirma; el de una confirmada y el de un alta no', function () {
        $estimated = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['attributes' => ['estimated' => true]]);
        $confirmed = MapElement::factory()->for($this->campus)->entrance($this->building)->create();

        ($this->tab)('entrances', $estimated->id)->assertSee('Esta entrada es estimada')->assertSee('al guardar queda confirmada');
        ($this->tab)('entrances', $confirmed->id)->assertDontSee('Esta entrada es estimada');
        ($this->tab)('entrances', null, $this->building->building_id)->assertDontSee('Esta entrada es estimada');
    });

    it('guardar sin tocar nada no escribe nada: el elemento queda con su fecha y la bitácora no crece', function (string $tab, Closure $make) {
        $element = $make($this->campus, $this->building);
        $before = $element->fresh()->updated_at;
        $logged = Activity::count();
        $this->travel(1)->minutes();

        ($this->tab)($tab, $element->id)->call('saveElement')->assertHasNoErrors()->assertDispatched('map-element-saved');

        expect($element->fresh()->updated_at)->toEqual($before)->and(Activity::count())->toBe($logged);
    })->with([
        'una entrada confirmada' => ['entrances', fn (Campus $campus, MapElement $building): MapElement => MapElement::factory()->entrance($building)->create(['name' => 'Entrada'])],
        'un andador' => ['walkways', fn (Campus $campus): MapElement => MapElement::factory()->for($campus)->walkway()->create()],
        'un estacionamiento' => ['areas', fn (Campus $campus): MapElement => MapElement::factory()->for($campus)->parking()->create(['name' => 'Estacionamiento principal'])],
        'una cancha' => ['areas', fn (Campus $campus): MapElement => MapElement::factory()->for($campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Sur', 'attributes' => ['sport' => 'soccer']])],
        'un área verde' => ['areas', fn (Campus $campus): MapElement => MapElement::factory()->for($campus)->create()],
        'el terreno' => ['areas', fn (Campus $campus): MapElement => MapElement::query()->where('campus_id', $campus->id)->where('kind', MapElementKind::Terrain)->sole()],
    ]);

    it('una pestaña sin foto no la recibe: quitarla es 403 y la que llega con el guardado no se guarda', function () {
        $walkway = MapElement::factory()->for($this->campus)->walkway()->create();

        ($this->tab)('walkways', $walkway->id)->call('removePhoto')->assertForbidden();
        ($this->tab)('walkways', $walkway->id)->set('photo', UploadedFile::fake()->image('frente.jpg', 800, 600))->set('form.width', 4)
            ->call('saveElement')->assertHasNoErrors();

        expect(Storage::disk('map_photos')->allFiles())->toBe([])
            ->and($walkway->fresh()->attributes)->not->toHaveKey('photo')
            ->and($walkway->fresh()->attributes['width'])->toEqual(4);
    });

    it('un estacionamiento y una cancha no se guardan sin nombre; el de una entrada se puede vaciar y queda sin nombre', function () {
        $corners = ($this->texts)([[200, 100], [230, 100], [230, 115], [200, 115]]);

        ($this->tab)('areas')->set('form.kind', 'parking')->set('form.points', $corners)->call('saveElement')->assertHasErrors('form.name');
        ($this->tab)('areas')->set('form.kind', 'court')->set('form.sport', 'soccer')->set('form.name', '')->set('form.points', $corners)
            ->call('saveElement')->assertHasErrors('form.name')->assertHasNoErrors('form.sport');
        expect(MapElement::query()->whereIn('kind', [MapElementKind::Parking, MapElementKind::Court])->count())->toBe(0);

        $entrance = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['name' => 'Entrada norte']);
        ($this->tab)('entrances', $entrance->id)->set('form.name', '')->call('saveElement')->assertHasNoErrors();
        expect($entrance->fresh()->name)->toBeNull();
    });

    it('una entrada cuyo edificio es de otro campus o no está en el mapa es un error en el edificio', function (Closure $buildingId) {
        $form = ($this->tab)('entrances')->set('form.building_id', $buildingId($this->campus))->set('form.points', ($this->texts)([[20, 0]]))
            ->call('saveElement')->assertNotDispatched('map-element-saved');

        expect($form->errors()->keys())->toBe(['form.building_id'])
            ->and(MapElement::query()->where('kind', MapElementKind::Entrance)->count())->toBe(0);
    })->with([
        // Un edificio del catálogo de otro campus, sin elemento en el mapa: el mapa sigue siendo de un solo campus.
        'de otro campus' => [fn (): string => Building::factory()->for(Campus::factory()->create(['code' => 'C2']))->create()->id],
        'fuera del mapa' => [fn (Campus $campus): string => Building::factory()->for($campus)->create()->id],
    ]);

    it('decisión 4: el 404 mira también el lugar: Espacios no abre lo de afuera, Áreas no abre lo de adentro, y Estacionamientos no abre', function () {
        $outside = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Sur']);
        $inside = MapElement::factory()->space($this->building)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Principal']);

        Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'spaces', 'elementId' => $outside->id])->assertNotFound();
        ($this->tab)('areas', $inside->id)->assertNotFound();
        ($this->tab)('areas', $outside->id)->assertOk();
        ($this->tab)('parkings')->assertNotFound();
        ($this->tab)('entrances', $this->building->id)->assertNotFound();
    });

    it('decisión 2: ni entradas, andadores ni áreas llevan foto; un andador se oculta y se vuelve a mostrar', function () {
        $walkway = MapElement::factory()->for($this->campus)->walkway()->create();

        foreach (['entrances', 'walkways', 'areas'] as $tab) {
            ($this->tab)($tab)->assertDontSeeHtml('wire:model="photo"');
        }

        ($this->tab)('walkways', $walkway->id)->assertSee('Ocultar del mapa')->call('hideElement');
        expect($walkway->fresh()->is_active)->toBeFalse();
        ($this->tab)('walkways', $walkway->id)->assertSee('Mostrar en el mapa');
        ($this->tab)('buildings')->assertSeeHtml('wire:model="photo"');
    });

    it('MP-06: sin el permiso, ninguno de los tres formularios abre ni guarda', function (string $tab) {
        $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
        $element = MapElement::factory()->for($this->campus)->walkway()->create();

        ($this->tab)($tab, null, null, $user)->assertForbidden();
        Livewire::actingAs($user)->test('facilities::components.map-element-form', ['tab' => 'walkways', 'elementId' => $element->id])->assertForbidden();
    })->with(['entrances', 'walkways', 'areas']);

    it('MP-06: quien pierde el permiso con el formulario de un andador abierto no guarda', function () {
        $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
        $form = ($this->tab)('walkways', $walkway->id);
        $this->actingAs(User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create());

        $form->set('form.width', 5)->call('saveElement')->assertForbidden();
        expect($walkway->fresh()->attributes['width'])->toEqual(3);
    });

    it('un ancho tecleado se guarda como número', function () {
        $walkway = MapElement::factory()->for($this->campus)->walkway()->create();

        ($this->tab)('walkways', $walkway->id)->set('form.width', '5.5')->call('saveElement')->assertHasNoErrors();

        expect($walkway->fresh()->attributes['width'])->toBe(5.5);
    });

    it('guardar solo las coordenadas de un andador no regresa el ancho que se cambió con el formulario abierto', function () {
        $this->freezeTime();
        $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
        $form = ($this->tab)('walkways', $walkway->id);
        app(UpdateMapElement::class)->handle($walkway, ['attributes' => ['width' => 8]]);

        $form->set('form.points', ($this->texts)([[0, 40], [50, 40]]))->call('saveElement')->assertHasNoErrors();

        expect($walkway->fresh()->attributes['width'])->toEqual(8)->and($walkway->fresh()->points)->not->toBe($walkway->points);
    });

    it('guardar solo el nombre de una cancha no regresa el deporte que se cambió con el formulario abierto', function () {
        $this->freezeTime();
        $court = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha Sur', 'attributes' => ['sport' => 'soccer']]);
        $form = ($this->tab)('areas', $court->id);
        app(UpdateMapElement::class)->handle($court, ['attributes' => ['sport' => 'baseball']]);

        $form->set('form.name', 'Cancha Norte')->call('saveElement')->assertHasNoErrors();

        expect($court->fresh())->name->toBe('Cancha Norte')->and($court->fresh()->attributes['sport'])->toBe('baseball');
    });

    it('decisión 11: las coordenadas muestran todos sus errores, no solo el primero', function () {
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['form.points' => ['Primer error.', 'Segundo error.']]));
        view()->share('errors', $errors);
        $html = view('facilities::map-editor.fields.points', ['form' => ['points' => ['']], 'canRemovePoint' => false, 'canAddPoint' => false])->render();

        expect($html)->toContain('Primer error.')->toContain('Segundo error.');
    });
});

/*
| La pestaña Estacionamientos (MP-10): las filas de cajones de un estacionamiento de afuera. Solo se dibujan: ningún
| cajón es un registro.
*/

describe('pestaña Estacionamientos', function () {
    beforeEach(function () {
        $this->building = MapElement::factory()->for($this->campus)->building()->create();
        $this->parking = MapElement::factory()->for($this->campus)->parking()->create();
        $this->at = fn (array $meters): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$meters));
        $this->row = fn (?string $id = null, ?string $parent = 'parking', ?User $user = null): Testable => Livewire::actingAs($user ?? $this->admin)
            ->test('facilities::components.map-element-form', ['tab' => 'parkings', 'elementId' => $id, 'parentId' => $parent === 'parking' ? $this->parking->id : $parent]);
        $this->points = fn (): array => [($this->at)([105, 5]), ($this->at)([130, 5])];
    });

    it('MP-10: da de alta una fila de cajones dentro de su estacionamiento', function () {
        $parking = $this->parking;
        $at = $this->at;
        $form = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'parkings', 'elementId' => null, 'parentId' => $parking->id]);

        $form()->assertSet('form.depth', 6)->assertSet('form.side', 'left')
            ->set('form.stall', 'motorcycle')->assertSet('form.depth', 4)
            ->set('form.stall', 'accessible')->assertSet('form.depth', 6)
            ->set('form.points', [$at([105, 5]), $at([130, 5])])->set('form.count', 10)->assertSee('Cada cajón: 2.5 m')
            ->call('saveElement')->assertHasNoErrors();
        $form()->set('form.points', [$at([95, 5]), $at([130, 5])])->set('form.count', 10)->call('saveElement')->assertHasErrors('form.points');
        $form()->set('form.points', [$at([105, 5]), $at([130, 5])])->set('form.count', 50)->call('saveElement')->assertHasErrors('form.count');

        expect(MapElement::query()->where('kind', MapElementKind::StallRow)->sole())->parent_id->toBe($parking->id)
            ->and(MapElement::query()->where('kind', MapElementKind::StallRow)->sole()->attributes)->toMatchArray(['count' => 10, 'stall' => 'accessible', 'side' => 'left', 'depth' => 6]);
    });

    it('MP-10: elegir el tipo propone su fondo: 6 m autos y discapacitados, 4 m motos', function () {
        $form = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'parkings', 'elementId' => null, 'parentId' => $this->parking->id]);

        $form()->assertSet('form.depth', 6)
            ->set('form.stall', 'motorcycle')->assertSet('form.depth', 4)
            ->set('form.stall', 'accessible')->assertSet('form.depth', 6);
    });

    it('MP-10: un fondo fuera de 1 a 6 m no se guarda', function () {
        ($this->row)()->set('form.points', ($this->points)())->set('form.count', 10)->set('form.depth', 0)->call('saveElement')->assertHasErrors('form.depth');

        expect(MapElement::query()->where('kind', MapElementKind::StallRow)->count())->toBe(0);
    });

    it('cambiar el tipo no pisa el fondo que el admin tecleó para el mismo tipo', function () {
        ($this->row)()->set('form.stall', 'motorcycle')->set('form.depth', 2)->set('form.stall', 'motorcycle')->assertSet('form.depth', 2)
            ->set('form.stall', 'normal')->assertSet('form.depth', 6)->set('form.depth', 4)
            ->set('form.stall', 'accessible')->assertSet('form.depth', 4);
    });

    it('debajo del número de cajones dice el ancho de cada uno, y nada mientras falte un dato', function () {
        ($this->row)()->assertDontSee('Cada cajón')
            ->set('form.count', 10)->assertDontSee('Cada cajón')
            ->set('form.points', [($this->at)([105, 5]), 'no es una coordenada'])->assertDontSee('Cada cajón')
            ->set('form.points', ($this->points)())->assertSee('Cada cajón: 2.5 m')
            ->set('form.count', 0)->assertDontSee('Cada cajón');
    });

    it('el estacionamiento es de solo lectura al editar, y las opciones de tipo y lado son las de las reglas', function () {
        $row = MapElement::factory()->for($this->campus)->stallRow($this->parking)->create();

        ($this->row)($row->id, null)->assertSet('form.stall', 'normal')->assertSet('form.count', 10)->assertDontSeeHtml('wire:model="form.parent_id"')
            ->assertViewHas('stallOptions', fn (array $options): bool => array_column($options, 'id') === ['normal', 'accessible', 'motorcycle'])
            ->assertViewHas('sideOptions', fn (array $options): bool => array_column($options, 'id') === ['left', 'right', 'both']);
    });

    it('guardar solo el número de cajones no regresa el fondo que se cambió con el formulario abierto', function () {
        $this->freezeTime();
        $row = MapElement::factory()->for($this->campus)->stallRow($this->parking)->create();
        $form = ($this->row)($row->id, null);
        app(UpdateMapElement::class)->handle($row, ['attributes' => ['depth' => 4]]);

        $form->set('form.count', 8)->call('saveElement')->assertHasNoErrors();

        expect($row->fresh()->attributes)->toMatchArray(['count' => 8, 'depth' => 4, 'stall' => 'normal'])->and($row->fresh()->points)->toBe($row->points);
    });

    it('guardar una fila sin tocar nada no escribe nada', function () {
        $row = MapElement::factory()->for($this->campus)->stallRow($this->parking)->create();
        $before = $row->fresh()->updated_at;
        $logged = Activity::count();
        $this->travel(1)->minutes();

        ($this->row)($row->id, null)->call('saveElement')->assertHasNoErrors()->assertDispatched('map-element-saved');

        expect($row->fresh()->updated_at)->toEqual($before)->and(Activity::count())->toBe($logged);
    });

    it('una fila se oculta y se vuelve a mostrar, y no lleva foto', function () {
        $row = MapElement::factory()->for($this->campus)->stallRow($this->parking)->create();

        ($this->row)($row->id, null)->assertDontSeeHtml('wire:model="photo"')->assertSee('Ocultar del mapa')->call('hideElement');
        expect($row->fresh()->is_active)->toBeFalse();
    });

    it('un estacionamiento dentro de un edificio, otro que no es de este campus o ninguno no abren el alta de una fila', function (Closure $parent) {
        ($this->row)(null, $parent($this->campus, $this->building))->assertNotFound();
    })->with([
        'dentro de un edificio' => [fn (Campus $campus, MapElement $building): string => MapElement::factory()->for($campus)->parking()->create(['building_id' => $building->building_id, 'floor' => 1])->id],
        'de otro campus' => [fn (): string => MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->parking()->create()->id],
        'una cancha' => [fn (Campus $campus): string => MapElement::factory()->for($campus)->create(['kind' => MapElementKind::Court, 'name' => 'Cancha'])->id],
        'ninguno' => [fn (): ?string => null],
    ]);

    it('MP-06: sin el permiso, la fila no abre ni guarda', function () {
        $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
        $row = MapElement::factory()->for($this->campus)->stallRow($this->parking)->create();

        ($this->row)(null, 'parking', $user)->assertForbidden();
        ($this->row)($row->id, null, $user)->assertForbidden();

        $form = ($this->row)($row->id, null);
        $this->actingAs($user);
        $form->set('form.count', 5)->call('saveElement')->assertForbidden();
        expect($row->fresh()->attributes['count'])->toBe(10);
    });
});

it('MP-07: el formulario de un andador ofrece Eliminar; el de un edificio, no', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $open = fn (string $tab, MapElement $element): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => $element->id]);

    $open('walkways', $walkway)->assertSeeHtml('data-testid="map-element-delete"');
    $open('buildings', $building)->assertDontSeeHtml('data-testid="map-element-delete"')->call('deleteElement')->assertForbidden();
});

it('MP-07: Eliminar un andador desde el formulario lo elimina y cierra el formulario', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();

    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'walkways', 'elementId' => $walkway->id])
        ->call('deleteElement')->assertDispatched('map-element-saved')->assertDispatched('map-editor-reload');

    expect($walkway->fresh()->trashed())->toBeTrue();
});

it('MP-07: Eliminar un estacionamiento avisa cuántas filas se van con él', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    MapElement::factory()->count(2)->stallRow($parking)->create();

    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => $parking->id])
        ->assertSee('Se eliminan también sus 2 filas de cajones.');

    $single = MapElement::factory()->for($this->campus)->parking()->create();
    MapElement::factory()->stallRow($single)->create();

    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => $single->id])
        ->assertSee('Se elimina también 1 fila de cajones.')->assertDontSee('filas de cajones');
});

/*
| El dibujo (stage 2): el visor devuelve metros con `drawn()` y el formulario los vuelve renglones, con la vista previa
| completa y las medidas.
*/

describe('dibujo en el formulario', function () {
    beforeEach(function () {
        $this->parking = MapElement::factory()->for($this->campus)->parking()->create();
        $this->open = fn (string $tab, ?string $id = null, ?string $parent = null): Testable => Livewire::actingAs($this->admin)
            ->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => $id, 'parentId' => $parent]);
        $this->back = fn (string $text): array => app(MapProjection::class)->toMeters(...MapCoordinate::parse($text));
        $this->row = fn (): Testable => ($this->open)('parkings', null, $this->parking->id);
    });

    it('drawn() convierte los metros dibujados en las coordenadas del formulario', function () {
        $form = ($this->open)('walkways')->call('drawn', [[10, 20], [30, 20]], false, 7)->assertCount('form.points', 2)
            ->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['echo'] === 7 && $p['draw'] === true && $p['snap'] === true && count($p['points']) === 2);

        foreach ([[10, 20], [30, 20]] as $i => $meters) {
            $got = ($this->back)($form->get("form.points.{$i}"));
            expect(abs($got[0] - $meters[0]))->toBeLessThan(0.06)->and(abs($got[1] - $meters[1]))->toBeLessThan(0.06);
        }
    });

    it('drawn() conserva el texto de un renglón que no se movió', function () {
        $text = MapCoordinate::format(...app(MapProjection::class)->toLatLng(10, 20)).'0';
        $meters = ($this->back)($text);

        ($this->open)('walkways')->set('form.points.0', '31.72069412345678, -106.42346112345678')->call('drawn', [[...app(MapProjection::class)->toMeters(31.72069412345678, -106.42346112345678)], [30, 20]])
            ->assertSet('form.points.0', '31.72069412345678, -106.42346112345678');
        expect($meters)->toBeArray();
    });

    it('drawn() rechaza lo que no son pares de números y más de 60 puntos', function () {
        ($this->open)('walkways')->call('drawn', [[1, 'x'], [2, 3]])->assertHasErrors('form.points');
        ($this->open)('walkways')->call('drawn', array_fill(0, 61, [1, 1]))->assertHasErrors('form.points');
        ($this->open)('walkways')->call('drawn', [[1, 'x'], [2, 3]])->assertHasErrors('form.points')
            ->call('drawn', [[10, 20], [30, 20]])->assertHasNoErrors('form.points');
    });

    it('al abrir un área verde el formulario manda su vista previa con draw y adding falso', function () {
        $green = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Green]);

        ($this->open)('areas', $green->id)->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['draw'] === true && $p['adding'] === false && $p['stay'] === true);
    });

    it('un edificio y un estacionamiento interior no se dibujan: draw falso', function () {
        $building = MapElement::factory()->for($this->campus)->building()->create();

        ($this->open)('buildings')->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['draw'] === false);
        ($this->open)('spaces', null, $building->building_id)->set('form.kind', 'parking')->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['draw'] === false);
    });

    it('Áreas da de alta una jardinera sin nombre y su vista previa trae draw', function () {
        ($this->open)('areas')->set('form.kind', 'planter')->assertViewHas('withName', false)
            ->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['draw'] === true)
            ->call('drawn', [[200, 100], [230, 100], [230, 115], [200, 115]])->call('saveElement')->assertHasNoErrors();

        expect(MapElement::query()->where('kind', MapElementKind::Planter)->sole()->name)->toBeNull();
    });

    it('con draw, la vista previa trae un solo punto aunque falten para la forma', function () {
        ($this->open)('areas')->set('form.kind', 'green')->call('drawn', [[10, 20]])
            ->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['draw'] === true && count($p['points']) === 1);
    });

    it('las medidas: largo de un andador, área de un polígono y ancho de cajón con advertencia', function () {
        ($this->open)('walkways')->call('drawn', [[0, 0], [30, 0]])->assertViewHas('measures', fn (array $m): bool => abs($m['length'] - 30) <= 0.1);
        ($this->open)('areas')->set('form.kind', 'green')->call('drawn', [[0, 0], [10, 0], [10, 10], [0, 10]])->assertViewHas('measures', fn (array $m): bool => abs($m['area'] - 100) <= 1);
        ($this->row)()->call('drawn', [[100, 5], [125, 5]])->set('form.count', 10)
            ->assertViewHas('measures', fn (array $m): bool => abs($m['cellWidth'] - 2.5) <= 0.1 && $m['cellWarning'] === false)
            ->set('form.count', 40)->assertViewHas('measures', fn (array $m): bool => $m['cellWarning'] === true);
    });

    it('al dibujar una fila de cajones se propone cuántos caben con el ancho usual', function () {
        ($this->row)()->call('drawn', [[100, 5], [125, 5]])->assertSet('form.count', 10)
            ->set('form.stall', 'accessible')->call('drawn', [[100, 5], [119, 5]])->assertSet('form.count', 5);
        ($this->row)()->set('form.stall', 'motorcycle')->call('drawn', [[100, 5], [112, 5]])->assertSet('form.count', 10);
        ($this->row)()->set('form.stall', 'accessible')->call('drawn', [[100, 5], [115, 5]])->assertSet('form.count', 4);
        ($this->row)()->call('drawn', [[100, 5], [104.5, 5]])->assertSet('form.count', 2);
        ($this->row)()->set('form.count', 3)->call('drawn', [[100, 5], [125, 5]])->assertSet('form.count', 3);
    });

    it('un tipo de fila vacío o que no es un texto (un navegador manipulado) no rompe drawn() ni propone cajones', function (mixed $stall) {
        ($this->row)()->set('form.stall', $stall)->call('drawn', [[100, 5], [125, 5]])->assertOk()->assertSet('form.count', null)
            ->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['row']['t'] === '' && count($p['points']) === 2);
    })->with(['vacío' => [null], 'una lista' => [['normal']]]);

    it('MP-10: la vista previa de una fila no lleva más de 200 cajones, por más que se tecleen', function () {
        ($this->row)()->set('form.count', 200000)->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['row']['n'] === 200);
    });

    it('cambiar el lado o el tipo de una fila manda la vista previa con row', function () {
        ($this->row)()->set('form.side', 'right')->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['row']['side'] === 'right')
            ->set('form.stall', 'motorcycle')->assertDispatched('map-editor-preview', fn (string $name, array $p): bool => $p['row']['t'] === 'motorcycle');
    });

    it('los botones de dibujo solo se ven cuando el elemento se dibuja', function () {
        ($this->open)('walkways')->assertSeeHtml('data-testid="map-draw-finish"')->assertSeeHtml('data-testid="map-draw-undo"')->assertSeeHtml('data-testid="map-draw-restart"');
        ($this->open)('buildings')->assertDontSeeHtml('data-testid="map-draw-finish"');
    });
});
