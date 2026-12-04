<?php

namespace App\Modules\Facilities\Console;

use App\Modules\Facilities\Actions\ImportCampusMap;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Corre ImportCampusMap (carga inicial del mapa) e imprime el resumen. `--dry-run` hace todo y revierte.
 *
 *     docker compose exec app php artisan facilities:import-campus-map --dry-run --no-interaction
 */
final class ImportCampusMapCommand extends Command
{
    protected $signature = 'facilities:import-campus-map {campus=C1} {--dry-run : Calcula el resumen sin escribir}';

    protected $description = 'Carga el mapa actual del campus a sus elementos, los liga con el catálogo y lo publica';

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
            ...array_map(fn (string $kind, int $count): array => ["Creados: {$kind}", $count], array_keys($report['created']), $report['created']),
            ['Omitidos (ya existían)', $report['skipped']],
            ['Salones sin registro en el catálogo', count($report['unlinked'])],
            ['Edificios sin registro en el catálogo', count($report['missing_buildings'])],
            ['Elementos omitidos por estar en uno de ellos', $report['omitted']],
            ['Hash publicado', $report['published']],
        ]);

        if ($report['unlinked'] !== []) {
            $this->line('Sin ligar: '.implode(', ', $report['unlinked']));
        }

        if ($report['missing_buildings'] !== []) {
            $this->warn('Edificios omitidos con todo lo que tienen dentro: '.implode(', ', $report['missing_buildings']));
        }

        return self::SUCCESS;
    }
}
