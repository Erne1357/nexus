<?php

namespace App\Modules\Core\Health\Checks;

use App\Modules\Core\Enums\ProcedureState;
use App\Modules\Core\Health\Check;
use App\Modules\Core\Health\CheckResult;
use App\Modules\Core\Queries\StoredProcedureStatusQuery;

/**
 * Los procedimientos del catálogo contra lo instalado (ADR-0044). Nunca es crítico: sin ellos solo se detienen las cargas
 * masivas, y entre un despliegue y su paquete es normal que falten.
 */
final class ProceduresCheck implements Check
{
    public function __construct(private readonly StoredProcedureStatusQuery $status) {}

    public function name(): string
    {
        return 'procedures';
    }

    public function critical(): bool
    {
        return false;
    }

    public function run(): CheckResult
    {
        $pending = [];

        foreach ($this->status->run() as $status) {
            if ($status->state !== ProcedureState::Current) {
                $pending[$status->procedure->name] = $status->state->value;
            }
        }

        return $pending === []
            ? CheckResult::ok()
            : CheckResult::degraded('Hay procedimientos almacenados que no coinciden con el catálogo.', ['pending' => $pending]);
    }
}
