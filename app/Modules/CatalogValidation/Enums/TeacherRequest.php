<?php

namespace App\Modules\CatalogValidation\Enums;

/**
 * Lo que el jefe pide a Recursos Humanos desde la revisión de docentes (CV26): la baja de un docente o una plaza que
 * falta. Es una observación con `request` (docs/dominio/modelo-de-datos.md, `catalog_review_flags`): su `flag` es uno de
 * los de siempre, así que el release anterior la sigue leyendo (ADR-0033).
 */
enum TeacherRequest: string
{
    case Discharge = 'discharge_request';
    case MissingPosition = 'missing_position';

    public function label(): string
    {
        return match ($this) {
            self::Discharge => 'Solicitud de baja',
            self::MissingPosition => 'Falta una plaza',
        };
    }

    /**
     * El tipo de observación con que se guarda.
     */
    public function flag(): ReviewFlag
    {
        return match ($this) {
            self::Discharge => ReviewFlag::Inactive,
            self::MissingPosition => ReviewFlag::MissingData,
        };
    }
}
