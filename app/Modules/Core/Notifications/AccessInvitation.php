<?php

namespace App\Modules\Core\Notifications;

use App\Modules\Core\Rules\MailDispatches;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * El correo de la invitación de acceso (AC-07), al correo institucional: el usuario y el enlace para activar el acceso,
 * donde elige su contraseña. Dice «Tu usuario es: …» sin llamarlo RFC, porque el del personal que invita el admin puede
 * ser un número de empleado (CF-07, supuesto por confirmar). No lleva ninguna contraseña (confirmado el 14 de noviembre de 2026: el enlace
 * basta). Va solo por `mail` (no es un aviso de la campana) y sale de la cola, después del commit, cifrado (lleva un
 * enlace vivo).
 *
 * CE-01: va solo a un correo institucional, salvo la de la cola de una orden de selección y su reenvío, que pueden ir al
 * personal (SEL-13): quien la manda lo dice con `$personalMailRule` y solo esa regla la exceptúa
 * (PersonalMailExceptions). La propiedad no es promovida y tiene valor por omisión, para que una invitación que se guardó
 * en la cola antes de este cambio se lea igual (sin excepción).
 */
final class AccessInvitation extends Notification implements AllowsPersonalMail, HasMailDispatch, SentByHand, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    private ?string $personalMailRule = null;

    /** La llave del envío al que pertenece. Los botones mandan `core.access_invitation`; las demás llaves salen solas. */
    public const string MANUAL = 'core.access_invitation';

    /**
     * Propiedad no promovida y con valor por omisión: una invitación que se guardó en la cola antes de este cambio no la
     * trae y se lee como la de a mano (CE-03).
     */
    private string $dispatch = 'core.access_invitation';

    public function __construct(
        public readonly string $username,
        public readonly string $name,
        public readonly string $url,
        public readonly CarbonImmutable $expiresAt,
        ?string $personalMailRule = null,
        string $dispatch = self::MANUAL,
    ) {
        $this->personalMailRule = $personalMailRule;
        $this->dispatch = $dispatch;
        $this->afterCommit();
    }

    /**
     * La regla por la que esta invitación puede ir a un correo personal (SEL-13), o null.
     */
    public function personalMailRule(): ?string
    {
        return $this->personalMailRule;
    }

    /**
     * CE-03: la del botón del admin o del reenvío sí; la que sale sola (SEL-13, AC-07, AC-09) no.
     */
    public function sentByHand(): bool
    {
        return $this->dispatch === self::MANUAL;
    }

    public function mailDispatch(): string
    {
        return $this->dispatch;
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
            ->subject('Tu acceso a Nexus')
            ->greeting("Hola, {$this->name}")
            ->line('Ya puedes entrar a Nexus, el sistema académico del ITCJ.')
            ->line("Tu usuario es: {$this->username}")
            ->line('Para activar tu acceso, abre el enlace y elige tu contraseña. Vence el '.$this->expiresAt->timezone(config('app.timezone'))->translatedFormat('j \d\e F \a \l\a\s H:i').'.')
            ->action('Activar mi acceso', $this->url)
            ->line('Si no esperabas este correo, ignóralo: sin activar el enlace nadie puede entrar con tu usuario.');
    }
}
