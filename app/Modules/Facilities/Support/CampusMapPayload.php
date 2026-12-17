<?php

namespace App\Modules\Facilities\Support;

use App\Modules\Facilities\Enums\MapElementKind;

/**
 * La publicación del mapa del campus: un solo JSON compacto que lee el visor, con todos los puntos ya en metros [x, z] y
 * redondeados a centímetros. Solo depende de los elementos que recibe; le da igual que salgan de los archivos de hoy o de
 * la base.
 *
 * El centro y el punto de partida son el `Hc` de `resources/js/ubicatec/app.js` y el `START` de
 * `resources/js/ubicatec/data.js`: se calculan con los puntos sin redondear y se redondean al final.
 */
final class CampusMapPayload
{
    public const int VERSION = 2;

    public function __construct(private readonly MapProjection $projection, private readonly MapGeometry $geometry) {}

    /**
     * @param  iterable<MapElementData>  $elements  en el orden en que deben salir
     * @param  bool  $withIds  agrega `id` a cada elemento (solo el borrador del editor)
     * @return array<string, mixed>
     */
    public function build(iterable $elements, bool $withIds = false): array
    {
        $payload = ['v' => self::VERSION, 't' => [], 'c' => [0, 0], 's' => [0, 0], 'b' => [], 'sp' => [], 'g' => [], 'gr' => [], 'w' => [], 'd' => [], 'st' => [], 'pl' => [], 'tr' => []];
        $hullPoints = [];
        $start = null;

        foreach ($elements as $element) {
            $meters = array_map(fn (array $point): array => $this->projection->toMeters(...$point), $element->points);
            $points = array_map($this->rounded(...), $meters);
            $list = match ($element->kind) {
                MapElementKind::Terrain => 't',
                MapElementKind::Building => 'b',
                MapElementKind::Green => 'gr',
                MapElementKind::Walkway => 'w',
                MapElementKind::Entrance => 'd',
                MapElementKind::StallRow => 'st',
                MapElementKind::Planter => 'pl',
                MapElementKind::Tree => 'tr',
                default => $element->buildingKey !== null && $element->floor !== null ? 'sp' : 'g',
            };

            if ($list === 't') {
                $payload['t'] = $points;

                if ($withIds) {
                    $payload['tid'] = $element->id;
                }

                continue;
            }

            if ($list === 'b' || $list === 'g') {
                array_push($hullPoints, ...$meters);
            }

            if ($list === 'g' && $start === null && $element->kind === MapElementKind::Parking && mb_stripos((string) $element->name, 'principal') !== false) {
                $start = $this->geometry->centroid($meters);
            }

            $entry = $this->entry($list, $element, $points);
            $payload[$list][] = match (true) {
                $withIds => ['id' => $element->id, ...$entry],
                $list === 'tr' => $points[0],
                $list === 'gr' => $points,
                default => $entry,
            };
        }

        $hull = $this->geometry->convexHull($hullPoints);

        if ($hull !== []) {
            $payload['c'] = $this->rounded([array_sum(array_column($hull, 0)) / count($hull), array_sum(array_column($hull, 1)) / count($hull)]);
        }

        if ($start !== null) {
            $payload['s'] = $this->rounded($start);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function encode(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Los 16 primeros caracteres del sha256 del JSON: la versión que va en la dirección de la publicación.
     */
    public function hash(string $json): string
    {
        return substr(hash('sha256', $json), 0, 16);
    }

    /**
     * El objeto de un elemento en su lista de la publicación, sin `id`.
     *
     * @param  list<array{0: float, 1: float}>  $points  en metros, ya redondeados
     * @return array<string, mixed>
     */
    private function entry(string $list, MapElementData $element, array $points): array
    {
        $attributes = $element->attributes;

        return match ($list) {
            'b' => [
                'k' => $element->key,
                'n' => $element->name ?? $element->key,
                'c' => $attributes['code'] ?? null,
                'cat' => $attributes['category'] ?? null,
                'fl' => $attributes['floors'] ?? null,
                'p' => $points,
                ...$this->present([
                    'h' => $attributes['height'] ?? null,
                    'desc' => $attributes['description'] ?? null,
                    'img' => $attributes['photo'] ?? null,
                    'tel' => $attributes['phone'] ?? null,
                    'syn' => $attributes['synonyms'] ?? null,
                    'deps' => $attributes['departments'] ?? null,
                ]),
            ],
            'sp' => [
                'b' => $element->buildingKey,
                'f' => $element->floor,
                't' => $element->kind->legacyCode(),
                'k' => $element->key,
                'n' => $element->name,
                'p' => $points,
                ...$this->present([
                    'desc' => $attributes['description'] ?? null,
                    'img' => $attributes['photo'] ?? null,
                    'syn' => $attributes['synonyms'] ?? null,
                ]),
            ],
            'g' => [
                't' => $element->kind->legacyCode(),
                'n' => $element->name,
                'p' => $points,
                ...$this->present([
                    'sport' => $element->kind === MapElementKind::Court ? $attributes['sport'] ?? null : null,
                    'h' => $element->kind === MapElementKind::CommonArea ? $attributes['height'] ?? null : null,
                ]),
            ],
            'gr', 'pl' => ['p' => $points],
            'tr' => ['p' => $points[0]],
            'w' => ['w' => $attributes['width'] ?? null, 'p' => $points],
            'd' => [
                'b' => $element->buildingKey,
                'c' => $points[0],
                'n' => $element->name,
                ...$this->present(['est' => ($attributes['estimated'] ?? false) ?: null]),
            ],
            'st' => [
                'a' => $points[0],
                'b' => $points[1],
                'n' => $attributes['count'] ?? null,
                't' => $attributes['stall'] ?? null,
                'side' => $attributes['side'] ?? null,
                'depth' => $attributes['depth'] ?? null,
            ],
        };
    }

    /**
     * Las llaves opcionales que sí traen valor: fuera las nulas y las listas vacías.
     *
     * @param  array<string, mixed>  $optional
     * @return array<string, mixed>
     */
    private function present(array $optional): array
    {
        return array_filter($optional, fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @param  array{0: float, 1: float}  $point
     * @return array{0: float, 1: float}
     */
    private function rounded(array $point): array
    {
        return [round($point[0], 2), round($point[1], 2)];
    }
}
