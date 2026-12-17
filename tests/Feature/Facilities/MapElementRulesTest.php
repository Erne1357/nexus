<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use Illuminate\Validation\ValidationException;

/*
| Reglas de captura de un elemento del mapa (MP-08, MP-10, MP-11): `check` es puro y `freeKey` es lo único que consulta.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();          // 600 × 600 m
    $this->building = MapElement::factory()->for($this->campus)->building()->create();        // [0,0] a [40,20], 1 piso
    $this->parking = MapElement::factory()->for($this->campus)->parking()->create();          // [100,0] a [160,30]
    $this->rules = app(MapElementRules::class);
    $this->box = fn (float $x, float $z, float $w = 6, float $d = 8): array => mapLatLng([[$x, $z], [$x + $w, $z], [$x + $w, $z + $d], [$x, $z + $d]]);
});

it('MP-08: acepta un espacio dentro del edificio con 0.5 m de tolerancia y rechaza el que se sale', function () {
    $check = fn (array $points): array => $this->rules->check(MapElementKind::Office, ['points' => $points, 'floor' => 1], $this->terrain, $this->building);

    expect($check(($this->box)(2, 2)))->toBe([])
        ->and($check(($this->box)(-0.4, 2)))->toBe([])
        ->and($check(($this->box)(-0.7, 2)))->toBe(['points' => 'La esquina 1 queda fuera del contorno del edificio.']);
});

it('rechaza un piso que el edificio no tiene', function () {
    $check = fn (int $floor): array => $this->rules->check(MapElementKind::Office, ['points' => ($this->box)(2, 2), 'floor' => $floor], $this->terrain, $this->building);

    expect($check(2))->toBe(['floor' => 'El piso es 1 o 2 y no puede pasar de los pisos del edificio.'])
        ->and($check(3))->toHaveKey('floor')
        ->and($check(1))->toBe([]);
});

it('MP-11: rechaza una coordenada a más de 100 m del terreno y acepta la que queda a 90 m', function () {
    $check = fn (float $x): array => $this->rules->check(MapElementKind::Green, ['points' => ($this->box)($x, 0, 5, 5)], $this->terrain);

    expect($check(385))->toBe([])                       // el terreno llega a x = 300; la esquina más lejana queda a 90 m
        ->and($check(400))->toBe(['points' => 'La coordenada 2 queda a más de 100 m del terreno del campus.'])
        ->and($this->rules->check(MapElementKind::Green, ['points' => ($this->box)(0, 0)], null))->toBe(['points' => 'Primero captura el terreno del campus.']);
});

it('revisa el terreno contra el origen del campus, no contra sí mismo', function () {
    expect($this->rules->check(MapElementKind::Terrain, ['points' => ($this->box)(-300, -300, 600, 600)], null))->toBe([])
        ->and($this->rules->check(MapElementKind::Terrain, ['points' => ($this->box)(1400, 0, 200, 200)], null))->toBe(['points' => 'La esquina 2 queda a más de 1.5 km del origen del campus.']);
});

it('rechaza un contorno con menos de 3 esquinas, con más de 60 o sin área', function () {
    $line = mapLatLng([[0, 0], [5, 5], [10, 10]]);

    expect($this->rules->check(MapElementKind::Green, ['points' => array_slice(($this->box)(0, 0), 0, 2)], $this->terrain))->toBe(['points' => 'Un contorno lleva de 3 a 60 esquinas.'])
        ->and($this->rules->check(MapElementKind::Green, ['points' => array_fill(0, 61, mapLatLng([[0, 0]])[0])], $this->terrain))->toHaveKey('points')
        ->and($this->rules->check(MapElementKind::Green, ['points' => $line], $this->terrain))->toBe(['points' => 'Las esquinas no forman un contorno: están repetidas o en línea recta.']);
});

it('revisa entradas, andadores y edificios', function () {
    expect($this->rules->check(MapElementKind::Entrance, ['points' => mapLatLng([[20, 28]])], $this->terrain, $this->building))->toBe([])
        ->and($this->rules->check(MapElementKind::Entrance, ['points' => mapLatLng([[20, 31]])], $this->terrain, $this->building))->toBe(['points' => 'La entrada queda a más de 10 m del contorno de su edificio.'])
        ->and($this->rules->check(MapElementKind::Walkway, ['points' => mapLatLng([[0, 30], [50, 30]]), 'attributes' => ['width' => 0.3]], $this->terrain))->toBe(['attributes.width' => 'El ancho del andador va de 0.5 a 20 m.'])
        ->and($this->rules->check(MapElementKind::Building, ['points' => ($this->box)(200, 0, 30, 30), 'attributes' => ['floors' => 3, 'height' => 80]], $this->terrain))->toBe(['attributes.floors' => 'Un edificio tiene 1 o 2 pisos.', 'attributes.height' => 'La altura va de 2 a 60 m.'])
        ->and($this->rules->check(MapElementKind::CommonArea, ['points' => ($this->box)(200, 0, 30, 30), 'attributes' => ['height' => 1.2]], $this->terrain))->toBe([])
        ->and($this->rules->check(MapElementKind::CommonArea, ['points' => ($this->box)(200, 0, 30, 30), 'attributes' => ['height' => 6]], $this->terrain))->toBe(['attributes.height' => 'Un área común se eleva de 0.1 a 5 m.']);
});

it('MP-10: la fila de cajones cae dentro de su estacionamiento y sus cajones miden de 0.8 a 4 m', function () {
    $row = fn (array $meters, int $count): array => $this->rules->check(MapElementKind::StallRow, ['points' => mapLatLng($meters), 'attributes' => ['count' => $count, 'stall' => 'normal', 'side' => 'left', 'depth' => 5]], $this->terrain, $this->parking);

    expect($row([[105, 5], [130, 5]], 10))->toBe([])
        ->and($row([[95, 5], [130, 5]], 10))->toBe(['points' => 'La fila de cajones se sale de su estacionamiento.'])
        ->and($row([[105, 5], [130, 5]], 0))->toBe(['attributes.count' => 'Una fila lleva de 1 a 200 cajones.'])
        ->and($row([[105, 5], [130, 5]], 50))->toBe(['attributes.count' => 'Cada cajón quedaría de 0.5 m de ancho; debe medir entre 0.8 y 4 m.']);
});

it('MP-10: el fondo de un cajón va de 1 a 6 m', function () {
    $row = fn (float $depth): array => $this->rules->check(MapElementKind::StallRow, ['points' => mapLatLng([[105, 5], [130, 5]]), 'attributes' => ['count' => 10, 'stall' => 'normal', 'side' => 'left', 'depth' => $depth]], $this->terrain, $this->parking);

    foreach ([0, -5, 500, 6.5, 15] as $depth) {
        expect($row($depth))->toBe(['attributes.depth' => 'El fondo de un cajón va de 1 a 6 m.']);
    }

    foreach ([1, 2.2, 5, 6] as $depth) {
        expect($row($depth))->toBe([]);
    }
});

it('da una llave libre y numera la repetida dentro del mismo edificio', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create(['key' => 'Baños']);

    expect($this->rules->freeKey($this->campus->id, MapElementKind::Restroom, $this->building->building_id, 'Baños'))->toBe('Baños#2')
        ->and($this->rules->freeKey($this->campus->id, MapElementKind::Restroom, $this->building->building_id, 'Bodega'))->toBe('Bodega');
});

it('numera con #3 la llave cuando #2 ya está tomada, y un elemento borrado cuenta como tomado', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create(['key' => 'Baños']);
    MapElement::factory()->for($this->campus)->space($this->building)->create(['key' => 'Baños#2']);
    MapElement::factory()->for($this->campus)->space($this->building)->create(['key' => 'Bodega'])->delete();

    expect($this->rules->freeKey($this->campus->id, MapElementKind::Restroom, $this->building->building_id, 'Baños'))->toBe('Baños#3')
        ->and($this->rules->freeKey($this->campus->id, MapElementKind::Storage, $this->building->building_id, 'Bodega'))->toBe('Bodega#2');
});

it('sin edificio, la llave es única entre los elementos del mismo tipo del campus', function () {
    MapElement::factory()->for($this->campus)->walkway()->create(['key' => 'paso']);

    expect($this->rules->freeKey($this->campus->id, MapElementKind::Walkway, null, 'paso'))->toBe('paso#2')
        ->and($this->rules->freeKey($this->campus->id, MapElementKind::Green, null, 'paso'))->toBe('paso')
        ->and($this->rules->freeKey(Campus::factory()->create(['code' => 'C2'])->id, MapElementKind::Walkway, null, 'paso'))->toBe('paso');
});

it('la llave de un edificio es única entre los edificios del campus, no solo dentro del suyo', function () {
    $other = Building::factory()->create(['campus_id' => $this->campus->id]);

    expect($this->rules->freeKey($this->campus->id, MapElementKind::Building, $other->id, $this->building->key))->toBe("{$this->building->key}#2")
        ->and($this->rules->freeKey($this->campus->id, MapElementKind::Building, $other->id, 'Otro'))->toBe('Otro');
});

it('MP-08: una cancha o un estacionamiento dentro de un edificio lleva un piso que el edificio tiene', function () {
    $check = fn (MapElementKind $kind, ?int $floor, ?MapElement $container): array => $this->rules->check($kind, ['points' => ($this->box)(2, 2), 'floor' => $floor], $this->terrain, $container);
    $fault = ['floor' => 'El piso es 1 o 2 y no puede pasar de los pisos del edificio.'];

    expect($check(MapElementKind::Court, 1, $this->building))->toBe([])
        ->and($check(MapElementKind::Court, 2, $this->building))->toBe($fault)
        ->and($check(MapElementKind::Parking, 3, $this->building))->toBe($fault)
        ->and($check(MapElementKind::Parking, null, $this->building))->toBe($fault)
        // Al aire libre no lleva piso.
        ->and($check(MapElementKind::Court, null, null))->toBe([]);
});

it('MP-10: acepta cajones de exactamente 0.8 y 4 m de ancho y rechaza los de 0.79 y 4.01 m', function () {
    $big = MapElement::factory()->for($this->campus)->parking()->create(['key' => 'grande', 'points' => mapLatLng([[100, 0], [300, 0], [300, 50], [100, 50]])]);
    $row = fn (float $length, int $count): array => $this->rules->check(MapElementKind::StallRow, ['points' => mapLatLng([[105, 5], [105 + $length, 5]]), 'attributes' => ['count' => $count]], $this->terrain, $big);

    expect($row(80, 100))->toBe([])
        ->and($row(40, 10))->toBe([])
        ->and($row(79, 100))->toBe(['attributes.count' => 'Cada cajón quedaría de 0.79 m de ancho; debe medir entre 0.8 y 4 m.'])
        ->and($row(40.1, 10))->toBe(['attributes.count' => 'Cada cajón quedaría de 4.01 m de ancho; debe medir entre 0.8 y 4 m.']);
});

it('MP-10: rechaza la fila que cruza la muesca de un estacionamiento cóncavo aunque sus extremos queden dentro', function () {
    $lShape = MapElement::factory()->for($this->campus)->parking()->create(['key' => 'ele', 'points' => mapLatLng([[100, 0], [160, 0], [160, 10], [110, 10], [110, 40], [100, 40]])]);
    $row = fn (array $meters): array => $this->rules->check(MapElementKind::StallRow, ['points' => mapLatLng($meters), 'attributes' => ['count' => 50]], $this->terrain, $lShape);

    expect($row([[105, 35], [155, 5]]))->toBe(['points' => 'La fila de cajones se sale de su estacionamiento.'])
        ->and($row([[105, 5], [155, 5]]))->toBe([]);
});

it('exige exactamente 1 coordenada en una entrada y 2 en una fila de cajones', function () {
    expect($this->rules->check(MapElementKind::Entrance, ['points' => mapLatLng([[20, 28], [20, 29]])], $this->terrain, $this->building))->toBe(['points' => 'Captura exactamente 1 coordenada(s).'])
        ->and($this->rules->check(MapElementKind::StallRow, ['points' => mapLatLng([[105, 5], [110, 5], [115, 5]]), 'attributes' => ['count' => 5]], $this->terrain, $this->parking))->toBe(['points' => 'Captura exactamente 2 coordenada(s).']);
});

it('ensure lanza una ValidationException con los mensajes de check y no lanza si cumple', function () {
    $data = ['points' => ($this->box)(2, 2), 'floor' => 3];

    expect(fn () => $this->rules->ensure(MapElementKind::Office, $data, $this->terrain, $this->building))->toThrow(ValidationException::class);

    try {
        $this->rules->ensure(MapElementKind::Office, $data, $this->terrain, $this->building);
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['floor' => ['El piso es 1 o 2 y no puede pasar de los pisos del edificio.']]);
    }

    $this->rules->ensure(MapElementKind::Office, ['points' => ($this->box)(2, 2), 'floor' => 1], $this->terrain, $this->building);
});

it('normalizeAttributes: un texto numérico pasa a número y un número queda con su tipo', function () {
    expect($this->rules->normalizeAttributes(MapElementKind::Building, ['floors' => '2', 'height' => '7.5']))->toBe(['floors' => 2, 'height' => 7.5])
        ->and($this->rules->normalizeAttributes(MapElementKind::Building, ['height' => 15]))->toBe(['height' => 15])
        ->and($this->rules->normalizeAttributes(MapElementKind::Walkway, ['width' => 2.0]))->toBe(['width' => 2.0])
        ->and($this->rules->normalizeAttributes(MapElementKind::StallRow, ['count' => '12', 'depth' => '5.0']))->toBe(['count' => 12, 'depth' => 5]);
});

it('normalizeAttributes: quita lo vacío y las llaves de otro tipo, y recorta los textos', function () {
    $attributes = ['code' => '  A1 ', 'phone' => null, 'photo' => '  ', 'departments' => [], 'sport' => 'soccer', 'width' => 3];

    expect($this->rules->normalizeAttributes(MapElementKind::Building, $attributes))->toBe(['code' => 'A1'])
        ->and($this->rules->normalizeAttributes(MapElementKind::Classroom, ['description' => 'Aula', 'category' => 'Salones']))->toBe(['description' => 'Aula']);
});

it('normalizeAttributes: estimated acepta booleanos y 1 o 0', function () {
    expect($this->rules->normalizeAttributes(MapElementKind::Entrance, ['estimated' => '1']))->toBe(['estimated' => true])
        ->and($this->rules->normalizeAttributes(MapElementKind::Entrance, ['estimated' => 0]))->toBe(['estimated' => false]);
});

it('normalizeAttributes: rechaza un valor que no se puede leer, sobre su llave', function (MapElementKind $kind, string $key, mixed $value, string $message) {
    expect(fn () => $this->rules->normalizeAttributes($kind, [$key => $value]))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toBe(["attributes.{$key}" => [$message]]));
})->with([
    'departments como texto' => [MapElementKind::Building, 'departments', 'SC', 'Los departamentos se eligen de la lista.'],
    'departments con un no texto' => [MapElementKind::Building, 'departments', ['SC', 5], 'Los departamentos se eligen de la lista.'],
    'category fuera del catálogo' => [MapElementKind::Building, 'category', 'Otra', 'Elige una opción de la lista.'],
    'sport fuera del catálogo' => [MapElementKind::Court, 'sport', 'golf', 'Elige una opción de la lista.'],
    'stall fuera del catálogo' => [MapElementKind::StallRow, 'stall', 'vip', 'Elige una opción de la lista.'],
    'side fuera del catálogo' => [MapElementKind::StallRow, 'side', 'arriba', 'Elige una opción de la lista.'],
    'estimated tal vez' => [MapElementKind::Entrance, 'estimated', 'tal vez', 'Elige una opción de la lista.'],
    'floors dos' => [MapElementKind::Building, 'floors', 'dos', 'Escribe un número.'],
    'floors 1.5' => [MapElementKind::Building, 'floors', '1.5', 'Escribe un número.'],
    'description arreglo' => [MapElementKind::Building, 'description', ['x'], 'Escribe un texto.'],
]);

it('normalizeAttributes: un float entero en floors o count pasa a int', function () {
    expect($this->rules->normalizeAttributes(MapElementKind::Building, ['floors' => 2.0]))->toBe(['floors' => 2])
        ->and($this->rules->normalizeAttributes(MapElementKind::StallRow, ['count' => 10.0]))->toBe(['count' => 10]);
});

it('normalizeAttributes: un float con parte decimal en floors sigue siendo falta', function () {
    expect(fn () => $this->rules->normalizeAttributes(MapElementKind::Building, ['floors' => 2.5]))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toBe(['attributes.floors' => ['Escribe un número.']]));
});

it('MP-14: una jardinera va dentro del terreno, sin el margen de 100 m', function () {
    $check = fn (float $x): array => $this->rules->check(MapElementKind::Planter, ['points' => ($this->box)($x, 0, 5, 5)], $this->terrain);

    expect($check(100))->toBe([])
        ->and($check(297))->toBe(['points' => 'Una jardinera va dentro del terreno y sin encimarse con un edificio.']);  // el terreno llega a x = 300
});

it('MP-14: una jardinera no se encima con un edificio activo', function () {
    $outline = fn (): array => $this->rules->outlinesOf([$this->building]);
    $check = fn (float $x): array => $this->rules->check(MapElementKind::Planter, ['points' => ($this->box)($x, 5, 5, 5)], $this->terrain, null, $outline());

    expect($check(30))->toBe(['points' => 'Una jardinera va dentro del terreno y sin encimarse con un edificio.'])
        ->and($check(50))->toBe([]);
});

it('MP-14: un edificio oculto no estorba a una jardinera', function () {
    $query = app(MapElementQuery::class);
    $data = ['points' => ($this->box)(30, 5, 5, 5)];
    $check = fn (): array => $this->rules->check(MapElementKind::Planter, $data, $this->terrain, null, $query->activeBuildingOutlines($this->campus->id));

    expect($check())->toHaveKey('points');
    $this->building->update(['is_active' => false]);
    expect($check())->toBe([]);
});

it('MP-15: un árbol va dentro del terreno, sin el margen de 100 m', function () {
    $check = fn (float $x): array => $this->rules->check(MapElementKind::Tree, ['points' => mapLatLng([[$x, 0]])], $this->terrain);

    expect($check(100))->toBe([])
        ->and($check(300.4))->toBe([])
        ->and($check(301))->toBe(['points' => 'Un árbol va dentro del terreno.'])
        ->and($this->rules->check(MapElementKind::Tree, ['points' => mapLatLng([[1, 0], [2, 0]])], $this->terrain))->toHaveKey('points')
        ->and(MapElementRules::MAX_TREES)->toBe(1500);
});

it('MP-15: la regla de captura no mira los edificios: un árbol dentro de uno no rompe check', function () {
    expect($this->rules->check(MapElementKind::Tree, ['points' => mapLatLng([[10, 10]])], $this->terrain, null, $this->rules->outlinesOf([$this->building])))->toBe([]);
});
