<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use Illuminate\Validation\ValidationException;

/*
| MP-09: el edificio del catálogo y su contorno en el mapa se guardan juntos o no se guarda nada.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->actingAs(User::factory()->admin()->create());
    $this->data = fn (array $overrides = []): array => ['code' => 'Z', 'name' => 'Edificio Z', 'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]),
        'attributes' => ['category' => 'Salones', 'floors' => 1], ...$overrides];
    $this->save = fn (?MapElement $element = null, array $overrides = []): MapElement => app(SaveMapBuilding::class)->handle($this->campus, $element, ($this->data)($overrides));
});

it('MP-09: da de alta el edificio en el catálogo y en el mapa a la vez', function () {
    $element = ($this->save)();

    expect($element->kind)->toBe(MapElementKind::Building)->and($element->key)->toBe('Edificio Z')
        ->and($element->building)->code->toBe('Z')->name->toBe('Edificio Z')->map_key->toBe('Edificio Z')->is_active->toBeTrue();
});

it('MP-09: liga un edificio del catálogo que no estaba en el mapa, y rechaza uno que ya está', function () {
    $existing = Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Viejo', 'map_key' => 'Otra']);
    $element = ($this->save)();

    expect($element->building_id)->toBe($existing->id)->and($existing->fresh()->name)->toBe('Edificio Z')
        ->and($existing->fresh()->map_key)->toBe($element->key)
        ->and(Building::query()->where('campus_id', $this->campus->id)->count())->toBe(1)
        ->and(fn () => ($this->save)())->toThrow(ValidationException::class, 'El edificio Z ya está en el mapa.');
});

it('MP-09: restaura y liga un edificio borrado del catálogo', function () {
    $deleted = Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Viejo']);
    $deleted->delete();

    $element = ($this->save)();

    expect($element->building_id)->toBe($deleted->id)->and($deleted->fresh()->trashed())->toBeFalse()
        ->and($deleted->fresh()->name)->toBe('Edificio Z')->and(Building::withTrashed()->count())->toBe(1);
});

it('MP-09: un segundo edificio con el mismo nombre recibe la llave con #2 y la deja en su map_key', function () {
    ($this->save)();
    $second = ($this->save)(null, ['code' => 'Y', 'points' => mapLatLng([[260, 0], [290, 0], [290, 20], [260, 20]])]);

    expect($second->key)->toBe('Edificio Z#2')->and($second->building->fresh()->map_key)->toBe('Edificio Z#2');
});

it('MP-09: si el contorno no pasa, no queda un edificio del catálogo a medias', function () {
    expect(fn () => ($this->save)(null, ['points' => mapLatLng([[900, 0], [940, 0], [940, 20], [900, 20]])]))->toThrow(ValidationException::class, 'a más de 100 m del terreno')
        ->and(Building::count())->toBe(0)->and(MapElement::query()->where('kind', MapElementKind::Building)->count())->toBe(0);
});

it('MP-09: un atributo inválido se reporta en su campo y no deja edificio del catálogo', function () {
    try {
        ($this->save)(null, ['attributes' => ['floors' => 3]]);
        $this->fail('Debió lanzar ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('attributes.floors');
    }

    expect(Building::count())->toBe(0);
});

it('MP-09: al editar renombra el mismo edificio y conserva su llave', function () {
    $element = ($this->save)();
    ($this->save)($element, ['code' => 'ZZ', 'name' => 'Edificio Zeta', 'attributes' => ['description' => 'Nuevo']]);

    expect($element->fresh()->key)->toBe('Edificio Z')->and($element->fresh()->attributes['description'])->toBe('Nuevo')
        ->and($element->fresh()->name)->toBe('Edificio Zeta')
        ->and($element->building->fresh())->code->toBe('ZZ')->name->toBe('Edificio Zeta')->map_key->toBe('Edificio Z')
        ->and(Building::count())->toBe(1);
});

it('MP-09: un nombre con espacios queda recortado igual en el edificio, el elemento, su llave y el map_key', function () {
    $element = ($this->save)(null, ['name' => '  Edificio Z  ']);

    expect($element->fresh())->name->toBe('Edificio Z')->key->toBe('Edificio Z')
        ->and($element->building->fresh())->name->toBe('Edificio Z')->map_key->toBe('Edificio Z');
});

it('MP-09: al editar, un nombre con espacios queda recortado igual en el edificio y el elemento', function () {
    $element = ($this->save)();
    ($this->save)($element, ['name' => '  Edificio Zeta  ']);

    expect($element->fresh()->name)->toBe('Edificio Zeta')->and($element->building->fresh()->name)->toBe('Edificio Zeta');
});

it('MP-09: si al editar el contorno no pasa, el edificio del catálogo no cambia', function () {
    $element = ($this->save)();

    try {
        ($this->save)($element, ['code' => 'ZZ', 'name' => 'Otro', 'points' => mapLatLng([[900, 0], [940, 0], [940, 20], [900, 20]])]);
        $this->fail('Debió lanzar ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('points');
    }

    expect($element->building->fresh())->code->toBe('Z')->name->toBe('Edificio Z');
});

it('una edición sin puntos deja los guardados tal cual', function () {
    $element = ($this->save)();
    $stored = $element->fresh()->points;
    $data = ($this->data)(['name' => 'Edificio Z2']);
    unset($data['points']);

    app(SaveMapBuilding::class)->handle($this->campus, $element, $data);

    expect($element->fresh()->points)->toBe($stored)->and($element->fresh()->name)->toBe('Edificio Z2');
});

it('una edición con un updated_at viejo no guarda ni el catálogo ni el elemento', function () {
    $element = ($this->save)();
    $seen = $element->updated_at;
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($element, ['attributes' => ['description' => 'De otra sesión']]);

    expect(fn () => app(SaveMapBuilding::class)->handle($this->campus, $element, ($this->data)(['code' => 'Y']), $seen))
        ->toThrow(ValidationException::class, 'Alguien más cambió este elemento.')
        ->and($element->building->fresh()->code)->toBe('Z');
});

it('un cambio solo del catálogo mueve el updated_at del elemento', function () {
    $element = ($this->save)();
    $before = $element->fresh()->updated_at;
    $this->travel(1)->minutes();

    app(SaveMapBuilding::class)->handle($this->campus, $element, ($this->data)(['code' => 'Y']), $before);

    expect($element->fresh()->updated_at->gt($before))->toBeTrue()->and($element->building->fresh()->code)->toBe('Y');
});

it('MP-09: en una edición la clave y el nombre son opcionales y, sin ellos, el catálogo y el nombre del elemento no cambian', function () {
    $element = ($this->save)();
    MapElement::query()->whereKey($element->id)->update(['name' => null]);

    app(SaveMapBuilding::class)->handle($this->campus, $element, ['attributes' => ['description' => 'Nueva']]);

    expect($element->fresh())->name->toBeNull()->and($element->fresh()->attributes['description'])->toBe('Nueva')
        ->and($element->building->fresh())->code->toBe('Z')->name->toBe('Edificio Z');
});

it('MP-09: en un alta la clave y el nombre son obligatorios', function (string $missing) {
    $data = ($this->data)();
    unset($data[$missing]);

    try {
        app(SaveMapBuilding::class)->handle($this->campus, null, $data);
        $this->fail('Debió lanzar ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($missing);
    }

    expect(Building::count())->toBe(0);
})->with(['code', 'name']);
