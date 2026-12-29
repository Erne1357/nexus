<?php

namespace App\Modules\Core\Enums;

/**
 * Cómo está en la base un procedimiento del catálogo (ADR-0044).
 */
enum ProcedureState: string
{
    case Current = 'current';
    case Missing = 'missing';
    case Outdated = 'outdated';
    case Altered = 'altered';

    public function label(): string
    {
        return match ($this) {
            self::Current => 'Al día',
            self::Missing => 'Falta instalarlo',
            self::Outdated => 'Es otra versión',
            self::Altered => 'Se cambió directo en la base',
        };
    }
}
