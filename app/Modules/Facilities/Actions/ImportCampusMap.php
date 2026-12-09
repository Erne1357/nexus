<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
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
 *    (MP-13): ya no crea ni liga nada desde el dataset. Su reporte va en `sync`.
 * 2. Da de alta cada elemento, en el orden de LegacyCampusMap, con CreateMapElement y su llave. Un espacio o una entrada
 *    lleva el edificio de su polígono; un salón o laboratorio, el salón con `map_key` `<polígono>|<llave>`, y sin él se
 *    importa sin liga y su `map_key` va a `unlinked`. Un edificio sin registro en el catálogo no se puede importar: su
 *    llave va a `missing_buildings` y lo que tiene dentro cuenta en `omitted`. Con alguno, la corrida real no importa
 *    nada (el mapa saldría con un hueco); la simulación sigue y los lista.
 * 3. Publica con PublishCampusMap, solo si esta corrida dio de alta algún elemento que no sea un árbol (MP-15: los árboles
 *    se cargan una sola vez por campus y solos no publican) o el campus aún no tiene publicación
 *    viva. Si no, la viva se queda como está y `published` es su hash: una corrida posterior no publica el borrador que
 *    el admin no ha publicado (MP-05).
 *
 * Es idempotente: un elemento que ya existe (campus, tipo, edificio del catálogo y llave; el terreno, campus y tipo) no
 * se toca y cuenta en `skipped`. Todo va en una transacción que con `$dryRun` se revierte; entonces `published` trae el
 * hash que se publicaría. Una falta de las reglas de captura, o cualquier otro fallo, en un elemento aborta todo y dice
 * cuál; igual un borrador que no se puede publicar (MP-12). La excepción son los árboles (MP-15): el que las reglas ya no
 * dejan poner (desde la primera carga un edificio quedó encima o el terreno cambió) no se carga y cuenta en
 * `trees_refused`, y los que no se cargan porque el campus ya tuvo árboles cuentan en `trees_kept`.
 *
 * @phpstan-type Report array{created: array<string, int>, skipped: int, trees_refused: int, trees_kept: int, unlinked: list<string>, missing_buildings: list<string>, omitted: int, published: ?string, sync: array<string, mixed>}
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
     * @return Report `created` por valor de tipo; `skipped`, los que ya existían; `trees_refused`, los árboles del archivo
     *                que MP-15 no deja poner; `trees_kept`, los que no se cargaron porque el campus ya tuvo árboles;
     *                `unlinked`, los `map_key` de salones y
     *                laboratorios sin registro en el catálogo; `missing_buildings`, las llaves de los edificios del mapa sin
     *                registro; `omitted`, los elementos que no se importaron por estar en uno de ellos; `published`, el hash
     *                de la publicación viva al terminar; `sync`, el reporte de SyncCampusMap
     *
     * @throws RuntimeException sin los archivos del mapa, sin el campus, si un elemento rompe las reglas de captura, si
     *                          en una corrida real falta un edificio en el catálogo o si el borrador no se puede publicar
     */
    public function handle(string $campusCode = 'C1', bool $dryRun = false): array
    {
        if (! $this->legacy->exists()) {
            throw new RuntimeException('No están los archivos del mapa en public/ubicatec/geo.');
        }

        $campus = Campus::query()->where('code', $campusCode)->first()
            ?? throw new RuntimeException("No existe el campus {$campusCode}.");

        $report = ['created' => [], 'skipped' => 0, 'trees_refused' => 0, 'trees_kept' => 0, 'unlinked' => [], 'missing_buildings' => [], 'omitted' => 0, 'published' => null, 'sync' => []];

        DB::beginTransaction();

        try {
            $report['sync'] = $this->sync->handle(false, null, $campusCode);
            $this->importElements($campus, $report);

            if (! $dryRun && $report['missing_buildings'] !== []) {
                throw new RuntimeException('Faltan en el catálogo los edificios: '.implode(', ', $report['missing_buildings']).'. No se importó nada.');
            }

            $report['published'] = $this->publishOrKeep($campus, array_diff_key($report['created'], [MapElementKind::Tree->value => 0]) !== []);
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

        // MP-15: los árboles se cargan una sola vez por campus; si ya tuvo (aunque eliminados), son del editor.
        $hadTrees = MapElement::withTrashed()->where('campus_id', $campus->getKey())->where('kind', MapElementKind::Tree)->exists();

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

            if ($item->kind === MapElementKind::Tree && $hadTrees) {
                $report['trees_kept']++;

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

            if (! $this->createElement($campus, $item, $buildingId, $roomId)) {
                $report['trees_refused']++;

                continue;
            }

            $existing[$identity] = true;
            $report['created'][$item->kind->value] = ($report['created'][$item->kind->value] ?? 0) + 1;
        }
    }

    /**
     * @return bool false si es un árbol que las reglas rechazan: ese no se carga y la corrida sigue
     *
     * @throws RuntimeException con cualquier otro fallo, que aborta la corrida
     */
    private function createElement(Campus $campus, MapElementData $item, ?string $buildingId, ?string $roomId): bool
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
            $refused = $exception instanceof ValidationException;

            // Un árbol del archivo es un punto y el terreno ya está: lo único que las reglas le niegan es MP-15 (hoy cae
            // dentro de un edificio activo o fuera del terreno, o el campus llegó a su tope).
            if ($refused && $item->kind === MapElementKind::Tree) {
                return false;
            }

            $reason = $refused ? $this->messages($exception) : $exception->getMessage();

            throw new RuntimeException("{$item->kind->label()} «{$item->key}»: {$reason}", 0, $exception);
        }

        return true;
    }

    /**
     * El hash de la publicación viva al terminar. Publica solo si esta corrida dio de alta algo que no sea un árbol
     * (`$created`; los árboles solos no publican, MP-15) o el campus no tiene publicación viva; si no, deja la viva como
     * está, con lo que el admin lleve sin publicar (MP-05).
     *
     * @throws RuntimeException si el borrador rompe una regla (MP-12), con sus faltas
     */
    private function publishOrKeep(Campus $campus, bool $created): string
    {
        $live = $created ? null : MapPublication::query()->where('campus_id', $campus->getKey())->where('is_live', true)->value('hash');

        if ($live !== null) {
            return $live;
        }

        try {
            return $this->publish->handle($campus)->hash;
        } catch (ValidationException $exception) {
            throw new RuntimeException("El mapa no se puede publicar: {$this->messages($exception)} No se importó nada.", 0, $exception);
        }
    }

    /**
     * Los mensajes de una ValidationException en una línea, para quien corre el comando.
     */
    private function messages(ValidationException $exception): string
    {
        return implode(' ', array_merge(...array_values($exception->errors())));
    }

    private function identity(MapElementKind $kind, ?string $buildingId, string $key): string
    {
        return "{$kind->value}|{$buildingId}|".($kind === MapElementKind::Terrain ? '' : $key);
    }
}
