<?php

namespace App\Modules\Imports\Console;

use App\Modules\Imports\Actions\FillEmploymentRecords;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Llena plazas, tarjeta, fechas de ingreso y estudios de los docentes desde lo archivado del SII (HT-01;
 * docs/operacion/despliegue.md). Idempotente; con `--dry-run` solo cuenta. No imprime datos personales.
 */
final class FillEmploymentRecordsCommand extends Command
{
    protected $signature = 'imports:fill-employment-records {--dry-run : Solo cuenta lo que llenaría, sin escribir}';

    protected $description = 'Llena los datos laborales de los docentes desde la exportación del SII archivada (HT-01)';

    public function handle(FillEmploymentRecords $fill): int
    {
        try {
            $result = $fill->handle((bool) $this->option('dry-run'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($this->option('dry-run') ? 'Simulacro: no se escribió nada.' : 'Datos laborales al día.');
        $this->table(['Dato', 'Docentes'], [
            ['Con datos nuevos', $result['created']],
            ['Con datos que cambian', $result['updated']],
            ['Sin cambios', $result['unchanged']],
            ['Fecha de ingreso al Instituto que faltaba', $result['hired_on']],
            ['Activos sin clave de plaza', $result['without_plaza']],
            ['Activos sin tarjeta de control', $result['without_card']],
        ]);

        return self::SUCCESS;
    }
}
