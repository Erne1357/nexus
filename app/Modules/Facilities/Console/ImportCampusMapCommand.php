<?php

namespace App\Modules\Facilities\Console;

use App\Modules\Facilities\Actions\ImportCampusMap;
use App\Modules\Facilities\Enums\MapElementKind;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Corre ImportCampusMap (carga inicial del mapa) e imprime el resumen y, debajo, lo que hizo la normalización del
 * catálogo (SyncCampusMap): sus cuentas que no quedaron en cero y sus conflictos. `--dry-run` hace todo y revierte.
 *
 *     docker compose exec app php artisan facilities:import-campus-map --dry-run --no-interaction
 */
final class ImportCampusMapCommand extends Command
{
    protected $signature = 'facilities:import-campus-map {campus=C1} {--dry-run : Calcula el resumen sin escribir}';

    protected $description = 'Carga el mapa actual del campus a sus elementos, los liga con el catálogo y lo publica';

    /** Las cuentas del reporte de SyncCampusMap, con el nombre que les da facilities:sync-campus-map. */
    private const array SYNC_COUNTERS = [
        'buildings_created' => 'Edificios creados',
        'buildings_updated' => 'Edificios renombrados o reactivados',
        'buildings_deactivated' => 'Edificios desactivados',
        'rooms_moved' => 'Salones movidos al edificio del mapa',
        'rooms_linked' => 'Salones ligados al mapa sin moverlos',
        'rooms_unlinked' => 'Salones que soltaron un lugar del mapa que es de otro salón',
        'rooms_created' => 'Salones creados desde el mapa',
        'c2_buildings_created' => 'Campus II: edificios creados',
        'c2_rooms_moved' => 'Campus II: salones movidos',
        'departments_updated' => 'Departamentos actualizados',
    ];

    public function handle(ImportCampusMap $import): int
    {
        $dry = (bool) $this->option('dry-run');

        try {
            $report = $import->handle((string) $this->argument('campus'), $dry);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($dry ? 'Simulación (no se escribió nada):' : 'Mapa importado:');
        $this->table(['Concepto', 'Cantidad'], [
            ...array_map(fn (string $kind, int $count): array => ['Creados: '.MapElementKind::from($kind)->label(), $count], array_keys($report['created']), $report['created']),
            ['Omitidos (ya existían)', $report['skipped']],
            ['Árboles sin cargar: dentro de un edificio o fuera del terreno (MP-15)', $report['trees_refused']],
            ['Árboles sin cargar: el campus ya tuvo árboles (MP-15)', $report['trees_kept']],
            ['Salones sin registro en el catálogo', count($report['unlinked'])],
            ['Edificios sin registro en el catálogo', count($report['missing_buildings'])],
            ['Elementos omitidos por estar en uno de ellos', $report['omitted']],
            ['Hash publicado', $report['published']],
        ]);

        if ($report['unlinked'] !== []) {
            $this->line('Sin ligar: '.implode(', ', $report['unlinked']));
        }

        if ($report['missing_buildings'] !== []) {
            $this->warn('Faltan en el catálogo los edificios: '.implode(', ', $report['missing_buildings']).'. La corrida real no importará nada mientras falten.');
        }

        $this->printSync($report['sync']);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $sync  el reporte de SyncCampusMap
     */
    private function printSync(array $sync): void
    {
        $counters = array_filter(array_intersect_key($sync, self::SYNC_COUNTERS));
        $conflicts = $sync['conflicts'] ?? [];

        if ($counters === [] && $conflicts === []) {
            return;
        }

        $this->info('Normalización del catálogo:');

        foreach ($counters as $counter => $count) {
            $this->line(self::SYNC_COUNTERS[$counter].": {$count}");
        }

        foreach ($conflicts as $conflict) {
            $this->warn($conflict);
        }
    }
}
