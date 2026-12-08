<?php

namespace App\Modules\Facilities\Support;

use App\Modules\Facilities\Enums\MapElementKind;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * El mapa del Campus I como está hoy en archivos: los cinco de `public/ubicatec/geo` (piso0, piso1, piso2, accesos y arboles) y
 * el de datos de edificios y espacios. Los lee una vez en el servidor y los entrega como elementos del mapa.
 *
 * Hace, operación por operación, lo que `load()` de `resources/js/ubicatec/data.js` hace en el navegador; el terreno es el
 * `hullOut` de `resources/js/ubicatec/app.js`. Un polígono sin giro conserva sus coordenadas del archivo tal cual.
 */
final class LegacyCampusMap
{
    private const array GEO_FILES = ['piso0.json', 'piso1.json', 'piso2.json', 'accesos.json', 'arboles.json'];

    private const string INFO_FILE = __DIR__.'/../Database/Seeders/data/campus-map-c1-info.php';

    private const string PHOTOS = '/ubicatec/img/';

    /** Metros que el terreno sobresale de la envolvente de edificios y áreas. */
    private const float TERRAIN_MARGIN = 18.0;

    private readonly string $geoPath;

    public function __construct(
        private readonly MapProjection $projection,
        private readonly MapGeometry $geometry,
        ?string $geoPath = null,
    ) {
        $this->geoPath = $geoPath ?? public_path('ubicatec/geo');
    }

    /**
     * Si están los cuatro archivos de la geometría y el de datos.
     */
    public function exists(): bool
    {
        return array_all($this->files(), fn (string $file): bool => is_file($file));
    }

    /**
     * Cambia cuando cambia alguno de esos archivos (tamaño y fecha): sirve de llave de caché. Exige que existan.
     */
    public function signature(): string
    {
        return hash('xxh128', implode('|', array_map(
            fn (string $file): string => filesize($file).':'.filemtime($file),
            $this->files(),
        )));
    }

    /**
     * @return list<MapElementData> en este orden: terreno, edificios, áreas, espacios (piso 1 y luego 2), áreas verdes,
     *                              andadores, entradas, árboles
     */
    public function elements(): array
    {
        $info = require self::INFO_FILE;
        $access = $this->read('accesos.json');
        $outlines = [];
        $grounds = [];

        foreach ($this->polygons('piso0.json') as $polygon) {
            if ($polygon['kind'] === 0) {
                $outlines[$polygon['name']] = $polygon['points'];
            } else {
                $grounds[] = $polygon;
            }
        }

        $buildingKeys = array_combine(array_map($this->normalize(...), array_keys($outlines)), array_keys($outlines));
        $turns = [];

        foreach ($info['rotations'] as $name => $degrees) {
            $key = $buildingKeys[$this->normalize($name)] ?? null;

            if ($key !== null) {
                $turns[$key] = [$this->geometry->centroid($this->toMeters($outlines[$key])), $degrees];
            }
        }

        $floors = [];
        $repeats = [];
        $spaces = [];

        foreach ([1, 2] as $floor) {
            foreach ($this->polygons("piso{$floor}.json") as $polygon) {
                $building = $buildingKeys[$this->normalize($polygon['building'])] ?? null;

                if ($building === null) {
                    continue;
                }

                $name = $polygon['name'];
                $repeat = $repeats[$building][$name] = ($repeats[$building][$name] ?? 0) + 1;
                $key = $repeat > 1 ? "{$name}#{$repeat}" : $name;
                $attributes = $info['spaces'][$name] ?? [];
                $photo = $info['office_photos']["{$building}|{$key}"] ?? $attributes['photo'] ?? null;
                $floors[$building] = $floor;

                $spaces[] = new MapElementData(
                    kind: MapElementKind::fromLegacyCode($polygon['kind']),
                    key: $key,
                    name: $name,
                    buildingKey: $building,
                    floor: $floor,
                    points: isset($turns[$building])
                        ? $this->toLatLng($this->turn($this->toMeters($polygon['points']), $turns[$building]))
                        : $polygon['points'],
                    attributes: $photo === null ? $attributes : [...$attributes, 'photo' => self::PHOTOS.$photo],
                );
            }
        }

        $buildings = [];
        $hullPoints = [];

        foreach ($outlines as $name => $points) {
            $meters = $this->turn($this->toMeters($points), $turns[$name] ?? null);
            $data = $info['buildings'][$name]
                ?? ['code' => mb_strtoupper(mb_substr($name, 0, 2)), 'category' => 'Servicios', 'departments' => []];
            $photo = $data['photo'] ?? null;

            $buildings[] = new MapElementData(
                kind: MapElementKind::Building,
                key: $name,
                name: $data['name'] ?? null,
                points: isset($turns[$name]) ? $this->toLatLng($meters) : $points,
                attributes: [
                    ...Arr::except($data, 'name'),
                    'photo' => $photo === null ? null : self::PHOTOS.$photo,
                    'floors' => $floors[$name] ?? 1,
                ],
            );
            array_push($hullPoints, ...$meters);
        }

        $areas = [];

        foreach ($grounds as $polygon) {
            $kind = MapElementKind::fromLegacyCode($polygon['kind']);

            $areas[] = new MapElementData(
                kind: $kind,
                key: $polygon['name'],
                name: $polygon['name'],
                points: $polygon['points'],
                attributes: $kind === MapElementKind::Court ? ['sport' => $this->sport($polygon['name'])] : [],
            );
            array_push($hullPoints, ...$this->toMeters($polygon['points']));
        }

        $terrain = new MapElementData(
            kind: MapElementKind::Terrain,
            key: 'terrain',
            points: $this->toLatLng($this->geometry->offset($this->geometry->convexHull($hullPoints), -self::TERRAIN_MARGIN)),
        );

        $greens = array_map(fn (array $points, int $i): MapElementData => new MapElementData(
            kind: MapElementKind::Green,
            key: 'green-'.($i + 1),
            points: $this->toLatLng($points),
        ), $access['greens'], array_keys($access['greens']));

        $walks = array_map(fn (array $walk, int $i): MapElementData => new MapElementData(
            kind: MapElementKind::Walkway,
            key: 'walk-'.($i + 1),
            points: $this->toLatLng($walk['p']),
            attributes: ['width' => $walk['w']],
        ), $access['walks'], array_keys($access['walks']));

        $doors = array_map(fn (array $door, int $i): MapElementData => new MapElementData(
            kind: MapElementKind::Entrance,
            key: 'door-'.($i + 1),
            name: $door['name'],
            buildingKey: $door['b'],
            points: $this->toLatLng($this->turn([$door['c']], $turns[$door['b']] ?? null)),
            attributes: ['estimated' => ! $door['declared']],
        ), $access['doors'], array_keys($access['doors']));

        $treeFile = $this->read('arboles.json')['trees'];
        $trees = array_map(fn (array $tree, int $i): MapElementData => new MapElementData(
            kind: MapElementKind::Tree,
            key: 'tree-'.($i + 1),
            points: $this->toLatLng([$tree]),
        ), $treeFile, array_keys($treeFile));

        return [$terrain, ...$buildings, ...$areas, ...$spaces, ...$greens, ...$walks, ...$doors, ...$trees];
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return [...array_map(fn (string $file): string => "{$this->geoPath}/{$file}", self::GEO_FILES), self::INFO_FILE];
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $file): array
    {
        return json_decode((string) file_get_contents("{$this->geoPath}/{$file}"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Los polígonos de un archivo de piso, con sus puntos en [lat, lng]. El anillo de GeoJSON viene en [lng, lat] y repite
     * el primer punto al final.
     *
     * @return list<array{kind: int, name: string, building: string, points: list<array{0: float, 1: float}>}>
     */
    private function polygons(string $file): array
    {
        return array_map(fn (array $feature): array => [
            'kind' => $feature['properties']['kind'],
            'name' => $feature['properties']['name'],
            'building' => $feature['properties']['building'] ?? '',
            'points' => array_map(
                fn (array $point): array => [$point[1], $point[0]],
                array_slice($feature['geometry']['coordinates'][0], 0, -1),
            ),
        ], $this->features($this->read($file)));
    }

    /**
     * Las figuras de una colección de GeoJSON, con las colecciones anidadas aplanadas (`flat` de data.js).
     *
     * @param  array<string, mixed>  $collection
     * @return list<array<string, mixed>>
     */
    private function features(array $collection): array
    {
        return array_merge(...array_map(
            fn (array $feature): array => ($feature['type'] ?? null) === 'FeatureCollection' ? $this->features($feature) : [$feature],
            $collection['features'] ?? [],
        ));
    }

    /**
     * Gira puntos en metros con su edificio (`ROT_FIX` de data.js); sin giro salen como entraron.
     *
     * @param  list<array{0: float, 1: float}>  $meters
     * @param  array{0: array{0: float, 1: float}, 1: float}|null  $turn  centro del edificio antes de girar y grados
     * @return list<array{0: float, 1: float}>
     */
    private function turn(array $meters, ?array $turn): array
    {
        return $turn === null
            ? $meters
            : array_map(fn (array $point): array => $this->geometry->rotate($point, ...$turn), $meters);
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points  pares [lat, lng]
     * @return list<array{0: float, 1: float}> puntos [x, z] en metros
     */
    private function toMeters(array $points): array
    {
        return array_map(fn (array $point): array => $this->projection->toMeters(...$point), $points);
    }

    /**
     * @param  list<array{0: float, 1: float}>  $meters  puntos [x, z] en metros
     * @return list<array{0: float, 1: float}> pares [lat, lng]
     */
    private function toLatLng(array $meters): array
    {
        return array_map(fn (array $point): array => $this->projection->toLatLng(...$point), $meters);
    }

    /**
     * El deporte de una cancha, por su nombre.
     */
    private function sport(string $name): string
    {
        $name = $this->normalize($name);

        return match (true) {
            str_contains($name, 'basquet') => 'basketball',
            str_contains($name, 'americano') => 'american_football',
            str_contains($name, 'baseball') => 'baseball',
            default => 'soccer',
        };
    }

    /**
     * Sin acentos ni mayúsculas, para comparar nombres (`norm` de data.js).
     */
    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
