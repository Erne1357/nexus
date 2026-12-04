<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\MapElementCreated;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Da de alta un elemento en el borrador del mapa de un campus: el contorno de un edificio, un espacio, un andador, una
 * entrada, una fila de cajones… Con UpdateMapElement es la única puerta por la que se escribe un elemento: la usan los
 * formularios del editor y la carga inicial. Las reglas de cada tipo son las de MapElementRules (MP-08, MP-10, MP-11);
 * aquí va lo que es igual para todos, y cada falta es una ValidationException sobre su campo:
 *
 * - `points` es una lista de pares de números; se guardan como float.
 * - El lugar que pide el tipo: un espacio lleva edificio y piso; una entrada, edificio; una fila de cajones,
 *   estacionamiento. Una cancha o un estacionamiento llevan edificio y piso (son interiores) o ninguno de los dos.
 * - El edificio (`building_id`, el del catálogo) ya tiene su elemento en el mapa de este campus, y el estacionamiento
 *   (`parent_id`) es un elemento de este campus: la base no liga a ninguno de los dos con el campus.
 * - Un terreno por campus, un elemento por edificio del catálogo y uno por salón.
 *
 * La `key` sale de `key`, de `name` o, sin ninguno, del valor del tipo más un consecutivo (`walkway-385`), siempre por
 * `MapElementRules::freeKey`; la del terreno es `terrain`. Nace activo y al final del orden del campus (`position`). Un
 * atributo en null no se guarda.
 *
 * En una transacción revisa, escribe y deja bitácora; si otra sesión gana la carrera de un repetido, el índice único
 * de la base responde con el mismo error. Después del commit avisa con MapElementCreated. Quién puede lo decide la
 * policy antes de llamarla.
 */
final class CreateMapElement
{
    private const array LOGGED = ['campus_id', 'kind', 'key', 'name', 'building_id', 'floor', 'room_id', 'parent_id', 'points', 'attributes', 'position', 'is_active'];

    public function __construct(private readonly MapElementRules $rules, private readonly MapElementQuery $elements) {}

    /**
     * @param  array{name?: ?string, key?: string, building_id?: ?string, floor?: ?int, room_id?: ?string, parent_id?: ?string,
     *     points: list<array{0: float, 1: float}>, attributes?: array<string, mixed>}  $data
     *
     * @throws ValidationException
     */
    public function handle(Campus $campus, MapElementKind $kind, array $data): MapElement
    {
        $values = [
            'campus_id' => $campus->getKey(),
            'kind' => $kind,
            'name' => $data['name'] ?? null,
            'building_id' => $data['building_id'] ?? null,
            'floor' => $data['floor'] ?? null,
            'room_id' => $data['room_id'] ?? null,
            // Solo una fila de cajones tiene estacionamiento.
            'parent_id' => $kind === MapElementKind::StallRow ? ($data['parent_id'] ?? null) : null,
            'points' => $this->points($data['points'] ?? null),
            'attributes' => array_filter($data['attributes'] ?? [], fn (mixed $value): bool => $value !== null),
            'is_active' => true,
        ];

        $this->ensurePlaced($kind, $values);

        return DB::transaction(function () use ($campus, $kind, $data, $values): MapElement {
            $this->ensureNotTaken($kind, $values);

            $terrain = $kind === MapElementKind::Terrain ? null : $this->elements->terrain($campus->getKey());
            $this->rules->ensure($kind, $values, $terrain, $this->container($kind, $values));

            try {
                $element = MapElement::create([
                    ...$values,
                    'key' => $this->key($kind, $values, $data),
                    'position' => (int) MapElement::withTrashed()->where('campus_id', $campus->getKey())->max('position') + 1,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                throw $this->taken(match ($exception->index) {
                    'map_elements_terrain_unique' => 'kind',
                    'map_elements_building_unique' => 'building_id',
                    default => 'room_id',
                });
            }

            activity()
                ->performedOn($element)
                ->event(ActivityEvent::Created)
                ->withChanges(['attributes' => array_filter([...$element->only(self::LOGGED), 'kind' => $kind->value], fn (mixed $value): bool => $value !== null)])
                ->log("Dio de alta en el mapa: {$kind->label()} ".($element->name ?? $element->key));

            MapElementCreated::dispatch($element);

            return $element;
        });
    }

    /**
     * Los puntos como pares de float, que es como los esperan las reglas.
     *
     * @return list<array{0: float, 1: float}>
     *
     * @throws ValidationException si no son una lista de pares de números
     */
    private function points(mixed $points): array
    {
        $isPair = fn (mixed $point): bool => is_array($point) && array_is_list($point) && count($point) === 2
            && array_all($point, fn (mixed $number): bool => (is_int($number) || is_float($number)) && is_finite($number));

        if (! is_array($points) || ! array_is_list($points) || ! array_all($points, $isPair)) {
            throw ValidationException::withMessages(['points' => 'Las coordenadas no son válidas.']);
        }

        return array_map(fn (array $point): array => [(float) $point[0], (float) $point[1]], $points);
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException sobre cada campo de lugar que el tipo pide y falta
     */
    private function ensurePlaced(MapElementKind $kind, array $values): void
    {
        // Una cancha o un estacionamiento es interior en cuanto trae edificio o piso, y entonces lleva los dos.
        $maybeInterior = in_array($kind, [MapElementKind::Court, MapElementKind::Parking], true);
        $needsBuilding = $kind->isInterior() || $kind === MapElementKind::Entrance || ($maybeInterior && $values['floor'] !== null);
        $needsFloor = $kind->isInterior() || ($maybeInterior && $values['building_id'] !== null);

        $missing = array_filter([
            'building_id' => $needsBuilding && $values['building_id'] === null ? 'Elige el edificio.' : null,
            'floor' => $needsFloor && $values['floor'] === null ? 'Elige el piso.' : null,
            'parent_id' => $kind === MapElementKind::StallRow && $values['parent_id'] === null ? 'Elige el estacionamiento.' : null,
        ]);

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException si el campus ya tiene terreno, o el edificio o el salón ya están en el mapa
     */
    private function ensureNotTaken(MapElementKind $kind, array $values): void
    {
        $field = match (true) {
            $kind === MapElementKind::Terrain && MapElement::query()->where('campus_id', $values['campus_id'])->where('kind', $kind)->exists() => 'kind',
            $kind === MapElementKind::Building && $values['building_id'] !== null && $this->elements->buildingElement($values['building_id']) !== null => 'building_id',
            $values['room_id'] !== null && MapElement::query()->where('room_id', $values['room_id'])->exists() => 'room_id',
            default => null,
        };

        if ($field !== null) {
            throw $this->taken($field);
        }
    }

    /**
     * El error de cada índice único parcial de `map_elements`, por el campo que lo rompe; también para cuando la base gana la carrera.
     */
    private function taken(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => match ($field) {
            'kind' => 'Este campus ya tiene terreno.',
            'building_id' => 'Ese edificio ya está en el mapa.',
            default => 'Ese salón ya está en el mapa.',
        }]);
    }

    /**
     * El contenedor contra el que las reglas revisan el elemento nuevo (MapElementQuery::containerOf, que pide uno ya guardado).
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException si el estacionamiento o el edificio no están en el mapa de este campus
     */
    private function container(MapElementKind $kind, array $values): ?MapElement
    {
        if ($kind === MapElementKind::StallRow) {
            return KeyLookup::find(MapElement::query()->where('campus_id', $values['campus_id'])->where('kind', MapElementKind::Parking), $values['parent_id'])
                ?? throw ValidationException::withMessages(['parent_id' => 'El estacionamiento no está en el mapa de este campus.']);
        }

        if ($kind === MapElementKind::Building || $values['building_id'] === null) {
            return null;
        }

        $building = $this->elements->buildingElement($values['building_id']);

        return $building?->campus_id === $values['campus_id']
            ? $building
            : throw ValidationException::withMessages(['building_id' => 'El edificio no está en el mapa de este campus.']);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $data
     */
    private function key(MapElementKind $kind, array $values, array $data): string
    {
        if ($kind === MapElementKind::Terrain) {
            return 'terrain';
        }

        $base = array_find([$data['key'] ?? null, $values['name']], fn (?string $value): bool => $value !== null && $value !== '')
            ?? $kind->value.'-'.(MapElement::withTrashed()->where('campus_id', $values['campus_id'])->where('kind', $kind)->count() + 1);

        return $this->rules->freeKey($values['campus_id'], $kind, $values['building_id'], $base);
    }
}
