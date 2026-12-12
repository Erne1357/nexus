<?php

namespace App\Modules\Core\Notifications;

use App\Modules\Core\Rules\MailDispatches;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * El correo de «Enviar credenciales» (CF-11): el usuario, una contraseña temporal propia de esa persona (nunca la por
 * defecto de la institución) y el enlace a la pantalla de acceso, donde se le pedirá cambiarla. Va solo por `mail`, al
 * correo institucional (CE-01, sin excepción declarada), y sale de la cola cifrado: la contraseña no queda en claro en
 * la cola ni en `failed_jobs`. Es el único lugar donde la contraseña está en claro; el registro de correos solo guarda
 * destino, asunto y tipo (CF-S8).
 *
 * Se encola antes del commit de quien la manda (SendTemporaryCredentials), a propósito: si no se puede encolar, la
 * contraseña no cambia.
 */
final class TemporaryCredentials extends Notification implements HasMailDispatch, SentByHand, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $username,
        private readonly string $name,
        #[SensitiveParameter] private readonly string $password,
    ) {
        $this->beforeCommit();
    }

    /**
     * CE-03: siempre a propósito: el administrador la manda con «Enviar credenciales» (CF-11).
     */
    public function sentByHand(): bool
    {
        return true;
    }

    public const string DISPATCH = 'core.temporary_credentials';

    public function mailDispatch(): string
    {
        return self::DISPATCH;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->metadata(MailDispatches::HEADER, $this->mailDispatch())
            ->subject('Tus datos para entrar a Nexus')
            ->greeting("Hola, {$this->name}")
            ->line("Tu usuario es: {$this->username}")
            ->line("Tu contraseña temporal es: {$this->password}")
            ->line('Al entrar, Nexus te pedirá cambiarla por una que elijas tú.')
            ->action('Entrar a Nexus', route('login'));
    }
}
