<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Enums\ProcedureState;
use App\Modules\Core\Queries\StoredProcedureStatusQuery;
use Illuminate\Console\Command;

/**
 * Los procedimientos almacenados del catálogo (ADR-0044) y cómo está cada uno en esta base. Sale con error si alguno no
 * coincide. Se instalan con un paquete de datos (`core.stored_procedure`).
 */
final class ProcedureStatusCommand extends Command
{
    protected $signature = 'procedures:status';

    protected $description = 'Compara los procedimientos almacenados del catálogo con los instalados';

    public function handle(StoredProcedureStatusQuery $query): int
    {
        $statuses = $query->run();

        if ($statuses === []) {
            $this->components->info('El catálogo todavía no tiene procedimientos.');

            return self::SUCCESS;
        }

        $this->table(['Procedimiento', 'Versión', 'Instalada', 'Estado', 'Para qué'], array_map(fn ($status): array => [
            $status->procedure->name, $status->procedure->version, $status->installedVersion ?? '—', $status->state->label(), $status->procedure->purpose,
        ], $statuses));

        return array_any($statuses, fn ($status): bool => $status->state !== ProcedureState::Current) ? self::FAILURE : self::SUCCESS;
    }
}
