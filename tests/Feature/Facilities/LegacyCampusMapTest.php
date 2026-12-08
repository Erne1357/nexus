<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapElementData;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Support\Facades\File;

/*
| LegacyCampusMap (1.105): los cinco archivos de public/ubicatec/geo y el de datos, leídos una vez en el servidor como
| elementos del mapa. Los valores esperados salen de replicar `load()` de resources/js/ubicatec/data.js: son el mapa de hoy.
*/

beforeEach(function () {
    $this->elements = collect(app(LegacyCampusMap::class)->elements());
    $this->byKind = fn (MapElementKind $kind) => $this->elements->where('kind', $kind)->values();
    $this->named = fn (string $key, ?string $building = null) => $this->elements->first(fn (MapElementData $e): bool => $e->key === $key && $e->buildingKey === $building);
});

it('entrega todo lo que hoy dibuja el mapa', function () {
    expect(($this->byKind)(MapElementKind::Terrain))->toHaveCount(1)
        ->and(($this->byKind)(MapElementKind::Building))->toHaveCount(25)
        ->and($this->elements->filter(fn (MapElementData $e): bool => $e->floor !== null))->toHaveCount(497)
        ->and($this->elements->filter(fn (MapElementData $e): bool => in_array($e->kind, [MapElementKind::Parking, MapElementKind::Court], true) && $e->buildingKey === null))->toHaveCount(8)
        ->and(($this->byKind)(MapElementKind::Green))->toHaveCount(5)
        ->and(($this->byKind)(MapElementKind::Walkway))->toHaveCount(384)
        ->and(($this->byKind)(MapElementKind::Entrance))->toHaveCount(44)
        ->and(($this->byKind)(MapElementKind::Tree))->toHaveCount(count(json_decode(file_get_contents(public_path('ubicatec/geo/arboles.json')), true)['trees']))
        ->and($this->elements->first()->kind)->toBe(MapElementKind::Terrain);
});

it('numera las llaves repetidas dentro de un edificio y conserva el nombre crudo', function () {
    expect($this->elements->filter(fn (MapElementData $e): bool => str_contains($e->key, '#')))->toHaveCount(60)
        ->and(($this->named)('Escaleras#3', 'Gimnasio')->name)->toBe('Escaleras')
        ->and(($this->named)('105', 'Edificio Rivera Lara')->kind)->toBe(MapElementKind::Classroom);
});

it('deja las coordenadas donde hoy las calcula el visor', function () {
    expect(mapMeters(($this->named)('Edificio Rivera Lara'))[0])->toBe([-160.63, -219.75])
        ->and(($this->named)('Edificio Rivera Lara')->points)->toHaveCount(8)
        ->and(mapMeters(($this->named)('105', 'Edificio Rivera Lara'))[0])->toBe([-184.51, -166.94])
        ->and(mapMeters(($this->byKind)(MapElementKind::Walkway)[0]))->toBe([[-276.45, -250.5], [-276.21, -245.82]])
        ->and(($this->byKind)(MapElementKind::Walkway)[0]->attributes['width'])->toBe(4.5);
});

it('gira Guillot con sus entradas, como el ROT_FIX del visor', function () {
    $door = ($this->byKind)(MapElementKind::Entrance)->first(fn (MapElementData $e): bool => $e->buildingKey === 'Edificio Guillot');

    expect(mapMeters(($this->named)('Edificio Guillot'))[0])->toBe([-82.8, -3.04])
        ->and(mapMeters($door))->toBe([[-96.1, -45.67]])
        ->and($door->attributes['estimated'])->toBeFalse();
});

it('arma el terreno como la envolvente más 18 m', function () {
    $terrain = mapMeters($this->elements->first());

    expect($terrain)->toHaveCount(12)
        ->and($terrain[0])->toBe([-289.55, -62.9])
        ->and($terrain[11])->toBe([-62.22, 252.51]);
});

it('resuelve una sola vez el deporte, los pisos, las fotos y las entradas estimadas', function () {
    $sports = ($this->byKind)(MapElementKind::Court)->whereNull('buildingKey')->mapWithKeys(fn (MapElementData $e): array => [$e->key => $e->attributes['sport']]);

    expect($sports->all())->toBe([
        'Cancha de Futbol' => 'soccer', 'Cancha de Futbol Americano/Futbol Rapido' => 'american_football', 'Cancha de Baseball' => 'baseball',
        'Canchas de basquetball' => 'basketball', 'Canchas de Basquetball' => 'basketball',
    ])
        ->and(($this->byKind)(MapElementKind::Building)->filter(fn (MapElementData $e): bool => $e->attributes['floors'] === 2))->toHaveCount(12)
        ->and(($this->byKind)(MapElementKind::Entrance)->filter(fn (MapElementData $e): bool => $e->attributes['estimated']))->toHaveCount(39)
        ->and(($this->named)('Edificio Rivera Lara')->attributes['photo'])->toBe('/ubicatec/img/rivera_lara.webp')
        ->and(($this->named)('Departamento Economico Administrativo', 'Edificio Rivera Lara')->attributes['photo'])->toBe('/ubicatec/img/eco-admin.webp')
        ->and(($this->named)('Cancha Principal', 'Gimnasio')->attributes)->not->toHaveKey('sport');
});

it('sabe si están sus archivos y cambia de firma cuando cambia alguno', function () {
    $geo = sys_get_temp_dir().'/'.uniqid('nexus-geo-', true);
    File::copyDirectory(public_path('ubicatec/geo'), $geo);
    $map = new LegacyCampusMap(new MapProjection, new MapGeometry, $geo);
    [$existed, $signature] = [$map->exists(), $map->signature()];

    File::append("{$geo}/accesos.json", ' ');
    $changed = $map->signature();
    File::deleteDirectory($geo);

    expect($existed)->toBeTrue()
        ->and($changed)->not->toBe($signature)
        ->and($map->exists())->toBeFalse();
});
