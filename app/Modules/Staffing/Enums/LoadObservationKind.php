<?php

namespace App\Modules\Staffing\Enums;

/**
 * VC-02: lo que el coordinador observa de la carga de su carrera.
 */
enum LoadObservationKind: string
{
    case MissingGroup = 'missing_group';
    case ExtraGroup = 'extra_group';
    case ChangeSeats = 'change_seats';
    case MissingSubject = 'missing_subject';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::MissingGroup => 'Falta un grupo',
            self::ExtraGroup => 'Sobra un grupo',
            self::ChangeSeats => 'Cambiar lugares',
            self::MissingSubject => 'Falta la materia',
            self::Other => 'Otra',
        };
    }

    /**
     * Todas piden una cantidad (de grupos o de lugares) menos «otra», que lleva nota.
     */
    public function needsQuantity(): bool
    {
        return $this !== self::Other;
    }
}
