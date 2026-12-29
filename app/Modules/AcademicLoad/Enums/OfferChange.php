<?php

namespace App\Modules\AcademicLoad\Enums;

/**
 * Los tipos de cambio que una subida hace a la oferta y se listan uno por uno (llaves de `summary.changes`).
 */
enum OfferChange: string
{
    case Added = 'added';
    case Removed = 'removed';
    case Schedule = 'schedule';
    case Teacher = 'teacher';

    public function label(): string
    {
        return match ($this) {
            self::Added => 'Nuevos',
            self::Removed => 'Quitados',
            self::Schedule => 'Horario o salón',
            self::Teacher => 'Docente',
        };
    }

    /** Si el cambio se lee como un antes y un después. */
    public function comparesValues(): bool
    {
        return $this === self::Schedule || $this === self::Teacher;
    }
}
