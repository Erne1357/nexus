<?php

namespace App\Modules\AcademicLoad\Enums;

use App\Modules\Core\Enums\StatusTone;

/**
 * En qué va una subida de la oferta del SII.
 */
enum OfferUploadStatus: string
{
    case Reviewed = 'reviewed';
    case Applied = 'applied';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::Reviewed => 'Por aplicar',
            self::Applied => 'Aplicada',
            self::Discarded => 'Descartada',
        };
    }

    public function tone(): StatusTone
    {
        return match ($this) {
            self::Reviewed => StatusTone::Warning,
            self::Applied => StatusTone::Success,
            self::Discarded => StatusTone::Neutral,
        };
    }
}
