<?php

namespace App\Modules\Core\Guidelines;

/**
 * Qué tan cubierto está un artículo por Nexus.
 */
enum GuidelineVerdict: string
{
    case Complies = 'complies';
    case ApprovedException = 'approved_exception';
    case NotCovered = 'not_covered';
    case ToReview = 'to_review';

    public function label(): string
    {
        return match ($this) {
            self::Complies => 'Cumple',
            self::ApprovedException => 'Excepción aprobada',
            self::NotCovered => 'No cubierto aún',
            self::ToReview => 'Por revisar',
        };
    }

    /** Mayor es más grave: ToReview > ApprovedException > NotCovered > Complies. */
    public function severity(): int
    {
        return match ($this) {
            self::ToReview => 3,
            self::ApprovedException => 2,
            self::NotCovered => 1,
            self::Complies => 0,
        };
    }
}
