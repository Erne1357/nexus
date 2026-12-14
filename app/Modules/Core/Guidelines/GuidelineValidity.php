<?php

namespace App\Modules\Core\Guidelines;

use InvalidArgumentException;

/**
 * Vigencia de un documento normativo, según la investigación del 14 de diciembre de 2026.
 */
enum GuidelineValidity: string
{
    case Confirmed = 'confirmed';
    case Probable = 'probable';
    case Doubtful = 'doubtful';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Vigente',
            self::Probable => 'Vigencia probable',
            self::Doubtful => 'Vigencia dudosa',
            self::Superseded => 'Sustituido',
        };
    }

    /** Solo un documento vigente o de vigencia probable puede poner un candado (S10). */
    public function isCitable(): bool
    {
        return $this === self::Confirmed || $this === self::Probable;
    }

    public static function fromResearch(string $value): self
    {
        return match ($value) {
            'vigente_confirmada' => self::Confirmed,
            'probablemente_vigente' => self::Probable,
            'dudosa' => self::Doubtful,
            'sustituido' => self::Superseded,
            default => throw new InvalidArgumentException("Vigencia desconocida: {$value}"),
        };
    }
}
