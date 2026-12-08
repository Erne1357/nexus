<?php

namespace App\Modules\Scheduling\Listeners;

use App\Modules\Scheduling\Actions\TeachingDepartment\NotifyTeachingDepartmentChanged;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Al cambiar el departamento que imparte un grupo (GD-01), avisa en cola a los jefes de los departamentos que toca
 * (NotifyTeachingDepartmentChanged). El evento sale después del commit.
 */
final class NotifyHeadsOnTeachingDepartmentChanged implements ShouldQueue
{
    public function __construct(private readonly NotifyTeachingDepartmentChanged $notify) {}

    public function handle(GroupTeachingDepartmentChanged $event): void
    {
        $this->notify->handle($event);
    }
}
