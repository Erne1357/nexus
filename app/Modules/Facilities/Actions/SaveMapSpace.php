<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\RoomRules;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda un espacio interior del mapa y, si su tipo lleva salón del catálogo (salón o laboratorio), el salón, juntos o
 * ninguno (MP-08, MP-09): es lo que llama el formulario de espacio del editor. Una sola transacción; cada falta de las
 * Actions de adentro sale con su campo. Las del salón se quedan en `room.code`, `room.type` y `room.capacity`, y «ya
 * está en el mapa» es siempre «El salón :code ya está en el mapa.» sobre `room.code`, también cuando la carrera la gana
 * el índice único.
 *
 * - Tipo sin catálogo: `name` es obligatorio en un alta; `room` se ignora y no se toca ningún salón.
 * - Alta con catálogo: busca el salón del campus por clave. Si ya tiene elemento, falla; si existe sin elemento, lo pasa
 *   al edificio del espacio con los datos que lleguen; si no, lo crea. Siempre sin `map_key`: la `key` del espacio
 *   (nace de la clave del salón, dentro del bloqueo del campus en CreateMapElement) se conoce hasta después, y entonces
 *   se escribe `map_key` = `<key del edificio>|<key del espacio>`, que es con lo que el visor las une.
 * - Edición: solo las claves que llegan se escriben (quien llama manda lo que cambió, para no regresar un cambio hecho
 *   en Salones); el `map_key` no cambia, ni el edificio del salón: si Salones lo pasó a otro, ahí se queda. Un espacio
 *   sin salón que pasa a tipo con catálogo recibe su salón como en un alta y conserva su `key`. Un cambio hecho solo al
 *   salón mueve el `updated_at` del elemento, para que otra sesión abierta lo note.
 * - El departamento dueño va en el mismo UpdateRoom/CreateRoom, como en el formulario de Salones; solo escribe si cambia.
 *
 * Quién puede lo decide quien la llama, antes: MapElementPolicy y, por lo que escribe en el catálogo, RoomPolicy.
 */
final class SaveMapSpace
{
    public function __construct(
        private readonly RoomRules $rules,
        private readonly CreateRoom $createRoom,
        private readonly UpdateRoom $updateRoom,
        private readonly CreateMapElement $createElement,
        private readonly UpdateMapElement $updateElement,
        private readonly MapElementQuery $elements,
    ) {}

    /**
     * @param  ?MapElement  $element  null es un alta
     * @param  array{kind: MapElementKind, building_id?: string, floor?: int, name?: ?string, points?: list<array{0: float, 1: float}>,
     *     attributes?: array<string, mixed>, room?: array{code?: string, name?: ?string, type?: string, capacity?: int, department_id?: ?string}}  $data  en un alta `kind`, `building_id`, `floor`, `points` y, según el tipo, `name` o `room` son obligatorios; en una edición, lo que falte se deja como está
     * @param  ?CarbonInterface  $expected  en una edición, el `updated_at` del elemento que quien llama vio (UpdateMapElement)
     *
     * @throws ValidationException sobre `name`, `kind`, `floor`, `points`, `room.code`, `room.type`, `room.capacity`, `updated_at`…
     */
    public function handle(Campus $campus, ?MapElement $element, array $data, ?CarbonInterface $expected = null): MapElement
    {
        return DB::transaction(fn (): MapElement => $element === null ? $this->create($campus, $data) : $this->update($campus, $element, $data, $expected));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(Campus $campus, array $data): MapElement
    {
        /** @var MapElementKind $kind */
        $kind = $data['kind'];
        $values = Arr::only($data, ['building_id', 'floor', 'points', 'attributes']);

        if (! $kind->hasCatalogRoom()) {
            return $this->createElement->handle($campus, $kind, [...$values, 'name' => $this->requiredName($data['name'] ?? null)]);
        }

        $room = $this->catalogRoom($campus, $data['room'] ?? [], $values['building_id'] ?? null);
        $element = $this->guarded(fn (): MapElement => $this->createElement->handle($campus, $kind, [...$values, 'name' => $room->code, 'room_id' => $room->getKey()]), $room->code);

        return $element->setRelation('room', $this->linkMapKey($room, $element));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function update(Campus $campus, MapElement $element, array $data, ?CarbonInterface $expected): MapElement
    {
        $kind = $data['kind'] ?? $element->kind;
        $changes = Arr::only($data, ['kind', 'floor', 'points', 'attributes']);
        $before = $element->updated_at;
        $room = null;
        $linking = false;

        if (! $kind->hasCatalogRoom()) {
            if (array_key_exists('name', $data)) {
                $changes['name'] = $this->requiredName($data['name']);
            }
        } elseif ($element->room_id === null) {
            // Un espacio heredado sin salón que solo cambia otra cosa se guarda sin pedir el salón.
            if (isset($data['room']) || $kind !== $element->kind) {
                $room = $this->catalogRoom($campus, $data['room'] ?? [], $element->building_id);
                $changes['room_id'] = $room->getKey();
                $changes['name'] = $room->code;
                $linking = true;
            }
        } else {
            $room = Room::query()->find($element->room_id)
                ?? throw ValidationException::withMessages(['room.code' => 'El salón de este espacio ya no existe en el catálogo.']);
            $room = $this->forRoom(fn (): Room => $this->updateRoom->handle($room, Arr::only($data['room'] ?? [], ['code', 'name', 'type', 'capacity', 'department_id'])));

            if (isset($data['room']['code'])) {
                $changes['name'] = $room->code;
            }
        }

        $roomChanged = $room?->wasChanged() ?? false;
        $element = $this->guarded(fn (): MapElement => $this->updateElement->handle($element, $changes, $expected), $room?->code ?? '');

        if ($linking) {
            $room = $this->linkMapKey($room, $element);
        } elseif ($roomChanged && $element->updated_at?->equalTo($before)) {
            // Un cambio solo del salón no escribe el elemento: se toca para que otra sesión abierta lo note.
            $element->touch();
        }

        return $room === null ? $element : $element->setRelation('room', $room);
    }

    /**
     * Crea el salón o toma el que existe sin elemento, siempre en el edificio del espacio y sin `map_key`.
     *
     * @param  array<string, mixed>  $data  los datos de `room`
     *
     * @throws ValidationException
     */
    private function catalogRoom(Campus $campus, array $data, ?string $buildingId): Room
    {
        if ($buildingId === null) {
            throw ValidationException::withMessages(['building_id' => 'Elige el edificio.']);
        }

        // Antes de tomar un salón: UpdateRoom lo pasaría al campus de cualquier edificio.
        $this->rules->ensureBuildingBelongsToCampus($campus, $buildingId);

        return $this->forRoom(function () use ($campus, $data, $buildingId): Room {
            $code = $this->rules->normalizeCode($data['code'] ?? '');
            $room = Room::query()->where('campus_id', $campus->getKey())->where('code', $code)->first();

            if ($room !== null && MapElement::query()->where('room_id', $room->getKey())->exists()) {
                throw $this->onMap($code);
            }

            $values = Arr::only($data, ['name', 'type', 'capacity', 'department_id']);

            // Un salón que se toma conserva su nombre y su dueño cuando no llegan.
            if ($room !== null) {
                $values = array_filter($values, fn (mixed $value, string $field): bool => $value !== null || ! in_array($field, ['name', 'department_id'], true), ARRAY_FILTER_USE_BOTH);
            }

            // shortcut: un salón existente que se toma sin `type` o `capacity` conserva los suyos; subir a exigirlos si el formulario los deja vacíos.
            return $room === null
                ? $this->createRoom->handle($campus, [...$values, 'type' => $values['type'] ?? '', 'capacity' => $values['capacity'] ?? 0, 'code' => $code, 'building_id' => $buildingId])
                : $this->updateRoom->handle($room, [...$values, 'building_id' => $buildingId]);
        });
    }

    /**
     * Escribe el `map_key` del salón con la llave que el elemento recibió bajo el bloqueo del campus. Ese lugar del mapa
     * es de un solo salón, contando los borrados (`rooms_map_key_unique`): si otro lo tiene, falla en `room.code`.
     *
     * @throws ValidationException
     */
    private function linkMapKey(Room $room, MapElement $element): Room
    {
        $building = $this->elements->buildingElement($element->building_id);
        $mapKey = "{$building?->key}|{$element->key}";
        $holder = Room::withTrashed()->where('map_key', $mapKey)->whereKeyNot($room->getKey())->first();

        if ($holder !== null) {
            throw ValidationException::withMessages(['room.code' => 'El salón '.($holder->trashed() ? 'borrado ' : '')."{$holder->code} del catálogo ya ocupa este lugar del mapa ({$mapKey}). Hay que liberar ese lugar en el catálogo antes de ligar otro salón a este espacio."]);
        }

        return $this->updateRoom->handle($room, ['map_key' => $mapKey]);
    }

    /**
     * Las faltas del salón salen en su campo del formulario (`room.code`, `room.type`, `room.capacity`).
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T
     */
    private function forRoom(Closure $call): mixed
    {
        try {
            return $call();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(
                fn (array $messages, string $field): array => [in_array($field, ['code', 'type', 'capacity'], true) ? "room.{$field}" : $field => $messages],
            )->all());
        }
    }

    /**
     * El salón que ya está en otro elemento se reporta siempre igual, venga de CreateMapElement o de UpdateMapElement.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T
     */
    private function guarded(Closure $call, string $code): mixed
    {
        try {
            return $call();
        } catch (ValidationException $exception) {
            throw array_key_exists('room_id', $exception->errors()) ? $this->onMap($code) : $exception;
        }
    }

    private function requiredName(?string $name): string
    {
        $name = trim((string) $name);

        return $name !== '' ? $name : throw ValidationException::withMessages(['name' => 'El nombre no puede quedar vacío.']);
    }

    private function onMap(string $code): ValidationException
    {
        return ValidationException::withMessages(['room.code' => "El salón {$code} ya está en el mapa."]);
    }
}
