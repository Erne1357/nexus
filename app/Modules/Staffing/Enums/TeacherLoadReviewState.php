<?php

namespace App\Modules\Staffing\Enums;

use App\Modules\Core\Enums\StatusTone;

/**
 * VC-07: la revisión de la carga de un docente en «Carga por docente». Se calcula, no se guarda: sin marca, con la marca
 * de los grupos que tiene hoy, o con la marca de otros grupos. No hay «rechazada»: rechazar es cambiarle los grupos.
 */
enum TeacherLoadReviewState: string
{
    case Pending = 'pending';
    case Reviewed = 'reviewed';
    case Changed = 'changed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Por revisar',
            self::Reviewed => 'Revisada',
            self::Changed => 'Cambió desde la revisión',
        };
    }

    public function tone(): StatusTone
    {
        return match ($this) {
            self::Pending => StatusTone::Neutral,
            self::Reviewed => StatusTone::Success,
            self::Changed => StatusTone::Warning,
        };
    }

    /**
     * Lo que el filtro y el mosaico «Por revisar» cuentan: sin marca o con grupos que cambiaron desde la marca.
     */
    public function needsReview(): bool
    {
        return $this !== self::Reviewed;
    }
}
