<?php

namespace App\Modules\Core\Authorization;

/**
 * Un permiso que el puesto `personal` aporta solo desde una unidad exacta, sin la regla de las descendientes de
 * appliesTo() (AZ-S16). Lo usan los de Recursos Humanos (CV25, confirmado el 30 de diciembre de 2026: «jefe y personal»
 * del departamento): sin esto, el personal de la Subdirección Académica, de la Dirección o de un departamento los
 * heredaría. No toca a los demás puestos, que siguen por appliesTo().
 */
interface LimitsStaffUnit
{
    /**
     * La clave de la unidad estructural del `personal` que aporta el permiso, o null si sigue appliesTo().
     */
    public function staffUnitCode(): ?string;
}
