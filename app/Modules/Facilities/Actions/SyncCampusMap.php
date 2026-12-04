<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Academic\Actions\UpdateDepartmentContact;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Normaliza edificios, salones y departamentos con el mapa del Campus I (tarea 1.24.2). Idempotente: corrida otra
 * vez no cambia nada. Todo lo escribe con las Actions de siempre (bitácora y eventos incluidos), en una transacción.
 *
 * El campus del mapa (`C1`) se normaliza de una de dos formas, según tenga o no edificios en el mapa del editor: al
 * menos un elemento de tipo edificio en `map_elements`, sin borrar y ligado a su edificio del catálogo; uno oculto
 * también cuenta. Un terreno, un andador o cualquier otro elemento suelto no cambia de modo.
 *
 * Sin edificios en el mapa del editor, con el dataset `Database/Seeders/data/campus-map-c1.php`:
 *  a. Cada edificio del mapa se busca por `map_key` y, si no, por clave; se crea o se renombra (clave y nombre del
 *     mapa) y se reactiva.
 *  b. Cada salón del mapa se busca por `map_key`, luego por los alias del SII (clave del SII => `map_key`, solo con
 *     evidencia) y luego por la clave (los números como 105 son la clave del salón en el SII). Si existe se mueve al
 *     edificio del mapa y recibe `map_key` y nombre; se queda con su clave, tipo, capacidad y dueño.
 *  c. Los espacios del mapa sin salón se crean: aula 30 lugares, laboratorio 20, sin dueño (supuesto por confirmar). Los
 *     que el dataset marca `active => false` (cubículos, salas de titulación, cuartos…) nacen inactivos; un salón del SII
 *     que cruza con uno de ellos conserva su estado (supuesto por confirmar, 20 de noviembre de 2026).
 *  d. Un salón del SII sin lugar en el mapa se deja como está, en su edificio y con su dueño (decisión del usuario,
 *     20 de noviembre de 2026).
 *  e. Un edificio de C1 que no es del mapa y se quedó sin salones activos se desactiva (nunca se borra).
 *
 * Con edificios en el mapa del editor manda el editor (MP-13): el mapa ya se administra en la base y el dataset dejó de
 * saber la verdad. Los pasos a–e no corren: del dataset no se crean, renombran ni reactivan edificios o salones, y sus
 * alias no se usan. Queda arreglar lo que deshace una corrida nueva de la migración del SII (el paso `aulas` puede
 * regresar salones a la clave vieja de su edificio). El reporte lleva entonces `follows_editor` en true; esa llave solo
 * existe en este modo.
 *  1. Cada elemento activo con salón (`room_id`), si su edificio tiene elemento, dice el lugar del salón: el edificio
 *     del elemento (`building_id`) y el `map_key` `<key del elemento del edificio>|<key del elemento>`. El salón de un
 *     elemento oculto se deja como está.
 *  2. Antes de asignar un `map_key` se suelta: el salón sin borrar del campus que tiene uno que el mapa le da a otro
 *     salón lo pierde y cuenta en `rooms_unlinked`. Pasa cuando un elemento se liga a otro salón o dos elementos
 *     intercambian los suyos, y sin soltarlo el índice único de `rooms.map_key` no dejaría asignarlo. Si lo tiene un
 *     salón borrado no se puede soltar: el salón al que le toca no se mueve y va a `conflicts`.
 *  3. El salón que no está en su lugar se corrige con UpdateRoom y cuenta en `rooms_moved`; lo que UpdateRoom rechace va
 *     a `conflicts` con la clave del salón.
 *  4. Un edificio es del mapa si tiene su elemento de tipo edificio, aunque esté oculto. Solo se desactiva el que no lo
 *     tiene y se quedó sin salones activos: uno creado en el editor no se desactiva.
 *
 * Campus II (`C2`): los salones del edificio CAMPUSII cuya clave es una letra y números (A2, B9, D3) pasan al edificio
 * de esa letra («Edificio A»), que se crea si falta; los demás se quedan (supuesto por confirmar, decisión D1).
 *
 * Departamentos: la ubicación y el contacto del mapa, con UpdateDepartmentContact; la clave y el nombre del SII no
 * cambian. Los dueños de los salones no se tocan. Campus II y los departamentos van igual en los dos modos; los
 * departamentos salen siempre del dataset.
 *
 * Borrados: un salón borrado que cruza se deja borrado (no se restaura ni se crea otro con su clave) y va a `conflicts`;
 * un edificio borrado sí se restaura, con RestoreBuilding, salvo cuando manda el editor: ahí no se restaura y el salón
 * que tendría que regresar a él va a `conflicts`. Un conflicto de clave (otro salón o edificio ya la tiene) se reporta
 * en `conflicts` y el sync sigue. Los campus salen por parámetro (C1 y C2 por omisión; supuesto por confirmar).
 *
 * Con `$dryRun` hace todo dentro de una transacción que revierte y devuelve el mismo reporte; los eventos
 * `afterCommit` no salen.
 */
final class SyncCampusMap
{
    public const string MAP_PATH = __DIR__.'/../Database/Seeders/data/campus-map-c1.php';

    /** El edificio de Campus II que se reparte por letra (decisión D1). */
    public const string SPLIT_BUILDING = 'CAMPUSII';

    private const array ZERO = [
        'buildings_created' => 0, 'buildings_updated' => 0, 'buildings_deactivated' => 0,
        'rooms_moved' => 0, 'rooms_linked' => 0, 'rooms_unlinked' => 0, 'rooms_created' => 0,
        'c2_buildings_created' => 0, 'c2_rooms_moved' => 0, 'departments_updated' => 0,
    ];

    public function __construct(
        private readonly CreateBuilding $createBuilding,
        private readonly UpdateBuilding $updateBuilding,
        private readonly RestoreBuilding $restoreBuilding,
        private readonly CreateRoom $createRoom,
        private readonly UpdateRoom $updateRoom,
        private readonly UpdateDepartmentContact $updateContact,
    ) {}

    /**
     * `follows_editor` solo viene en el reporte, en true, cuando el campus del mapa siguió al editor (MP-13); con el
     * dataset la llave no existe. `rooms_unlinked` solo se mueve de 0 en ese modo.
     *
     * @param  array<string, mixed>|null  $map  el dataset; por omisión el versionado
     * @param  string  $campusCode  el campus del mapa
     * @param  string|null  $splitCampusCode  el campus cuyo edificio CAMPUSII se reparte por letra; null no lo reparte
     * @return array{buildings_created: int, buildings_updated: int, buildings_deactivated: int, rooms_moved: int, rooms_linked: int, rooms_unlinked: int, rooms_created: int, rooms_unmatched: list<string>, conflicts: list<string>, c2_buildings_created: int, c2_rooms_moved: int, departments_updated: int, follows_editor?: true}
     */
    public function handle(bool $dryRun = false, ?array $map = null, string $campusCode = 'C1', ?string $splitCampusCode = 'C2'): array
    {
        $map ??= require self::MAP_PATH;
        $report = ['rooms_unmatched' => [], 'conflicts' => [], ...self::ZERO];

        DB::beginTransaction();

        try {
            $this->syncMapCampus($map, $campusCode, $report);
            $this->syncSplitCampus($splitCampusCode, $report);
            $this->syncDepartments($map, $report);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $dryRun ? DB::rollBack() : DB::commit();

        return $report;
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  array<string, mixed>  $report
     */
    private function syncMapCampus(array $map, string $campusCode, array &$report): void
    {
        $campus = Campus::query()->where('code', $campusCode)->first();

        if ($campus === null) {
            return;
        }

        $onMap = MapElement::query()->where('campus_id', $campus->getKey())
            ->where('kind', MapElementKind::Building)->whereNotNull('building_id')->pluck('key', 'building_id');

        if ($onMap->isNotEmpty()) {
            $report['follows_editor'] = true;
            $this->returnRooms($campus, $onMap, $report);
            $this->closeCampus($campus, 'id', $onMap->keys()->all(), $report);

            return;
        }

        $buildings = [];

        foreach ($map['buildings'] as $item) {
            $buildings[$item['code']] = $this->upsertBuilding($campus, $item, $report);
        }

        $aliases = [];
        foreach ($map['aliases'] as $siiCode => $key) {
            $aliases[$key][] = $siiCode;
        }

        $byCode = Room::withTrashed()->where('campus_id', $campus->getKey())->get()->keyBy('code');
        $byKey = $byCode->whereNotNull('map_key')->keyBy('map_key');

        foreach ($map['rooms'] as $item) {
            $building = $buildings[$item['building']] ?? null;

            if ($building === null) {
                $report['conflicts'][] = "Salón {$item['code']}: su edificio {$item['building']} no se pudo preparar.";

                continue;
            }

            $room = $byKey->get($item['map_key']);

            foreach ($aliases[$item['map_key']] ?? [] as $siiCode) {
                $room ??= $this->free($byCode->get($siiCode));
            }

            $room ??= $this->free($byCode->get($item['code']));

            try {
                if ($room === null) {
                    $this->createMapRoom($campus, $building, $item, $byCode, $report);
                } elseif ($room->trashed()) {
                    $report['conflicts'][] = "Salón {$room->code}: está borrado y cruza con {$item['map_key']}; se deja borrado.";
                } else {
                    $this->linkRoom($room, $building, $item, $report);
                }
            } catch (ValidationException $exception) {
                $report['conflicts'][] = "Salón {$item['code']}: ".implode(' ', array_merge(...array_values($exception->errors())));
            }
        }

        $this->closeCampus($campus, 'code', array_keys($buildings), $report);
    }

    /**
     * Con el mapa en el editor (MP-13): cada elemento activo con salón, si su edificio tiene elemento, dice el lugar
     * del salón (edificio y `map_key`). Primero se sueltan los `map_key` que tiene otro salón y luego se pone cada salón
     * en su lugar. Un salón borrado se deja borrado y va a `conflicts`.
     *
     * @param  Collection<string, string>  $buildingKeys  la `key` del elemento de cada edificio del catálogo que lo tiene
     * @param  array<string, mixed>  $report
     */
    private function returnRooms(Campus $campus, Collection $buildingKeys, array &$report): void
    {
        $spaces = MapElement::query()->with(['room' => fn ($room) => $room->withTrashed()])
            ->where('campus_id', $campus->getKey())->where('is_active', true)->whereNotNull('room_id')
            ->whereIn('building_id', $buildingKeys->keys())
            ->orderBy('position')->orderBy('id')->get();

        /** @var array<string, array{0: Room, 1: string}> $places el salón y el edificio de cada `map_key` del mapa */
        $places = [];

        foreach ($spaces as $space) {
            $mapKey = "{$buildingKeys[$space->building_id]}|{$space->key}";

            if ($space->room->trashed()) {
                $report['conflicts'][] = "Salón {$space->room->code}: está borrado y cruza con {$mapKey}; se deja borrado.";
            } else {
                $places[$mapKey] = [$space->room, $space->building_id];
            }
        }

        $holders = Room::withTrashed()->where('campus_id', $campus->getKey())->whereIn('map_key', array_keys($places))->orderBy('code')->get();

        foreach ($holders as $holder) {
            $room = $places[$holder->map_key][0];

            if ($holder->is($room)) {
                continue;
            }

            if ($holder->trashed()) {
                $report['conflicts'][] = "Salón {$room->code}: su lugar en el mapa ({$holder->map_key}) lo tiene el salón borrado {$holder->code}; no se movió.";
                unset($places[$holder->map_key]);
            } elseif ($this->updateMapRoom($holder, ['map_key' => null], $report)) {
                $report['rooms_unlinked']++;
            }
        }

        foreach ($places as $mapKey => [$room, $buildingId]) {
            $inPlace = $room->building_id === $buildingId && $room->map_key === $mapKey;

            if (! $inPlace && $this->updateMapRoom($room, ['building_id' => $buildingId, 'map_key' => $mapKey], $report)) {
                $report['rooms_moved']++;
            }
        }
    }

    /**
     * UpdateRoom con el mapa en el editor: lo que rechace va a `conflicts` con la clave del salón, y el sync sigue.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $report
     */
    private function updateMapRoom(Room $room, array $data, array &$report): bool
    {
        try {
            $this->updateRoom->handle($room, $data);

            return true;
        } catch (ValidationException $exception) {
            $report['conflicts'][] = "Salón {$room->code}: ".implode(' ', array_merge(...array_values($exception->errors())));

            return false;
        }
    }

    /**
     * El cierre de los dos modos: desactiva (nunca borra) los edificios activos del campus que no son del mapa y se
     * quedaron sin salones activos, y lista los salones activos sin `map_key`.
     *
     * @param  'code'|'id'  $column  por dónde se reconoce un edificio del mapa: su clave (dataset) o su id (editor)
     * @param  list<string>  $onMap
     * @param  array<string, mixed>  $report
     */
    private function closeCampus(Campus $campus, string $column, array $onMap, array &$report): void
    {
        Building::query()->where('campus_id', $campus->getKey())->where('is_active', true)
            ->whereNotIn($column, $onMap)
            ->whereDoesntHave('rooms', fn ($rooms) => $rooms->where('is_active', true))
            ->get()
            ->each(function (Building $building) use (&$report): void {
                $this->updateBuilding->handle($building, ['is_active' => false]);
                $report['buildings_deactivated']++;
            });

        $report['rooms_unmatched'] = Room::query()->where('campus_id', $campus->getKey())->where('is_active', true)
            ->whereNull('map_key')->orderBy('code')->pluck('code')->all();
    }

    /**
     * Un espacio del mapa sin salón: se crea, salvo que otro salón (de otro punto del mapa, o borrado) ya tenga su clave.
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<string, Room>  $byCode
     * @param  array<string, mixed>  $report
     */
    private function createMapRoom(Campus $campus, Building $building, array $item, $byCode, array &$report): void
    {
        if ($byCode->has($item['code'])) {
            $report['conflicts'][] = "Salón {$item['code']}: la clave ya la tiene otro salón ligado a otro punto del mapa; no se crea {$item['map_key']}.";

            return;
        }

        $created = $this->createRoom->handle($campus, [
            'building_id' => $building->getKey(), 'code' => $item['code'], 'name' => $item['name'], 'map_key' => $item['map_key'],
            'type' => $item['type'], 'capacity' => RoomType::from($item['type']) === RoomType::Laboratorio ? 20 : 30,
        ]);

        if (($item['active'] ?? true) === false) {
            $this->updateRoom->handle($created, ['is_active' => false]);
        }

        $report['rooms_created']++;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $report
     */
    private function linkRoom(Room $room, Building $building, array $item, array &$report): void
    {
        $data = ['building_id' => $building->getKey(), 'map_key' => $item['map_key']];

        if ($item['name'] !== null) {
            $data['name'] = $item['name'];
        }

        $moved = $room->building_id !== $building->getKey();
        $this->updateRoom->handle($room, $data);

        if ($room->wasChanged()) {
            $report[$moved ? 'rooms_moved' : 'rooms_linked']++;
        }
    }

    /**
     * Un salón del SII solo cruza con un espacio si aún no está ligado a otro.
     */
    private function free(?Room $room): ?Room
    {
        return $room !== null && $room->map_key === null ? $room : null;
    }

    /**
     * Se busca por `map_key` y, si no, por la clave de un edificio sin ligar; uno ligado a otro punto del mapa no se
     * reescribe. Un edificio borrado se restaura; si la clave nueva la tiene otro edificio, se reporta y se queda como está.
     *
     * @param  array{map_key: string, code: string, name: string}  $item
     * @param  array<string, mixed>  $report
     */
    private function upsertBuilding(Campus $campus, array $item, array &$report): ?Building
    {
        $scope = fn () => Building::withTrashed()->where('campus_id', $campus->getKey());
        $building = $scope()->where('map_key', $item['map_key'])->first() ?? $scope()->where('code', $item['code'])->first();

        if ($building === null) {
            $report['buildings_created']++;

            return $this->createBuilding->handle($campus, ['code' => $item['code'], 'name' => $item['name'], 'map_key' => $item['map_key']]);
        }

        if ($building->map_key !== null && $building->map_key !== $item['map_key']) {
            $report['conflicts'][] = "Edificio {$item['code']}: la clave la tiene un edificio ligado a otro punto del mapa ({$building->map_key}).";

            return null;
        }

        $restored = $building->trashed();

        if ($restored) {
            $building = $this->restoreBuilding->handle($building);
        }

        try {
            $this->updateBuilding->handle($building, ['code' => $item['code'], 'name' => $item['name'], 'map_key' => $item['map_key'], 'is_active' => true]);
        } catch (ValidationException) {
            $report['conflicts'][] = "Edificio {$item['code']}: la clave ya la tiene otro edificio; {$building->code} no se renombra.";

            return $building;
        }

        if ($restored || $building->wasChanged()) {
            $report['buildings_updated']++;
        }

        return $building;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function syncSplitCampus(?string $campusCode, array &$report): void
    {
        $campus = $campusCode === null ? null : Campus::query()->where('code', $campusCode)->first();
        $source = $campus === null ? null : Building::query()->where('campus_id', $campus->getKey())->where('code', self::SPLIT_BUILDING)->first();

        if ($source === null) {
            return;
        }

        $rooms = Room::query()->where('building_id', $source->getKey())->orderBy('code')->get()
            ->filter(fn (Room $room): bool => preg_match('/^[A-Z]\d+$/', $room->code) === 1);

        foreach ($rooms as $room) {
            $letter = $room->code[0];
            $target = Building::withTrashed()->where('campus_id', $campus->getKey())->where('code', $letter)->first();

            if ($target === null) {
                $target = $this->createBuilding->handle($campus, ['code' => $letter, 'name' => "Edificio {$letter}"]);
                $report['c2_buildings_created']++;
            } elseif ($target->trashed() || ! $target->is_active) {
                $target = $this->restoreBuilding->handle($target);
                $this->updateBuilding->handle($target, ['is_active' => true]);
            }

            $this->updateRoom->handle($room, ['building_id' => $target->getKey()]);
            $report['c2_rooms_moved']++;
        }

        if ($source->is_active && ! $source->rooms()->where('is_active', true)->exists()) {
            $this->updateBuilding->handle($source, ['is_active' => false]);
            $report['buildings_deactivated']++;
        }
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  array<string, mixed>  $report
     */
    private function syncDepartments(array $map, array &$report): void
    {
        foreach ($map['departments'] as $item) {
            $department = Department::query()->where('code', $item['code'])->first();

            if ($department === null) {
                continue;
            }

            $this->updateContact->handle($department, array_diff_key($item, ['code' => 1]));

            if ($department->wasChanged()) {
                $report['departments_updated']++;
            }
        }
    }
}
