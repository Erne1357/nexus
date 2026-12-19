<?php

namespace App\Modules\Imports\Console;

use App\Modules\Imports\Actions\FillStaffUnitMemberships;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Comando de una sola vez (docs/operacion/despliegue.md): llena la adscripción del personal a su unidad desde
 * `sii_archivo.docentes.clave_area` (CO-13). Idempotente; con `--dry-run` solo cuenta y no escribe.
 */
final class FillStaffUnitsCommand extends Command
{
    protected $signature = 'imports:fill-staff-units {--dry-run : Solo cuenta lo que agregaría, sin escribir}';

    protected $description = 'Llena la adscripción del personal a su unidad desde la exportación del SII archivada (CO-13)';

    public function handle(FillStaffUnitMemberships $fill): int
    {
        try {
            $result = $fill->handle((bool) $this->option('dry-run'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $verb = $this->option('dry-run') ? 'Agregaría' : 'Agregó';
        $this->info("{$verb} {$result['added']} adscripciones; {$result['already']} ya estaban; {$result['no_account']} renglones sin cuenta en Nexus; {$result['unmapped']} renglones de un área sin unidad en Nexus.");

        return self::SUCCESS;
    }
}
