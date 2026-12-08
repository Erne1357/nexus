<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\MapElementCreated;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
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
 * - `points` es una lista de pares de números (`MapElementRules::normalizePoints`); se guardan como float.
 * - El lugar que pide el tipo: un espacio lleva edificio y piso; una entrada, edificio; una fila de cajones,
 *   estacionamiento. Una cancha o un estacionamiento llevan edificio y piso (son interiores) o ninguno de los dos.
 * - El edificio (`building_id`) y el salón (`room_id`) son del catálogo de este campus.
 * - El edificio de un espacio, una entrada o un área interior ya tiene su elemento en el mapa de este campus, y el
 *   estacionamiento (`parent_id`) es un elemento de este campus: la base no liga a ninguno de los dos con el campus.
 * - Un terreno por campus, un elemento por edificio del catálogo y uno por salón.
 * - MP-15: un árbol no va dentro de un edificio activo, y el campus tiene a lo sumo 1,500.
 *
 * La `key` sale de `key`, de `name` o, sin ninguno, del valor del tipo más un consecutivo (`walkway-385`), siempre por
 * `MapElementRules::freeKey` y nunca con `|`, que se cambia por `/`; la del terreno es `terrain`. Nace activo y al final
 * del orden del campus (`position`). Los atributos pasan por `MapElementRules::normalizeAttributes`: los de otro tipo y los vacíos no se guardan.
 *
 * En una transacción bloquea el campus (un alta a la vez por campus, para que dos no tomen la misma posición ni la
 * misma llave), revisa, escribe y deja bitácora; si otra sesión gana la carrera de un repetido, el índice único de la
 * base responde con el mismo error. Después del commit avisa con MapElementCreated. Quién puede lo decide la policy
 * antes de llamarla.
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
            'floor' => $this->rules->normalizeFloor($data['floor'] ?? null),
            'room_id' => $data['room_id'] ?? null,
            // Solo una fila de cajones tiene estacionamiento.
            'parent_id' => $kind === MapElementKind::StallRow ? ($data['parent_id'] ?? null) : null,
            'points' => $this->rules->normalizePoints($data['points'] ?? null),
            'attributes' => $this->rules->normalizeAttributes($kind, $data['attributes'] ?? []),
            'is_active' => true,
        ];

        $this->ensurePlaced($kind, $values);

        return DB::transaction(function () use ($campus, $kind, $data, $values): MapElement {
            // Un alta a la vez por campus: dos a la vez leerían la misma posición y la misma llave libre. FOR NO KEY
            // UPDATE no detiene a quien inserta una fila que apunta al campus (su llave foránea pide FOR KEY SHARE).
            Campus::withTrashed()->lock('for no key update')->find($campus->getKey());

            $this->ensureInCatalog($values);
            $this->ensureNotTaken($kind, $values);

            $terrain = $kind === MapElementKind::Terrain ? null : $this->elements->terrain($campus->getKey());
            $this->rules->ensure($kind, $values, $terrain, $this->container($kind, $values), $kind === MapElementKind::Planter ? $this->elements->activeBuildingOutlines($campus->getKey()) : []);

            if ($kind === MapElementKind::Tree) {
                $this->ensureTree($values);
            }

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
                ->log("Dio de alta en el mapa: {$element->label}");

            MapElementCreated::dispatch($element);

            return $element;
        });
    }

    /**
     * Los ids llegan de un formulario: el que no es uuid, no existe, está borrado o es de otro campus es una falta de
     * su campo, no un error de la base (ADR-0014).
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException si el edificio o el salón no son del catálogo de este campus
     */
    private function ensureInCatalog(array $values): void
    {
        $missing = array_filter([
            'building_id' => $values['building_id'] !== null && KeyLookup::find(Building::query()->where('campus_id', $values['campus_id']), $values['building_id']) === null ? 'El edificio no existe en este campus.' : null,
            'room_id' => $values['room_id'] !== null && KeyLookup::find(Room::query()->where('campus_id', $values['campus_id']), $values['room_id']) === null ? 'El salón no existe en este campus.' : null,
        ]);

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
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
     * MP-15: un árbol nuevo no cae dentro de un edificio activo y el campus no pasa del tope.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException sobre `points`
     */
    private function ensureTree(array $values): void
    {
        if ($this->rules->isInsideBuilding($values['points'][0], $this->elements->activeBuildingOutlines($values['campus_id']))) {
            throw ValidationException::withMessages(['points' => 'Un árbol no va dentro de un edificio.']);
        }

        if (MapElement::query()->where('campus_id', $values['campus_id'])->where('kind', MapElementKind::Tree)->count() >= MapElementRules::MAX_TREES) {
            throw ValidationException::withMessages(['points' => 'El campus ya tiene '.number_format(MapElementRules::MAX_TREES).' árboles.']);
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
            $parking = KeyLookup::find(MapElement::query()->where('campus_id', $values['campus_id'])->where('kind', MapElementKind::Parking), $values['parent_id'])
                ?? throw ValidationException::withMessages(['parent_id' => 'El estacionamiento no está en el mapa de este campus.']);

            return $parking->building_id === null
                ? $parking
                : throw ValidationException::withMessages(['parent_id' => 'Una fila de cajones va en un estacionamiento de afuera.']);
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

        // El `map_key` de un salón es `<llave del edificio>|<llave del espacio>` y se parte en el primer `|`.
        return $this->rules->freeKey($values['campus_id'], $kind, $values['building_id'], str_replace('|', '/', $base));
    }
}
