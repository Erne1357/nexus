<?php

namespace App\Modules\Scheduling\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cambió el departamento que imparte un grupo (GD-01, SetGroupTeachingDepartment): el grupo pasa de la carga de
 * `$fromDepartmentId` a la de `$toDepartmentId` en su periodo y modalidad. Lo escuchan el recálculo de choques, el
 * ranking de Staffing (los dos alcances) y el aviso a los jefes. Sale después del commit; solo lleva escalares, para la
 * cola.
 */
final class GroupTeachingDepartmentChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $termId,
        public string $modalityId,
        public string $subjectDepartmentId,
        public string $fromDepartmentId,
        public string $toDepartmentId,
        public string $actorId,
    ) {}
}
