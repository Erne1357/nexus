<?php

namespace App\Modules\Academic\Enums;

use App\Modules\Academic\Models\StudyPlan;

/**
 * La condición de un plan en la revisión: el vigente de su carrera (`is_current`), una retícula histórica
 * (`is_historical`, D18) o una especialidad/variante de plan.
 */
enum StudyPlanStanding: string
{
    case Current = 'vigente';
    case Variant = 'especialidad';
    case Historical = 'historico';

    public static function of(StudyPlan $plan): self
    {
        return match (true) {
            (bool) $plan->is_current => self::Current,
            (bool) $plan->is_historical => self::Historical,
            default => self::Variant,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Current => 'Vigente',
            self::Variant => 'Especialidad',
            self::Historical => 'Histórico',
        };
    }

    /**
     * Tono de su insignia (`x-core::status-badge`).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Current => 'success',
            self::Variant => 'info',
            self::Historical => 'neutral',
        };
    }
}
