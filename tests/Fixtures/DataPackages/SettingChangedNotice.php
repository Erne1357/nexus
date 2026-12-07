<?php

namespace Tests\Fixtures\DataPackages;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de prueba de SettingOperation: campana y correo.
 */
final class SettingChangedNotice extends Notification
{
    public function __construct(public readonly string $key) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return ['key' => $this->key];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Cambió un parámetro')->line($this->key);
    }
}
