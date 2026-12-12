<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailDispatchState;
use App\Modules\Core\Notifications\HasMailDispatch;

/**
 * CE-03 «Envíos de correo»: si un envío de correo está encendido. Todos nacen apagados (D1 y D4, confirmadas el 11 de
 * diciembre de 2026): sin renglón en `mail_dispatches`, o con una llave que ningún módulo declaró, el envío no sale. Lee
 * la base en cada llamada, sin guardar nada en el proceso (Octane).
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

    /**
     * Si el correo de este aviso puede salir: solo el de un aviso que dice de qué envío es (HasMailDispatch) y con ese
     * envío encendido. Lo pregunta SkipDisabledMailDispatch al mandar y DeliverHeldPositionMail antes de entregar un
     * correo retenido.
     */
    public static function allowsMail(object $notification): bool
    {
        return $notification instanceof HasMailDispatch && self::enabled($notification->mailDispatch());
    }
}
