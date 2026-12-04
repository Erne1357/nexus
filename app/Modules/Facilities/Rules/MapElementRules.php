<?php

namespace App\Modules\Facilities\Rules;

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\MapShape;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de captura de un elemento del mapa que comparten las Actions que lo guardan (lanzan lo que devuelve `check`)
 * y la publicación (junta los mensajes de todo el borrador). Por eso `check` es una función pura de sus argumentos;
 * `freeKey` es lo único que consulta la base.
 *
 * - Número de puntos según la forma del tipo; un polígono necesita al menos 0.5 m² de área.
 * - MP-11: cada punto queda dentro del terreno del campus o a 100 m o menos; el terreno, a 1.5 km o menos del origen.
 * - MP-08: un espacio queda dentro del contorno de su edificio (0.5 m de tolerancia) y en un piso que el edificio tiene;
 *   igual la cancha o el estacionamiento que tiene edificio.
 * - Una entrada queda a 10 m o menos del contorno de su edificio.
 * - MP-10: una fila de cajones queda dentro de su estacionamiento (0.5 m de tolerancia) y sus cajones miden de 0.8 a 4 m.
 * - Atributos: andador de 0.5 a 20 m de ancho; edificio de 1 o 2 pisos y altura vacía o de 2 a 60 m.
 *
 * `check` espera los puntos ya como pares de números: quien recibe la entrada la pasa primero por `normalizePoints()`.
 *
 * `check` devuelve la primera falta de cada campo, en este orden para `points`: número de puntos, área, terreno,
 * contenedor. Sin contenedor se omiten las reglas del contenedor: quien guarda rechaza el edificio o estacionamiento faltante.
 */
final class MapElementRules
{
    private const float TERRAIN_MARGIN = 100.0;

    private const float TERRAIN_RADIUS = 1500.0;

    private const float CONTAINER_TOLERANCE = 0.5;

    private const float ENTRANCE_REACH = 10.0;

    private const float MIN_AREA = 0.5;

    /** Absorbe el ruido de la ida y vuelta lat/lng a metros: un punto a 100 m exactos cuenta como a 100 m. */
    private const float EPSILON = 1e-6;

    /**
     * Los puntos que llegan de fuera, como pares de float: la forma que esperan `check` y la columna `points`.
     *
     * @return list<array{0: float, 1: float}>
     *
     * @throws ValidationException sobre `points` si no son una lista de pares de números
     */
    public function normalizePoints(mixed $points): array
    {
        $isPair = fn (mixed $point): bool => is_array($point) && array_is_list($point) && count($point) === 2
            && array_all($point, fn (mixed $number): bool => (is_int($number) || is_float($number)) && is_finite($number));

        if (! is_array($points) || ! array_is_list($points) || ! array_all($points, $isPair)) {
            throw ValidationException::withMessages(['points' => 'Las coordenadas no son válidas.']);
        }

        return array_map(fn (array $point): array => [(float) $point[0], (float) $point[1]], $points);
    }

    /**
     * Las faltas de un elemento contra sus reglas, por campo (`points`, `floor`, `attributes.<llave>`). Vacío si cumple.
     *
     * @param  array{points: list<array{0: float, 1: float}>, floor?: ?int, attributes?: array<string, mixed>}  $data
     * @param  ?MapElement  $terrain  el terreno del campus; null solo si $kind es Terrain o aún no existe
     * @param  ?MapElement  $container  el elemento de su edificio (espacios y entradas) o de su estacionamiento (filas)
     * @return array<string, string>
     */
    public function check(MapElementKind $kind, array $data, ?MapElement $terrain, ?MapElement $container = null): array
    {
        $errors = [];
        $attributes = $data['attributes'] ?? [];

        $points = $this->checkPoints($kind, $data['points'], $terrain, $container);

        if ($points !== null) {
            $errors['points'] = $points;
        }

        // Una cancha o un estacionamiento con edificio también es interior y lleva piso.
        $inBuilding = $container !== null && in_array($kind, [MapElementKind::Court, MapElementKind::Parking], true);

        if ($kind->isInterior() || $inBuilding) {
            $floors = $container === null ? 2 : (int) ($container->attributes['floors'] ?? 1);
            $floor = $data['floor'] ?? null;

            if (! is_int($floor) || $floor < 1 || $floor > 2 || $floor > $floors) {
                $errors['floor'] = 'El piso es 1 o 2 y no puede pasar de los pisos del edificio.';
            }
        }

        return $errors + match ($kind) {
            MapElementKind::StallRow => $this->checkStallRow($data['points'], $attributes),
            MapElementKind::Walkway => $this->checkWalkway($attributes),
            MapElementKind::Building => $this->checkBuilding($attributes),
            default => [],
        };
    }

    /**
     * @param  array{points: list<array{0: float, 1: float}>, floor?: ?int, attributes?: array<string, mixed>}  $data
     *
     * @throws ValidationException con lo que devuelva check()
     */
    public function ensure(MapElementKind $kind, array $data, ?MapElement $terrain, ?MapElement $container = null): void
    {
        $errors = $this->check($kind, $data, $terrain, $container);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * La `key` libre para un elemento nuevo: `$base`, o `$base#2`, `#3`… La de un edificio, o la de un elemento sin
     * edificio, es única entre los elementos de su tipo en el campus: la de un edificio es el `id` de su contorno en la
     * publicación y el principio del `map_key` de sus salones, así que dos edificios con el mismo nombre no la comparten.
     * La de lo que está dentro de un edificio es única entre todos los elementos de ese edificio, sea cual sea su tipo.
     * Los borrados cuentan como tomados.
     */
    public function freeKey(string $campusId, MapElementKind $kind, ?string $buildingId, string $base): string
    {
        $taken = MapElement::withTrashed()
            ->where('campus_id', $campusId)
            ->when(
                $kind === MapElementKind::Building || $buildingId === null,
                fn ($query) => $query->where('kind', $kind),
                fn ($query) => $query->where('building_id', $buildingId),
            )
            ->where('key', 'like', addcslashes($base, '%_\\').'%')
            ->pluck('key')
            ->all();

        $key = $base;

        for ($n = 2; in_array($key, $taken, true); $n++) {
            $key = "{$base}#{$n}";
        }

        return $key;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $latLngs
     */
    private function checkPoints(MapElementKind $kind, array $latLngs, ?MapElement $terrain, ?MapElement $container): ?string
    {
        $shape = $kind->shape();
        $count = count($latLngs);

        if ($count < $shape->minPoints() || $count > $shape->maxPoints()) {
            return match ($shape) {
                MapShape::Polygon => 'Un contorno lleva de 3 a 60 esquinas.',
                MapShape::Line => 'Un andador lleva de 2 a 60 puntos.',
                default => "Captura exactamente {$shape->minPoints()} coordenada(s).",
            };
        }

        $geometry = new MapGeometry;
        $points = $this->toMeters($latLngs);

        if ($shape === MapShape::Polygon && $geometry->area($points) < self::MIN_AREA) {
            return 'Las esquinas no forman un contorno: están repetidas o en línea recta.';
        }

        if ($kind === MapElementKind::Terrain) {
            foreach ($points as $i => $point) {
                if (hypot(...$point) > self::TERRAIN_RADIUS) {
                    return 'La esquina '.($i + 1).' queda a más de 1.5 km del origen del campus.';
                }
            }
        } elseif ($terrain === null) {
            return 'Primero captura el terreno del campus.';
        } else {
            $outline = $this->toMeters($terrain->points);

            foreach ($points as $i => $point) {
                if ($geometry->distanceOutside($outline, $point) > self::TERRAIN_MARGIN + self::EPSILON) {
                    return 'La coordenada '.($i + 1).' queda a más de 100 m del terreno del campus.';
                }
            }
        }

        return $container === null ? null : $this->checkContainer($kind, $points, $this->toMeters($container->points), $geometry);
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points  en metros
     * @param  list<array{0: float, 1: float}>  $outline  el contorno del contenedor, en metros
     */
    private function checkContainer(MapElementKind $kind, array $points, array $outline, MapGeometry $geometry): ?string
    {
        if ($kind === MapElementKind::Entrance) {
            return $geometry->distanceToOutline($outline, $points[0]) > self::ENTRANCE_REACH + self::EPSILON
                ? 'La entrada queda a más de 10 m del contorno de su edificio.'
                : null;
        }

        if ($kind === MapElementKind::StallRow) {
            [$from, $to] = $points;
            $steps = max(1, (int) ceil(hypot($to[0] - $from[0], $to[1] - $from[1])));

            // Un punto por metro a lo largo de la fila: un contorno cóncavo puede tener una muesca entre los extremos.
            for ($i = 0; $i <= $steps; $i++) {
                $sample = [$from[0] + ($to[0] - $from[0]) * $i / $steps, $from[1] + ($to[1] - $from[1]) * $i / $steps];

                if ($geometry->distanceOutside($outline, $sample) > self::CONTAINER_TOLERANCE + self::EPSILON) {
                    return 'La fila de cajones se sale de su estacionamiento.';
                }
            }

            return null;
        }

        // Una cancha o estacionamiento con edificio es interior (la «Cancha Principal», el «Parque Vehicular»).
        if (! $kind->isInterior() && $kind !== MapElementKind::Court && $kind !== MapElementKind::Parking) {
            return null;
        }

        foreach ($points as $i => $point) {
            if ($geometry->distanceOutside($outline, $point) > self::CONTAINER_TOLERANCE + self::EPSILON) {
                return 'La esquina '.($i + 1).' queda fuera del contorno del edificio.';
            }
        }

        return null;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $latLngs
     * @param  array<string, mixed>  $attributes
     * @return array<string, string>
     */
    private function checkStallRow(array $latLngs, array $attributes): array
    {
        $count = $attributes['count'] ?? null;

        if (! is_numeric($count) || $count < 1 || $count > 200 || (int) $count != $count) {
            return ['attributes.count' => 'Una fila lleva de 1 a 200 cajones.'];
        }

        if (count($latLngs) !== 2) {
            return [];
        }

        [$from, $to] = $this->toMeters($latLngs);
        $width = hypot($to[0] - $from[0], $to[1] - $from[1]) / (int) $count;

        if ($width < 0.8 - self::EPSILON || $width > 4 + self::EPSILON) {
            $shown = rtrim(rtrim(number_format($width, 2, '.', ''), '0'), '.');

            return ['attributes.count' => "Cada cajón quedaría de {$shown} m de ancho; debe medir entre 0.8 y 4 m."];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string>
     */
    private function checkWalkway(array $attributes): array
    {
        $width = $attributes['width'] ?? null;

        return $width !== null && (! is_numeric($width) || $width < 0.5 || $width > 20)
            ? ['attributes.width' => 'El ancho del andador va de 0.5 a 20 m.']
            : [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string>
     */
    private function checkBuilding(array $attributes): array
    {
        $errors = [];
        $floors = $attributes['floors'] ?? 1;
        $height = $attributes['height'] ?? null;

        if (! in_array($floors, [1, 2], true)) {
            $errors['attributes.floors'] = 'Un edificio tiene 1 o 2 pisos.';
        }

        if ($height !== null && $height !== '' && (! is_numeric($height) || $height < 2 || $height > 60)) {
            $errors['attributes.height'] = 'La altura va de 2 a 60 m.';
        }

        return $errors;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $latLngs
     * @return list<array{0: float, 1: float}>
     */
    private function toMeters(array $latLngs): array
    {
        $projection = new MapProjection;

        return array_map(fn (array $point): array => $projection->toMeters($point[0], $point[1]), $latLngs);
    }
}
