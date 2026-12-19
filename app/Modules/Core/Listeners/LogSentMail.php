<?php

namespace App\Modules\Core\Listeners;

use App\Modules\Core\Actions\RecordMail;
use App\Modules\Core\Rules\MailDispatches;
use Illuminate\Mail\Events\MessageSent;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Throwable;

/**
 * Anota en el registro de correos (CF-S8) cada correo que sale, venga de una notificación o de un mailable. Lleva la
 * clase corta de quien lo armó como tipo, los destinatarios (Para, con copia y copia oculta) y la llave de su envío
 * (CE-03), que viaja en la cabecera de metadatos `X-Metadata-nexus_dispatch` (MailDispatches::HEADER); el cuerpo no se
 * guarda. Corre después de enviar, así que si anotar falla solo se reporta: el registro nunca debe romper el envío ni
 * provocar un reintento que lo duplique.
 */
final class LogSentMail
{
    public function __construct(private readonly RecordMail $record) {}

    public function handle(MessageSent $event): void
    {
        try {
            $this->record($event);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function record(MessageSent $event): void
    {
        $message = $event->message;
        $recipients = array_map(
            fn (Address $address): string => $address->getAddress(),
            [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()],
        );

        $class = $event->data['__laravel_notification'] ?? $event->data['__laravel_mailable'] ?? null;

        $this->record->handle($recipients, (string) $message->getSubject(), $class === null ? 'Correo' : class_basename($class), dispatch: $this->dispatchOf($message));
    }

    /**
     * La llave del envío que lleva el correo en su cabecera de metadatos, o null.
     */
    private function dispatchOf(Message $message): ?string
    {
        $header = $message->getHeaders()->get('X-Metadata-'.MailDispatches::HEADER);
        $value = $header instanceof MetadataHeader ? trim($header->getValue()) : '';

        return $value === '' ? null : $value;
    }
}
