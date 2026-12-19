<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailDispatchState;
use App\Modules\Core\Notifications\HasMailDispatch;
use Illuminate\Validation\ValidationException;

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

    /**
     * D2 (confirmada el 11 de diciembre de 2026): lo que dice una Action o una pantalla cuando su único fin es mandar el
     * correo de un envío apagado, y por eso no hace nada.
     */
    public static function offMessage(string $key): string
    {
        return 'El envío «'.app(MailDispatchRegistry::class)->get($key)->name.'» está apagado en Correos y colas.';
    }

    /**
     * Rechaza, sin escribir nada, una Action cuyo único fin es mandar el correo del envío `$key` si está apagado (D2).
     *
     * @throws ValidationException sobre `$field`
     */
    public static function ensureEnabled(string $key, string $field = 'user'): void
    {
        if (! self::enabled($key)) {
            throw ValidationException::withMessages([$field => self::offMessage($key)]);
        }
    }
}
