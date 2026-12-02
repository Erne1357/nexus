<?php

namespace App\Modules\Staffing\Enums;

/**
 * VC-01: de quién es la validación de la carga: de una carrera (la hace su coordinador) o de un departamento (el jefe o el JPD).
 */
enum LoadValidationScope: string
{
    case Career = 'career';
    case Department = 'department';
}
