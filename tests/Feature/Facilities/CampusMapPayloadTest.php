<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapElementData;

/*
| CampusMapPayload (1.105): el JSON compacto, en metros, que lee el visor del mapa. Aquí se arma desde los archivos de hoy,
| así que los valores esperados son el mapa de hoy: salen de replicar las cuentas de resources/js/ubicatec.
*/

beforeEach(function () {
    $this->builder = app(CampusMapPayload::class);
    $this->payload = $this->builder->build(app(LegacyCampusMap::class)->elements());
});

it('MP-05: la publicación armada desde los archivos actuales trae el mapa de hoy', function () {
    $rivera = collect($this->payload['b'])->firstWhere('k', 'Edificio Rivera Lara');
    $guillot = collect($this->payload['b'])->firstWhere('k', 'Edificio Guillot');

    expect($this->payload['v'])->toBe(2)
        ->and($this->payload['tr'])->toHaveCount(count(json_decode(file_get_contents(public_path('ubicatec/geo/arboles.json')), true)['trees']))
        ->and($this->payload['b'])->toHaveCount(25)
        ->and($this->payload['sp'])->toHaveCount(497)
        ->and($this->payload['g'])->toHaveCount(8)
        ->and($this->payload['gr'])->toHaveCount(5)
        ->and($this->payload['w'])->toHaveCount(384)
        ->and($this->payload['d'])->toHaveCount(44)
        ->and($this->payload['st'])->toBe([])
        ->and($this->payload['pl'])->toBe([])
        ->and($this->payload['t'])->toHaveCount(12)
        ->and($this->payload['t'][0])->toBe([-289.55, -62.9])
        ->and($this->payload['c'])->toBe([22.47, 11.56])
        ->and($this->payload['s'])->toBe([-118.18, -2.96])
        ->and($rivera['p'][0])->toBe([-160.63, -219.75])
        ->and($rivera)->toMatchArray(['n' => 'Edificio Rivera Lara', 'c' => 'RL', 'cat' => 'Salones', 'img' => '/ubicatec/img/rivera_lara.webp'])
        ->and($guillot['p'][0])->toBe([-82.8, -3.04])
        ->and($guillot)->not->toHaveKey('deps');
});

it('conserva lo que el visor necesita de cada espacio, área y entrada', function () {
    $room = collect($this->payload['sp'])->first(fn (array $s): bool => $s['b'] === 'Edificio Rivera Lara' && $s['n'] === '105');
    $stairs = collect($this->payload['sp'])->first(fn (array $s): bool => $s['k'] === 'Escaleras#3');

    expect($room)->toMatchArray(['f' => 1, 't' => 3, 'k' => '105'])
        ->and($room['p'][0])->toBe([-184.51, -166.94])
        ->and($stairs['n'])->toBe('Escaleras')
        ->and(collect($this->payload['g'])->firstWhere('n', 'Cancha de Baseball'))->toMatchArray(['t' => 15, 'sport' => 'baseball'])
        ->and(collect($this->payload['g'])->firstWhere('n', 'Estacionamiento principal'))->not->toHaveKey('sport')
        ->and(collect($this->payload['d'])->where('est', true))->toHaveCount(39)
        ->and($this->payload['w'][0])->toBe(['w' => 4.5, 'p' => [[-276.45, -250.5], [-276.21, -245.82]]]);
});

it('comprimido no pasa del presupuesto del Inicio y su hash solo depende del contenido', function () {
    $json = $this->builder->encode($this->payload);

    // El presupuesto: los 26,064 B de antes de los árboles más unos 5 KB. Hoy mide cerca de 28,600.
    expect(strlen(gzencode($json, 9)))->toBeLessThan(31500)
        ->and($this->builder->hash($json))->toMatch('/^[a-f0-9]{16}$/')
        // Este es el hash del mapa de hoy; solo puede cambiar después de comparar el mapa a ojo (diseño §8, «mapa idéntico»).
        ->and($this->builder->hash($json))->toBe('0d95d9f88274ab12')
        ->and($this->builder->hash($this->builder->encode($this->builder->build(app(LegacyCampusMap::class)->elements()))))->toBe($this->builder->hash($json));
});

it('con ids marca cada elemento para el editor', function () {
    $elements = [new MapElementData(MapElementKind::Terrain, 'terrain', points: [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]], id: 'T1'),
        new MapElementData(MapElementKind::Green, 'green-1', points: [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]], id: 'G1')];
    $elements[] = new MapElementData(MapElementKind::Tree, 'tree-1', points: [[31.72, -106.42]], id: 'R1');
    $payload = $this->builder->build($elements, withIds: true);

    expect($payload['tr'][0])->toHaveKeys(['id', 'p'])->and($payload['tr'][0]['id'])->toBe('R1')->and($payload['tr'][0]['p'])->toHaveCount(2)
        ->and($this->builder->build($elements)['tr'][0])->toHaveCount(2)->not->toHaveKey('p');

    expect($payload['tid'])->toBe('T1')->and($payload['gr'][0]['id'])->toBe('G1')->and($payload['gr'][0]['p'])->toHaveCount(3);
});

it('MP-10: publica las filas de cajones de los estacionamientos activos', function () {
    $campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($campus)->terrain()->create();
    $parking = MapElement::factory()->for($campus)->parking()->create();
    MapElement::factory()->for($campus)->stallRow($parking)->create(['attributes' => ['count' => 10, 'stall' => 'accessible', 'side' => 'both', 'depth' => 5]]);
    $hiddenParking = MapElement::factory()->for($campus)->parking()->hidden()->create(['points' => mapLatLng([[100, 100], [160, 100], [160, 130], [100, 130]])]);
    MapElement::factory()->for($campus)->stallRow($hiddenParking)->create();

    $payload = app(CampusMapPayload::class)->build(app(MapElementQuery::class)->draft($campus->id));

    expect($payload['st'])->toBe([['a' => [105.0, 5.0], 'b' => [130.0, 5.0], 'n' => 10, 't' => 'accessible', 'side' => 'both', 'depth' => 5]]);
});

it('la publicación trae las jardineras en pl', function () {
    $points = [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]];
    $elements = [new MapElementData(MapElementKind::Planter, 'pl-1', points: $points, id: 'P1')];

    expect($this->builder->build($elements)['pl'])->toHaveCount(1)->and($this->builder->build($elements)['pl'][0])->toHaveKey('p')->not->toHaveKey('id')
        ->and($this->builder->build($elements, withIds: true)['pl'][0]['id'])->toBe('P1');
});

it('la publicación trae el área común en g, con su nombre y el código 16 del visor', function () {
    $points = [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]];
    $entry = $this->builder->build([new MapElementData(MapElementKind::CommonArea, 'common-area-1', name: 'Titanic', points: $points)])['g'][0];

    expect($entry['t'])->toBe(16)->and($entry['n'])->toBe('Titanic')->and($entry['p'])->toHaveCount(3)->and($entry)->not->toHaveKey('h');
});

it('el área común elevada lleva su altura en h', function () {
    $points = [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]];
    $entry = $this->builder->build([new MapElementData(MapElementKind::CommonArea, 'common-area-1', name: 'Titanic', points: $points, attributes: ['height' => 1.2])])['g'][0];

    expect($entry['h'])->toBe(1.2);
});
