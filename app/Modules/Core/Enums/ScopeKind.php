<?php

namespace App\Modules\Core\Enums;

/**
 * Alcance del puesto activo, para nombrar la sección «Unidad» del menú por puesto (MN-10): de una unidad (departamento),
 * de una carrera o de todo el instituto.
 */
enum ScopeKind: string
{
    case Unit = 'unit';
    case Career = 'career';
    case Institution = 'institution';
}
