<?php

namespace App\Modules\Staffing\Notifications;

use App\Modules\Core\Notifications\HasMailDispatch;
use App\Modules\Core\Notifications\NotificationMessage;
use App\Modules\Core\Notifications\SentByHand;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Staffing\Rules\SelectionSlots;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SEL-32: la corrección al docente de la cola al que se le quitó el acceso hasta su turno (HoldSelectionAccess): la
 * invitación que recibió queda sin efecto y su acceso llega a partir de `$minutesBefore` minutos antes de su turno. La
 * manda el administrador a propósito con un paquete de datos (SentByHand, CE-03), así que sale aunque los correos
 * automáticos estén apagados. Va a su correo como los demás avisos de la selección (SEL-15).
 */
final class SelectionAccessHeld extends SelectionTeacherNotice implements HasMailDispatch, SentByHand
{
    public function __construct(
        private readonly string $termId,
        private readonly string $modalityId,
        private readonly string $department,
        private readonly CarbonImmutable $startsAt,
        private readonly int $minutesBefore,
    ) {}

    public const string DISPATCH = 'staffing.selection_access_held';

    public function mailDispatch(): string
    {
        return self::DISPATCH;
    }

    public static function typeKey(): string
    {
        return 'selection-access-held';
    }

    public static function typeLabel(): string
    {
        return 'Acceso a la selección';
    }

    public function sentByHand(): bool
    {
        return true;
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: 'Tu acceso llega antes de tu turno',
            body: "Tu acceso a Nexus estará disponible desde las {$this->opensAt()} del {$this->day()}, {$this->minutesBefore} minutos antes de tu turno de selección.",
            icon: 'o-clock',
            route: 'staffing.offer',
            termId: $this->termId,
            tone: 'info',
            modalityId: $this->modalityId,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->metadata(MailDispatches::HEADER, $this->mailDispatch())
            ->subject('Corrección: tu acceso a Nexus para la selección de carga')
            ->greeting(self::greetingFor($notifiable))
            ->line("Te llegó una invitación para entrar a Nexus por la orden de selección de carga de {$this->department}. Esa invitación queda sin efecto: no la uses.")
            ->line("Tu acceso estará disponible a partir de {$this->minutesBefore} minutos antes de tu turno: tu turno es el {$this->day()} a las {$this->clock($this->startsAt)}, así que podrás entrar desde las {$this->opensAt()}.")
            ->line('A esa hora te llegarán por correo tu usuario y una contraseña temporal.')
            ->line('Disculpa la confusión.');
    }

    private function day(): string
    {
        return $this->startsAt->setTimezone(SelectionSlots::TIMEZONE)->locale('es')->translatedFormat('l j \d\e F');
    }

    private function opensAt(): string
    {
        return $this->clock($this->startsAt->subMinutes($this->minutesBefore));
    }

    private function clock(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(SelectionSlots::TIMEZONE)->format('G:i');
    }
}
