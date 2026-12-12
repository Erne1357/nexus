<?php

namespace App\Modules\Core\Mail\Dispatch;

/**
 * Cómo se dispara un envío de correo: a mano desde un botón, solo por un evento o por el calendario.
 */
enum MailDispatchKind: string
{
    case Manual = 'manual';
    case Automatic = 'automatic';
    case Scheduled = 'scheduled';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Automatic => 'Automático',
            self::Scheduled => 'Programado',
        };
    }
}
