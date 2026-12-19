<?php

namespace App\Modules\Academic\Enums;

/**
 * Lo que el admin declara de un par de materias (EXP-03, EXP-04): que son equivalentes para la experiencia académica
 * aunque se llamen distinto, o que no lo son aunque su nombre case (el veto).
 */
enum SubjectEquivalenceKind: string
{
    case Equivalent = 'equivalent';
    case NotEquivalent = 'not_equivalent';

    public function label(): string
    {
        return match ($this) {
            self::Equivalent => 'Equivalentes',
            self::NotEquivalent => 'No son equivalentes',
        };
    }
}
