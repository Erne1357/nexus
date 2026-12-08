<?php

namespace App\Modules\Academic\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se declaró, vetó o revocó la equivalencia de un par de materias (EXP-03, EXP-04): cambia la experiencia académica de
 * los docentes en las dos. Sale después del commit con los ids del par en orden canónico; Staffing lo escucha y
 * recalcula el ranking de sus grupos (Academic no depende de Staffing).
 */
final class SubjectEquivalenceChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<string>  $subjectIds
     */
    public function __construct(public array $subjectIds) {}
}
