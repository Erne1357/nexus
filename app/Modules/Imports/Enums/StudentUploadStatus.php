<?php

namespace App\Modules\Imports\Enums;

use App\Modules\Core\Enums\StatusTone;

/**
 * En qué va una subida de alumnos y kárdex del SII. Revisar y aplicar corren en la cola.
 */
enum StudentUploadStatus: string
{
    case Reviewing = 'reviewing';
    case Reviewed = 'reviewed';
    case Applying = 'applying';
    case Applied = 'applied';
    case Discarded = 'discarded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Reviewing => 'Revisando',
            self::Reviewed => 'Por aplicar',
            self::Applying => 'Aplicando',
            self::Applied => 'Aplicada',
            self::Discarded => 'Descartada',
            self::Failed => 'No se pudo cargar',
        };
    }

    public function tone(): StatusTone
    {
        return match ($this) {
            self::Reviewing, self::Applying => StatusTone::Info,
            self::Reviewed => StatusTone::Warning,
            self::Applied => StatusTone::Success,
            self::Discarded => StatusTone::Neutral,
            self::Failed => StatusTone::Error,
        };
    }

    /** Si la cola está trabajando en ella. */
    public function inProgress(): bool
    {
        return $this === self::Reviewing || $this === self::Applying;
    }
}
