<?php

namespace App\Modules\Scheduling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cambió el departamento que imparte un grupo (GD-01, SetGroupTeachingDepartment). Sale DENTRO de la transacción del
 * cambio, a propósito (como GroupMovedToCampus): un módulo de la derecha que guarde algo del grupo dirigido al
 * departamento de antes lo pasa al nuevo en la misma transacción con un listener síncrono, así nada queda con el de antes
 * si algo falla. Lo que va a la cola y los avisos salen después del commit con GroupTeachingDepartmentChanged.
 */
final class GroupTeachingDepartmentMoved
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $fromDepartmentId,
        public string $toDepartmentId,
        public string $actorId,
    ) {}
}
