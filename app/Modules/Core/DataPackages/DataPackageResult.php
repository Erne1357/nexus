<?php

namespace App\Modules\Core\DataPackages;

use App\Modules\Core\Models\DataPackageRun;

/**
 * El resultado de aplicar un paquete (ApplyDataPackage): su corrida registrada y lo que hizo, o haría en el simulacro,
 * cada operación, en orden.
 */
final readonly class DataPackageResult
{
    /**
     * @param  list<OperationOutcome>  $outcomes
     */
    public function __construct(
        public DataPackageRun $run,
        public array $outcomes,
        public bool $succeeded,
    ) {}
}
