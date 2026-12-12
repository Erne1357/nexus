<?php

namespace App\Modules\Core\Listeners;

use App\Modules\Core\Rules\MailDispatches;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * CE-03 «Envíos de correo»: cancela el canal `mail` de un aviso cuyo envío está apagado o que no dice de qué envío es
 * (no implementa HasMailDispatch). La campana (`database`) y los demás canales no se tocan. Va primero entre los
 * listeners de NotificationSending, así lo que no sale tampoco queda retenido para después (MN-05, CE-02) ni llega a la
 * guardia de CE-01. Se decide al mandar, también al salir de la cola: un correo que ya estaba en cola al apagar su envío
 * no sale, y al encenderlo no se reenvía nada.
 */
final class SkipDisabledMailDispatch
{
    /**
     * Falso cancela ese canal para ese destinatario (NotificationSender lo pregunta con `until`); null deja seguir.
     */
    public function handle(NotificationSending $event): ?bool
    {
        if ($event->channel !== 'mail') {
            return null;
        }

        return MailDispatches::allowsMail($event->notification) ? null : false;
    }
}
