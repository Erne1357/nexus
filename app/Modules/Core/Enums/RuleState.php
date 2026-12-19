<?php

namespace App\Modules\Core\Enums;

use InvalidArgumentException;

/**
 * RC-01: estado de un choque del catálogo. Bloquea es duro, Avisa se muestra sin impedir y Apagado ni se calcula.
 */
enum RuleState: string
{
    case Blocks = 'blocks';
    case Warns = 'warns';
    case Off = 'off';

    public function rank(): int
    {
        return match ($this) {
            self::Blocks => 2,
            self::Warns => 1,
            self::Off => 0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Blocks => 'Bloquea',
            self::Warns => 'Avisa',
            self::Off => 'Apagado',
        };
    }

    /** RC-02: de varios estados manda el más estricto. */
    public static function strictest(self ...$states): self
    {
        if ($states === []) {
            throw new InvalidArgumentException('Se necesita al menos un estado.');
        }

        return array_reduce(
            $states,
            fn (?self $carry, self $state) => $carry === null || $state->rank() > $carry->rank() ? $state : $carry,
        );
    }
}
