<?php

namespace App\Modules\Academic\Enums;

/**
 * Nivel de una carrera (`careers.level`). El SII lo trae como `nivel_escolar`: L o P.
 */
enum CareerLevel: string
{
    case Licenciatura = 'licenciatura';
    case Posgrado = 'posgrado';

    public function label(): string
    {
        return match ($this) {
            self::Licenciatura => 'Licenciatura',
            self::Posgrado => 'Posgrado',
        };
    }

    public static function fromSii(?string $nivelEscolar): ?self
    {
        return match (strtoupper(trim((string) $nivelEscolar))) {
            'L' => self::Licenciatura,
            'P' => self::Posgrado,
            default => null,
        };
    }
}
