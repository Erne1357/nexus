<?php

namespace App\Modules\Core\Listeners;

use App\Modules\Core\Authorization\DepartmentHeadFocus;
use App\Modules\Core\Events\SettingsUpdated;
use Illuminate\Foundation\Http\Events\RequestHandled;

/**
 * Olvida si el jefe de departamento está enfocado (MN-09): si el parámetro cambió, lo que se pinte después en la misma
 * petición usa el valor nuevo; y al terminar cada petición, porque lo leído vale para una sola (sin Octane, y en las
 * pruebas, la instancia sigue).
 */
final class ForgetDepartmentHeadFocus
{
    public function __construct(private readonly DepartmentHeadFocus $focus) {}

    public function handle(SettingsUpdated|RequestHandled $event): void
    {
        if ($event instanceof RequestHandled || in_array(DepartmentHeadFocus::SETTING, $event->keys, true)) {
            $this->focus->forget();
        }
    }
}
