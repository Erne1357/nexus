<?php

namespace App\Modules\Academic\Enums;

/**
 * Por qué una materia cuenta como experiencia en otra (EXP-01 a EXP-03): es la misma, se llama igual (nombre
 * normalizado) o el admin las declaró equivalentes.
 */
enum EquivalenceOrigin: string
{
    case Same = 'same';
    case Name = 'name';
    case Declared = 'declared';

    public function label(): string
    {
        return match ($this) {
            self::Same => 'La misma materia',
            self::Name => 'Mismo nombre',
            self::Declared => 'Declarada',
        };
    }
}
