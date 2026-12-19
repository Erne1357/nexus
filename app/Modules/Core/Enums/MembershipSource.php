<?php

namespace App\Modules\Core\Enums;

/**
 * De dónde sale una adscripción del personal (CO-13): del SII (`imports:fill-staff-units`, `clave_area`) o del admin,
 * a mano en la ficha de «Personas y puestos».
 */
enum MembershipSource: string
{
    case Sii = 'sii';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Sii => 'Del SII',
            self::Manual => 'A mano',
        };
    }
}
