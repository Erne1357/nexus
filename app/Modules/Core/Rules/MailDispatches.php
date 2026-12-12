<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailDispatchState;

/**
 * Si un envío de correo está encendido. Todos nacen apagados: sin renglón en `mail_dispatches`, o con una llave que
 * ningún módulo declaró, el envío no sale. Lee la base en cada llamada, sin guardar nada en el proceso (Octane).
 */
final class MailDispatches
{
    /** Cabecera con la que se marca un correo de un envío, para que el transporte sepa a cuál pertenece. */
    public const HEADER = 'nexus_dispatch';

    public static function enabled(string $key): bool
    {
        if (app(MailDispatchRegistry::class)->find($key) === null) {
            return false;
        }

        return (bool) MailDispatchState::query()->where('key', $key)->value('enabled');
    }
}
