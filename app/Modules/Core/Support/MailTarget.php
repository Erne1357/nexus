<?php

namespace App\Modules\Core\Support;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Lo que se sabe de un correo de una notificación antes de que salga: a qué direcciones iría y con qué asunto, leído
 * como lo hará MailChannel. Lo usan los listeners de NotificationSending que anotan en el registro lo que no sale
 * (GuardMailRecipient, CE-01; SkipDisabledMailDispatch, CE-03).
 */
final class MailTarget
{
    /**
     * Las direcciones del destino: una cadena, una lista o un mapa correo => nombre.
     *
     * @return list<string>
     */
    public static function addresses(object $notifiable, Notification $notification): array
    {
        $route = $notifiable instanceof AnonymousNotifiable
            ? $notifiable->routeNotificationFor('mail')
            : (method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('mail', $notification) : null);

        $addresses = [];

        foreach ((array) $route as $key => $value) {
            $address = trim((string) (is_string($key) ? $key : $value));

            if ($address !== '') {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    public static function subject(object $notifiable, Notification $notification): string
    {
        try {
            return method_exists($notification, 'toMail') ? (string) ($notification->toMail($notifiable)->subject ?? '') : '';
        } catch (Throwable) {
            return '';
        }
    }
}
