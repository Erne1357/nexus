<?php

namespace App\Modules\Core\Procedures;

use App\Modules\Core\Enums\ProcedureState;

final readonly class StoredProcedureStatus
{
    public function __construct(public StoredProcedure $procedure, public ProcedureState $state, public ?int $installedVersion) {}
}
