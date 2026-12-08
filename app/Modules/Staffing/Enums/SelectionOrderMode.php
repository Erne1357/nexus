<?php

namespace App\Modules\Staffing\Enums;

/**
 * De dónde sale el orden de una selección (SEL-22): calculado con el CSV de criterios o fijo, armado por el departamento.
 */
enum SelectionOrderMode: string
{
    case Criteria = 'criteria';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Criteria => 'Por criterios',
            self::Fixed => 'Orden fijo del departamento',
        };
    }
}
