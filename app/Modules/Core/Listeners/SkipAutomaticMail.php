<?php

namespace App\Modules\Core\Listeners;

use App\Modules\Core\Notifications\SentByHand;
use App\Modules\Core\Rules\AutomaticMail;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * CE-03: con «Correos automáticos» apagado (AutomaticMail), cancela el canal `mail` de todo aviso que no se mandó a
 * propósito (SentByHand). La campana (`database`) se guarda igual. Va primero entre los listeners de
 * NotificationSending, así lo que no sale tampoco queda retenido para después (MN-05, CE-02). Se decide al mandar, también
 * al salir de la cola: un correo que ya estaba en cola al apagarlo tampoco sale.
 */
final class SkipAutomaticMail
{
    /**
     * Falso cancela ese canal para ese destinatario (NotificationSender lo pregunta con `until`).
     */
    public function handle(NotificationSending $event): ?bool
    {
        if ($event->channel !== 'mail' || AutomaticMail::enabled()) {
            return null;
        }

        return $event->notification instanceof SentByHand && $event->notification->sentByHand() ? null : false;
    }
}
