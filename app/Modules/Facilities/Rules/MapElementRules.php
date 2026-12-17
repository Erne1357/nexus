<?php

namespace App\Modules\Facilities\Rules;

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\MapShape;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Support\Arr;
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
 * - MP-14: una jardinera queda dentro del terreno (0.5 m de tolerancia, sin el margen de MP-11) y no se encima con un edificio activo.
 * - MP-15: un árbol queda dentro del terreno (0.5 m de tolerancia, sin el margen de MP-11); las Actions y la publicación cuidan que no caiga dentro de un edificio.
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
    /** value => etiqueta. Los formularios del editor los listan. */
    public const array CATEGORIES = ['Salones' => 'Salones', 'Departamentos' => 'Departamentos', 'Laboratorios' => 'Laboratorios',
        'Administrativo' => 'Administrativo', 'Servicios' => 'Servicios', 'Deportes' => 'Deportes', 'Comida' => 'Comida'];

    public const array SPORTS = ['soccer' => 'Fútbol', 'american_football' => 'Fútbol americano', 'baseball' => 'Béisbol', 'basketball' => 'Basquetbol', 'volleyball' => 'Voleibol'];

    public const array STALLS = ['normal' => 'Normal', 'accessible' => 'Discapacitados', 'motorcycle' => 'Motos'];

    /** El ancho usual de un cajón por tipo, en metros: con él se propone cuántos caben en una fila dibujada. */
    public const array STALL_WIDTHS = ['normal' => 2.5, 'accessible' => 3.8, 'motorcycle' => 1.2];

    /** Cuántos cajones lleva una fila a lo sumo (MP-10). */
    public const int MAX_STALLS = 200;

    /** El ancho permitido de un cajón, en metros (MP-10). */
    public const float MIN_STALL_WIDTH = 0.8;

    public const float MAX_STALL_WIDTH = 4.0;

    /** El fondo de un cajón, en metros (MP-10); la regla y la pista del formulario leen estos dos. */
    public const float MIN_STALL_DEPTH = 1.0;

    public const float MAX_STALL_DEPTH = 6.0;

    /** El tope de árboles por campus, sin contar los eliminados (MP-15). */
    public const int MAX_TREES = 1500;

    public const array SIDES = ['left' => 'Izquierda', 'right' => 'Derecha', 'both' => 'Ambos'];

    /** El tipo de cada atributo que la publicación lee; `normalizeAttributes` solo deja estos, según el tipo del elemento. */
    private const array ATTRIBUTE_TYPES = [
        'code' => 'text', 'description' => 'text', 'phone' => 'text', 'photo' => 'text', 'synonyms' => 'text',
        'category' => 'category', 'sport' => 'sport', 'stall' => 'stall', 'side' => 'side',
        'floors' => 'integer', 'count' => 'integer', 'height' => 'number', 'width' => 'number', 'depth' => 'number',
        'departments' => 'list', 'estimated' => 'boolean',
    ];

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
     * El piso que llega de fuera: `1` y `'1'` son el entero 1; cualquier otra cosa es 0, que `check` rechaza como piso.
     */
    public function normalizeFloor(mixed $floor): ?int
    {
        if ($floor === null) {
            return null;
        }

        $integer = is_int($floor) || is_string($floor) ? filter_var($floor, FILTER_VALIDATE_INT) : false;

        return $integer === false ? 0 : $integer;
    }

    /**
     * Los atributos de un elemento con sus tipos en orden, o la falta de cada uno que no se puede leer. Quita las llaves
     * que no son de su tipo y las vacías (`null`, `''`, una lista de departamentos vacía): vacío es ausente.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws ValidationException sobre `attributes.<llave>`
     */
    public function normalizeAttributes(MapElementKind $kind, array $attributes): array
    {
        $normalized = [];
        $errors = [];

        foreach (Arr::only($attributes, $this->attributeKeys($kind)) as $key => $value) {
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '' || ($key === 'departments' && $value === [])) {
                continue;
            }

            $result = $this->normalizeAttribute($key, $value);

            if ($result === null) {
                $errors["attributes.{$key}"] = match (self::ATTRIBUTE_TYPES[$key]) {
                    'integer', 'number' => 'Escribe un número.',
                    'text' => 'Escribe un texto.',
                    'list' => 'Los departamentos se eligen de la lista.',
                    default => 'Elige una opción de la lista.',
                };
            } else {
                $normalized[$key] = $result;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * Las llaves de `attributes` que lee la publicación para cada tipo.
     *
     * @return list<string>
     */
    private function attributeKeys(MapElementKind $kind): array
    {
        $texts = ['description', 'synonyms', 'photo'];

        return match (true) {
            $kind === MapElementKind::Building => ['code', 'category', 'floors', 'height', 'description', 'phone', 'synonyms', 'departments', 'photo'],
            $kind === MapElementKind::Court => [...$texts, 'sport'],
            $kind === MapElementKind::Walkway => ['width'],
            $kind === MapElementKind::Entrance => ['estimated'],
            $kind === MapElementKind::StallRow => ['count', 'stall', 'side', 'depth'],
            $kind === MapElementKind::CommonArea => [...$texts, 'height'],
            $kind->isInterior(), $kind === MapElementKind::Parking, $kind === MapElementKind::Green => $texts,
            default => [],
        };
    }

    /**
     * @return mixed el valor en su tipo; null si no se puede leer
     */
    private function normalizeAttribute(string $key, mixed $value): mixed
    {
        $catalog = match ($key) {
            'category' => self::CATEGORIES, 'sport' => self::SPORTS, 'stall' => self::STALLS, 'side' => self::SIDES, default => null,
        };

        return match (self::ATTRIBUTE_TYPES[$key]) {
            'text' => is_string($value) ? $value : null,
            'list' => is_array($value) && array_is_list($value) && array_all($value, fn (mixed $item): bool => is_string($item) && trim($item) !== '') ? $value : null,
            'boolean' => in_array($value, [true, 1, '1'], true) ? true : (in_array($value, [false, 0, '0'], true) ? false : null),
            'integer' => $this->wholeNumber($this->number($value)),
            'number' => $this->number($value),
            default => is_string($value) && array_key_exists($value, $catalog) ? $value : null,
        };
    }

    /**
     * Un entero, o un float sin parte decimal dentro del rango de `int`, como `int`; lo demás, null.
     */
    private function wholeNumber(int|float|null $number): ?int
    {
        return is_float($number) && floor($number) === $number && abs($number) < PHP_INT_MAX ? (int) $number : (is_int($number) ? $number : null);
    }

    /**
     * Un `int` o `float` queda igual; un texto numérico es `int` si no tiene parte decimal y `float` si la tiene.
     */
    private function number(mixed $value): int|float|null
    {
        if (is_string($value) && is_numeric($value)) {
            $float = (float) $value;
            $value = is_finite($float) && floor($float) === $float && abs($float) < PHP_INT_MAX ? (int) $float : $float;
        }

        return (is_int($value) || is_float($value)) && is_finite($value) ? $value : null;
    }

    /**
     * Las faltas de un elemento contra sus reglas, por campo (`points`, `floor`, `attributes.<llave>`). Vacío si cumple.
     *
     * @param  array{points: list<array{0: float, 1: float}>, floor?: ?int, attributes?: array<string, mixed>}  $data
     * @param  ?MapElement  $terrain  el terreno del campus; null solo si $kind es Terrain o aún no existe
     * @param  ?MapElement  $container  el elemento de su edificio (espacios y entradas) o de su estacionamiento (filas)
     * @param  list<list<array{0: float, 1: float}>>  $buildingOutlines  contornos en metros de los edificios activos; solo los lee la jardinera
     * @return array<string, string>
     */
    public function check(MapElementKind $kind, array $data, ?MapElement $terrain, ?MapElement $container = null, array $buildingOutlines = []): array
    {
        $errors = [];
        $attributes = $data['attributes'] ?? [];

        $points = $this->checkPoints($kind, $data['points'], $terrain, $container, $buildingOutlines);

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
            MapElementKind::CommonArea => $this->checkCommonArea($attributes),
            default => [],
        };
    }

    /**
     * @param  array{points: list<array{0: float, 1: float}>, floor?: ?int, attributes?: array<string, mixed>}  $data
     *
     * @throws ValidationException con lo que devuelva check()
     */
    public function ensure(MapElementKind $kind, array $data, ?MapElement $terrain, ?MapElement $container = null, array $buildingOutlines = []): void
    {
        $errors = $this->check($kind, $data, $terrain, $container, $buildingOutlines);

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
    private function checkPoints(MapElementKind $kind, array $latLngs, ?MapElement $terrain, ?MapElement $container, array $buildingOutlines): ?string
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

            if ($kind === MapElementKind::Tree) {
                return $geometry->distanceOutside($outline, $points[0]) <= self::CONTAINER_TOLERANCE + self::EPSILON ? null : 'Un árbol va dentro del terreno.';
            }

            if ($kind === MapElementKind::Planter) {
                return $this->checkPlanter($points, $outline, $buildingOutlines, $geometry);
            }

            foreach ($points as $i => $point) {
                if ($geometry->distanceOutside($outline, $point) > self::TERRAIN_MARGIN + self::EPSILON) {
                    return 'La coordenada '.($i + 1).' queda a más de 100 m del terreno del campus.';
                }
            }
        }

        return $container === null ? null : $this->checkContainer($kind, $points, $this->toMeters($container->points), $geometry);
    }

    /**
     * MP-14. Todo en metros.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @param  list<array{0: float, 1: float}>  $terrain
     * @param  list<list<array{0: float, 1: float}>>  $buildingOutlines
     */
    private function checkPlanter(array $points, array $terrain, array $buildingOutlines, MapGeometry $geometry): ?string
    {
        $inside = array_all($points, fn (array $point): bool => $geometry->distanceOutside($terrain, $point) <= self::CONTAINER_TOLERANCE + self::EPSILON);

        return $inside && ! array_any($buildingOutlines, fn (array $outline): bool => $geometry->polygonsOverlap($points, $outline))
            ? null
            : 'Una jardinera va dentro del terreno y sin encimarse con un edificio.';
    }

    /**
     * Los contornos de esos elementos, en metros (lo que `check` espera en `$buildingOutlines`).
     *
     * @param  iterable<MapElement>  $elements
     * @return list<list<array{0: float, 1: float}>>
     */
    public function outlinesOf(iterable $elements): array
    {
        $outlines = [];

        foreach ($elements as $element) {
            $outlines[] = $this->toMeters($element->points);
        }

        return $outlines;
    }

    /**
     * Si el punto [lat, lng] de un árbol cae dentro de alguno de esos contornos (MP-15).
     *
     * @param  array{0: float, 1: float}  $latLng
     * @param  list<list<array{0: float, 1: float}>>  $buildingOutlines  en metros, como los entrega `outlinesOf`
     */
    public function isInsideBuilding(array $latLng, array $buildingOutlines): bool
    {
        $geometry = new MapGeometry;
        $point = (new MapProjection)->toMeters(...$latLng);

        return array_any($buildingOutlines, fn (array $outline): bool => $geometry->contains($outline, $point));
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

        if (! is_numeric($count) || $count < 1 || $count > self::MAX_STALLS || (int) $count != $count) {
            return ['attributes.count' => 'Una fila lleva de 1 a '.self::MAX_STALLS.' cajones.'];
        }

        $depth = $attributes['depth'] ?? null;

        if ($depth !== null && (! is_numeric($depth) || $depth < self::MIN_STALL_DEPTH || $depth > self::MAX_STALL_DEPTH)) {
            return ['attributes.depth' => 'El fondo de un cajón va de '.self::MIN_STALL_DEPTH.' a '.self::MAX_STALL_DEPTH.' m.'];
        }

        if (count($latLngs) !== 2) {
            return [];
        }

        [$from, $to] = $this->toMeters($latLngs);
        $width = hypot($to[0] - $from[0], $to[1] - $from[1]) / (int) $count;

        if ($width < self::MIN_STALL_WIDTH - self::EPSILON || $width > self::MAX_STALL_WIDTH + self::EPSILON) {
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
     * Un área común puede estar elevada del suelo, como una plataforma (MP-11): su altura, si la tiene, va de 0.1 a 5 m.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, string>
     */
    private function checkCommonArea(array $attributes): array
    {
        $height = $attributes['height'] ?? null;

        return $height !== null && $height !== '' && (! is_numeric($height) || $height < 0.1 || $height > 5)
            ? ['attributes.height' => 'Un área común se eleva de 0.1 a 5 m.']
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
