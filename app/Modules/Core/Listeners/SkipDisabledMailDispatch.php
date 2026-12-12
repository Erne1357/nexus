<?php

namespace App\Modules\Core\Listeners;

use App\Modules\Core\Actions\RecordMail;
use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Notifications\HasMailDispatch;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Core\Support\MailTarget;
use Illuminate\Notifications\Events\NotificationSending;
use Throwable;

/**
 * CE-03 «Envíos de correo»: cancela el canal `mail` de un aviso cuyo envío está apagado o que no dice de qué envío es
 * (no implementa HasMailDispatch). La campana (`database`) y los demás canales no se tocan. Va primero entre los
 * listeners de NotificationSending, así lo que no sale tampoco queda retenido para después (MN-05, CE-02) ni llega a la
 * guardia de CE-01. Se decide al mandar, también al salir de la cola: un correo que ya estaba en cola al apagar su envío
 * no sale, y al encenderlo no se reenvía nada.
 *
 * Rastro (supuesto por confirmar): si el correo cancelado es de un envío manual (alguien lo pidió con un botón y lo
 * esperaba, p. ej. las credenciales), se anota en el registro de correos como fallido con «Cancelado (CE-03)», para que
 * la pantalla que vigila ese correo lo vea (CF-11). Los automáticos y programados no se anotan, para no inundar el
 * registro. Anotar es de mejor esfuerzo: si falla se reporta y el correo sigue cancelado.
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

        if (MailDispatches::allowsMail($event->notification)) {
            return null;
        }

        $this->traceManual($event);

        return false;
    }

    private function traceManual(NotificationSending $event): void
    {
        try {
            $notification = $event->notification;

            if (! $notification instanceof HasMailDispatch) {
                return;
            }

            $definition = app(MailDispatchRegistry::class)->find($notification->mailDispatch());

            if ($definition === null || $definition->kind !== MailDispatchKind::Manual) {
                return;
            }

            app(RecordMail::class)->handle(
                MailTarget::addresses($event->notifiable, $notification),
                MailTarget::subject($event->notifiable, $notification),
                class_basename($notification),
                MailStatus::Failed,
                'Cancelado (CE-03): su envío se apagó antes de salir',
                $definition->key,
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
