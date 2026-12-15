<?php

namespace App\Modules\Core\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cambió el estado de un choque, en la base global o en la excepción de un departamento (RC-01, RC-02). Se despacha
 * ya confirmada la transacción y solo si algo cambió de verdad.
 */
final readonly class RuleSettingsChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $rule, public ?string $departmentId) {}
}
