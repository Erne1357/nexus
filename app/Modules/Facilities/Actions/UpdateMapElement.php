<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\MapElementUpdated;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Cambia un elemento del borrador del mapa, o lo oculta o lo muestra (`is_active`; MP-07: un elemento no se borra):
 * solo las claves que recibe. El campus, el edificio, el estacionamiento y la `key` no cambian después del alta; si
 * llegan, se ignoran. Quién puede lo decide la policy antes de llamarla.
 *
 * - `points` es una lista de pares de números (`MapElementRules::normalizePoints`), como en CreateMapElement.
 * - El terreno del campus no se oculta: sin él no hay contra qué medir ni qué publicar.
 * - `kind` solo cambia entre tipos de espacio, y un espacio con salón del catálogo (`room_id`) solo entre salón y
 *   laboratorio. El mismo tipo no es un cambio.
 * - `attributes` se mezcla llave por llave con lo guardado y pasa por `MapElementRules::normalizeAttributes`; una llave en null o vacía se quita.
 * - Guardarle coordenadas a una entrada estimada la deja de marcar como estimada.
 * - Lo que queda (lo guardado más los cambios) cumple las reglas de MapElementRules contra su terreno y su contenedor
 *   (MP-08, MP-10, MP-11). Cambiar el contorno de un edificio, de un estacionamiento o del terreno no revisa lo de
 *   adentro: eso lo hace publicar. Ocultar no se revisa, para poder sacar del mapa lo que quedó fuera de regla.
 * - MP-15: un árbol que cambia de lugar no queda dentro de un edificio activo.
 * - A un edificio no se le bajan los pisos por debajo del piso de un espacio activo suyo.
 * - El salón nuevo (`room_id`) es del catálogo de este campus y no está en otro elemento.
 *
 * Con `$expected` (el `updated_at` que quien llama vio), si el elemento ya cambió falla sobre `updated_at` y no escribe.
 *
 * En una transacción vuelve a leer el elemento con bloqueo (`lockForUpdate`), así el valor anterior de la bitácora es
 * el confirmado aunque `$element` llegue viejo, y lo deja en `$element`. Si nada cambió, no escribe, no registra ni
 * avisa; si algo cambió, guarda, deja en la bitácora el valor anterior y el nuevo de cada campo y, después del commit,
 * avisa con MapElementUpdated.
 */
final class UpdateMapElement
{
    private const array FIELDS = ['name', 'kind', 'floor', 'room_id', 'points', 'attributes', 'is_active'];

    public function __construct(private readonly MapElementRules $rules, private readonly MapElementQuery $elements) {}

    /**
     * @param  array{name?: ?string, kind?: MapElementKind, floor?: ?int, room_id?: ?string, points?: list<array{0: float, 1: float}>,
     *     attributes?: array<string, mixed>, is_active?: bool}  $data  `attributes` se mezcla con lo guardado; una llave en null se quita
     * @param  ?CarbonInterface  $expected  el `updated_at` que quien llama vio al abrir el elemento; null no revisa
     *
     * @throws ValidationException
     */
    public function handle(MapElement $element, array $data, ?CarbonInterface $expected = null): MapElement
    {
        $data = Arr::only($data, self::FIELDS);

        if (array_key_exists('points', $data)) {
            $data['points'] = $this->rules->normalizePoints($data['points']);
        }

        if (array_key_exists('floor', $data)) {
            $data['floor'] = $this->rules->normalizeFloor($data['floor']);
        }

        return DB::transaction(function () use ($element, $data, $expected): MapElement {
            $element->setRawAttributes($element->newQuery()->lockForUpdate()->findOrFail($element->getKey())->getAttributes(), sync: true);

            // shortcut: `updated_at` llega en segundos; dos cambios dentro del mismo segundo no se distinguen. Subir a un número de versión si hace falta.
            if ($expected !== null && $element->updated_at?->getTimestamp() !== $expected->getTimestamp()) {
                throw ValidationException::withMessages(['updated_at' => 'Alguien más cambió este elemento. Ciérralo y vuelve a abrirlo.']);
            }

            $old = $element->only(self::FIELDS);

            $element->fill($this->merged($element, $data));
            $changed = array_keys($element->getDirty());

            if ($changed === []) {
                return $element->unsetRelations();
            }

            if (in_array('room_id', $changed, true) && $element->room_id !== null) {
                $this->ensureRoom($element);
            }

            // Ocultar siempre se puede: es la salida para un elemento que quedó fuera de su contenedor (MP-07).
            if ($changed !== ['is_active'] || $element->is_active) {
                $this->ensureRules($element, $old);
            }

            try {
                $element->save();
            } catch (UniqueConstraintViolationException) {
                throw $this->roomTaken();
            }

            $action = match (true) {
                $changed !== ['is_active'] => 'Actualizó en el mapa',
                $element->is_active => 'Mostró en el mapa',
                default => 'Ocultó del mapa',
            };

            activity()
                ->performedOn($element)
                ->event(ActivityEvent::Updated)
                ->withChanges([
                    'attributes' => $this->loggable($element->only($changed)),
                    'old' => $this->loggable(Arr::only($old, $changed)),
                ])
                ->log("{$action}: {$element->label}");

            MapElementUpdated::dispatch($element, $changed);

            return $element->unsetRelations();
        });
    }

    /**
     * Lo que se le va a poner al elemento: `$data` con los atributos ya mezclados.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException si oculta el terreno, cambia el tipo de algo que no es un espacio, o saca de salón o laboratorio a un espacio con salón del catálogo
     */
    private function merged(MapElement $element, array $data): array
    {
        if ($element->kind === MapElementKind::Terrain && ($data['is_active'] ?? true) === false) {
            throw ValidationException::withMessages(['is_active' => 'El terreno del campus no se oculta.']);
        }

        if (array_key_exists('kind', $data) && $data['kind'] !== $element->kind) {
            if (! $element->kind->isInterior() || ! $data['kind']->isInterior()) {
                throw ValidationException::withMessages(['kind' => 'El tipo de este elemento no se puede cambiar.']);
            }

            if ($element->room_id !== null && ! $data['kind']->hasCatalogRoom()) {
                throw ValidationException::withMessages(['kind' => 'Este espacio tiene un salón del catálogo. Ocúltalo y crea otro.']);
            }
        }

        if (array_key_exists('attributes', $data)) {
            $data['attributes'] = $this->rules->normalizeAttributes($data['kind'] ?? $element->kind, [...$element->attributes, ...$data['attributes']]);
        }

        $attributes = $data['attributes'] ?? $element->attributes;

        if ($element->kind === MapElementKind::Entrance && array_key_exists('points', $data) && ($attributes['estimated'] ?? false)) {
            $data['attributes'] = [...$attributes, 'estimated' => false];
        }

        return $data;
    }

    /**
     * Las reglas de captura sobre el elemento ya con sus cambios, y la de los pisos de un edificio.
     *
     * @param  array<string, mixed>  $old
     *
     * @throws ValidationException
     */
    private function ensureRules(MapElement $element, array $old): void
    {
        $terrain = $element->kind === MapElementKind::Terrain ? null : $this->elements->terrain($element->campus_id);
        $this->rules->ensure($element->kind, $element->only(['points', 'floor', 'attributes']), $terrain, $this->elements->containerOf($element), $element->kind === MapElementKind::Planter ? $this->elements->activeBuildingOutlines($element->campus_id) : []);

        if ($element->kind === MapElementKind::Tree && $element->isDirty('points') && $this->rules->isInsideBuilding($element->points[0], $this->elements->activeBuildingOutlines($element->campus_id))) {
            throw ValidationException::withMessages(['points' => 'Un árbol no va dentro de un edificio.']);
        }

        $floors = (int) ($element->attributes['floors'] ?? 1);

        if ($element->kind !== MapElementKind::Building || $element->building_id === null || $floors >= (int) ($old['attributes']['floors'] ?? 1)) {
            return;
        }

        $floor = MapElement::query()->where('building_id', $element->building_id)->where('is_active', true)->where('floor', '>', $floors)->min('floor');

        if ($floor !== null) {
            throw ValidationException::withMessages(['attributes.floors' => "Hay espacios activos en el piso {$floor} de este edificio."]);
        }
    }

    /**
     * El salón nuevo del elemento. Su id llega de un formulario: el que no es uuid, no existe, está borrado o es de otro
     * campus es una falta de `room_id`, no un error de la base (ADR-0014).
     *
     * @throws ValidationException si el salón no es del catálogo de este campus o ya está en otro elemento
     */
    private function ensureRoom(MapElement $element): void
    {
        if (KeyLookup::find(Room::query()->where('campus_id', $element->campus_id), $element->room_id) === null) {
            throw ValidationException::withMessages(['room_id' => 'El salón no existe en este campus.']);
        }

        if (MapElement::query()->where('room_id', $element->room_id)->whereKeyNot($element->getKey())->exists()) {
            throw $this->roomTaken();
        }
    }

    /**
     * El error del salón repetido, también para cuando el índice único de la base gana la carrera.
     */
    private function roomTaken(): ValidationException
    {
        return ValidationException::withMessages(['room_id' => 'Ese salón ya está en el mapa.']);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function loggable(array $values): array
    {
        return array_map(fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $values);
    }
}
