<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\DataOperations\MapElementState;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| `facilities.map_element` (paquetes de datos, ADR-0042): un elemento del mapa queda como dice el archivo, se da de alta
| si falta, o se elimina u oculta con «borrar», siempre con las Actions del mapa y la bitácora a nombre de quien aplica.
| Claves ficticias.
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    $this->campus = Campus::factory()->create(['code' => 'C9']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building(Building::factory()->create(['campus_id' => $this->campus->id, 'code' => 'AL', 'name' => 'Alberca']))->create(['key' => 'Alberca']);
    $this->door = MapElement::factory()->entrance($this->building)->create(['key' => 'door-1', 'name' => 'Acceso estimado']);
});

/** @param list<array{0: float, 1: float}> $meters */
function mapPoints(array $meters): array
{
    return array_map(fn (array $m): string => vsprintf('%.7F, %.7F', app(MapProjection::class)->toLatLng(...$m)), $meters);
}

function mapElementApply(array $fields): OperationOutcome
{
    return app(MapElementState::class)->prepare(['campus' => 'C9', ...$fields])->apply(test()->actor);
}

it('mueve un edificio y su entrada, con la bitácora a nombre de quien aplica, y repetirlo no cambia nada', function () {
    $building = ['clave' => 'Alberca', 'clase' => 'building', 'edificio' => 'AL', 'nombre' => 'Alberca', 'puntos' => mapPoints([[2, 0], [42, 0], [42, 20], [2, 20]])];
    $door = ['clave' => 'door-1', 'clase' => 'entrance', 'edificio' => 'AL', 'puntos' => mapPoints([[22, 0]])];

    expect(mapElementApply($building))->changed->toBeTrue()->line->toBe('Edificio Alberca: cambia puntos')
        ->and(mapElementApply($door)->changed)->toBeTrue()
        ->and(round($this->building->fresh()->points[0][1], 7))->toBe(round(app(MapProjection::class)->toLatLng(2, 0)[1], 7))
        ->and(Activity::query()->where('subject_id', $this->door->id)->latest('id')->first()->causer_id)->toBe($this->actor->id)
        ->and(mapElementApply($building)->changed)->toBeFalse()
        ->and(mapElementApply($door)->changed)->toBeFalse();
});

it('un edificio sin nombre propio que llega con el de su catálogo, o el terreno con el de su tipo, no cambia', function () {
    $this->building->update(['name' => null]);
    $terrain = MapElement::query()->where('kind', MapElementKind::Terrain)->sole();

    expect(mapElementApply(['clave' => 'Alberca', 'clase' => 'building', 'edificio' => 'AL', 'nombre' => 'Alberca', 'puntos' => array_map(fn (array $p): string => sprintf('%.15F, %.15F', ...$p), $this->building->points)])->changed)->toBeFalse()
        ->and(mapElementApply(['clave' => 'terrain', 'clase' => 'terrain', 'nombre' => 'Terreno del campus', 'puntos' => array_map(fn (array $p): string => sprintf('%.15F, %.15F', ...$p), $terrain->points)])->changed)->toBeFalse();
});

it('da de alta un edificio con su catálogo y, en una operación posterior, su entrada estimada', function () {
    mapElementApply(['clave' => null, 'clase' => 'building', 'edificio' => 'E', 'nombre' => 'Edificio E', 'puntos' => mapPoints([[60, 0], [80, 0], [80, 10], [60, 10]])]);
    mapElementApply(['clave' => 'door-2', 'clase' => 'entrance', 'nombre' => 'Acceso estimado', 'edificio' => 'E', 'puntos' => mapPoints([[70, 0]]), 'atributos' => ['estimated' => true]]);

    $building = Building::query()->where('code', 'E')->sole();
    $door = MapElement::query()->where('key', 'door-2')->sole();

    expect($building->name)->toBe('Edificio E')
        ->and(MapElement::query()->where('building_id', $building->id)->where('kind', MapElementKind::Building)->exists())->toBeTrue()
        ->and([$door->building_id, $door->attributes['estimated']])->toBe([$building->id, true])
        ->and(mapElementApply(['clave' => null, 'clase' => 'building', 'edificio' => 'E', 'nombre' => 'Edificio E', 'puntos' => mapPoints([[60, 0], [80, 0], [80, 10], [60, 10]])])->changed)->toBeFalse();
});

it('da de alta un área común y una cancha de voleibol con su deporte', function () {
    mapElementApply(['clave' => 'Titanic', 'clase' => 'common_area', 'nombre' => 'Titanic', 'puntos' => mapPoints([[0, 40], [20, 40], [20, 50], [0, 50]])]);
    mapElementApply(['clave' => 'Voleibol', 'clase' => 'court', 'nombre' => 'Canchas de Volleyball', 'puntos' => mapPoints([[0, 60], [16, 60], [16, 68], [0, 68]]), 'atributos' => ['sport' => 'volleyball']]);

    $height = ['clave' => 'Titanic', 'clase' => 'common_area', 'puntos' => mapPoints([[0, 40], [20, 40], [20, 50], [0, 50]]), 'atributos' => ['height' => '1']];

    expect(mapElementApply($height)->changed)->toBeTrue()
        ->and(mapElementApply($height)->changed)->toBeFalse()
        ->and(MapElement::query()->where('key', 'Titanic')->sole()->attributes['height'])->toEqual(1)
        ->and(MapElement::query()->where('key', 'Titanic')->sole()->kind)->toBe(MapElementKind::CommonArea)
        ->and(MapElement::query()->where('key', 'Voleibol')->sole()->attributes['sport'])->toBe('volleyball');
});

it('con «borrar» elimina una entrada, oculta un edificio y no hace nada con lo que ya no está', function () {
    expect(mapElementApply(['clave' => 'door-1', 'clase' => 'entrance', 'edificio' => 'AL', 'borrar' => true])->changed)->toBeTrue()
        ->and(MapElement::query()->find($this->door->id))->toBeNull()
        ->and(mapElementApply(['clave' => 'door-1', 'clase' => 'entrance', 'edificio' => 'AL', 'borrar' => true])->changed)->toBeFalse()
        ->and(mapElementApply(['clave' => 'Alberca', 'clase' => 'building', 'edificio' => 'AL', 'borrar' => true])->line)->toBe('Edificio Alberca se oculta del mapa')
        ->and($this->building->fresh()->is_active)->toBeFalse();
});

it('rechaza un edificio que no existe, un tipo distinto, un par mal escrito y un salón nuevo', function (array $fields, string $message) {
    expect(fn () => mapElementApply($fields))->toThrow(InvalidDataPackage::class, $message);
})->with([
    'edificio' => [['clave' => 'door-9', 'clase' => 'entrance', 'edificio' => 'ZZ', 'puntos' => ['31.7, -106.4']], 'no existe el edificio ZZ en C9'],
    'tipo' => [['clave' => 'door-1', 'clase' => 'storage', 'edificio' => 'AL', 'puntos' => ['31.7, -106.4']], '«door-1» es Entrada, no Bodega'],
    'par' => [['clave' => 'door-1', 'clase' => 'entrance', 'edificio' => 'AL', 'puntos' => ['31.7 -106.4']], '«31.7 -106.4» no es un par'],
    'salón' => [['clave' => '105', 'clase' => 'classroom', 'edificio' => 'AL', 'piso' => '1', 'puntos' => ['31.7, -106.4']], 'un salón o laboratorio nuevo se da de alta en el editor'],
]);

it('una regla del mapa que bloquea se propaga (MP-08: la entrada a más de 10 m de su edificio)', function () {
    expect(fn () => mapElementApply(['clave' => 'door-1', 'clase' => 'entrance', 'edificio' => 'AL', 'puntos' => mapPoints([[20, -40]])]))
        ->toThrow(ValidationException::class);
});
