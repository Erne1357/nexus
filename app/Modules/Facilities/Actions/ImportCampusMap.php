<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapElementData;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Carga inicial del mapa (una sola vez): copia el mapa de hoy, que sale de los archivos de `public/ubicatec/geo`
 * (LegacyCampusMap), a los elementos del borrador (`map_elements`), liga cada edificio y cada salón o laboratorio con su
 * registro del catálogo (MP-09) y lo publica (MP-05), de modo que desde entonces el mapa vive en la base y se ve igual.
 *
 * 1. Corre SyncCampusMap, que en la primera corrida crea y liga los edificios y salones del catálogo con su `map_key`.
 *    En una corrida posterior el campus ya tiene sus edificios en el mapa del editor y SyncCampusMap sigue al mapa
 *    (MP-13): ya no crea ni liga nada desde el dataset.
 * 2. Da de alta cada elemento, en el orden de LegacyCampusMap, con CreateMapElement y su llave. Un espacio o una entrada
 *    lleva el edificio de su polígono; un salón o laboratorio, el salón con `map_key` `<polígono>|<llave>`, y sin él se
 *    importa sin liga y su `map_key` va a `unlinked`. Un edificio sin registro en el catálogo no se puede importar: se
 *    omite con todo lo que tiene dentro y su llave va a `missing_buildings`.
 * 3. Publica con PublishCampusMap.
 *
 * Es idempotente: un elemento que ya existe (campus, tipo, edificio del catálogo y llave; el terreno, campus y tipo) no
 * se toca y cuenta en `skipped`. Todo va en una transacción que con `$dryRun` se revierte; entonces `published` trae el
 * hash que se publicaría. Una falta de las reglas de captura, o cualquier otro fallo, en un elemento aborta todo y dice
 * cuál.
 *
 * @phpstan-type Report array{created: array<string, int>, skipped: int, unlinked: list<string>, missing_buildings: list<string>, omitted: int, published: ?string}
 */
final class ImportCampusMap
{
    public function __construct(
        private readonly LegacyCampusMap $legacy,
        private readonly SyncCampusMap $sync,
        private readonly CreateMapElement $create,
        private readonly PublishCampusMap $publish,
    ) {}

    /**
     * @return Report `created` por valor de tipo; `skipped`, los que ya existían; `unlinked`, los `map_key` de salones y
     *                laboratorios sin registro en el catálogo; `missing_buildings`, las llaves de los edificios del mapa sin
     *                registro; `omitted`, los elementos que no se importaron por estar en uno de ellos; `published`, el hash
     *
     * @throws RuntimeException sin los archivos del mapa, sin el campus o si un elemento rompe las reglas de captura
     */
    public function handle(string $campusCode = 'C1', bool $dryRun = false): array
    {
        if (! $this->legacy->exists()) {
            throw new RuntimeException('No están los archivos del mapa en public/ubicatec/geo.');
        }

        $campus = Campus::query()->where('code', $campusCode)->first()
            ?? throw new RuntimeException("No existe el campus {$campusCode}.");

        $report = ['created' => [], 'skipped' => 0, 'unlinked' => [], 'missing_buildings' => [], 'omitted' => 0, 'published' => null];

        DB::beginTransaction();

        try {
            $this->sync->handle(false, null, $campusCode);
            $this->importElements($campus, $report);
            $report['published'] = $this->publish->handle($campus)->hash;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $dryRun ? DB::rollBack() : DB::commit();

        return $report;
    }

    /**
     * @param  Report  $report
     */
    private function importElements(Campus $campus, array &$report): void
    {
        $buildings = Building::query()->where('campus_id', $campus->getKey())->whereNotNull('map_key')->pluck('id', 'map_key');
        $rooms = Room::query()->where('campus_id', $campus->getKey())->whereNotNull('map_key')->pluck('id', 'map_key');
        $existing = MapElement::withTrashed()->where('campus_id', $campus->getKey())->get()
            ->mapWithKeys(fn (MapElement $element): array => [$this->identity($element->kind, $element->building_id, $element->key) => true])->all();

        foreach ($this->legacy->elements() as $item) {
            $isBuilding = $item->kind === MapElementKind::Building;
            $buildingId = $buildings[$isBuilding ? $item->key : $item->buildingKey] ?? null;

            if (($isBuilding || $item->buildingKey !== null) && $buildingId === null) {
                $isBuilding ? $report['missing_buildings'][] = $item->key : $report['omitted']++;

                continue;
            }

            $identity = $this->identity($item->kind, $buildingId, $item->key);

            if (isset($existing[$identity])) {
                $report['skipped']++;

                continue;
            }

            $roomId = null;

            if (in_array($item->kind, [MapElementKind::Classroom, MapElementKind::Laboratory], true)) {
                $mapKey = "{$item->buildingKey}|{$item->key}";
                $roomId = $rooms[$mapKey] ?? null;

                if ($roomId === null) {
                    $report['unlinked'][] = $mapKey;
                }
            }

            $this->createElement($campus, $item, $buildingId, $roomId);
            $existing[$identity] = true;
            $report['created'][$item->kind->value] = ($report['created'][$item->kind->value] ?? 0) + 1;
        }
    }

    private function createElement(Campus $campus, MapElementData $item, ?string $buildingId, ?string $roomId): void
    {
        try {
            $this->create->handle($campus, $item->kind, [
                'name' => $item->name,
                'key' => $item->key,
                'building_id' => $buildingId,
                'floor' => $item->floor,
                'room_id' => $roomId,
                'points' => $item->points,
                'attributes' => array_filter($item->attributes, fn (mixed $value): bool => $value !== null && $value !== []),
            ]);
        } catch (Throwable $exception) {
            $reason = $exception instanceof ValidationException ? implode(' ', array_merge(...array_values($exception->errors()))) : $exception->getMessage();

            throw new RuntimeException("{$item->kind->label()} «{$item->key}»: {$reason}", 0, $exception);
        }
    }

    private function identity(MapElementKind $kind, ?string $buildingId, string $key): string
    {
        return "{$kind->value}|{$buildingId}|".($kind === MapElementKind::Terrain ? '' : $key);
    }
}
