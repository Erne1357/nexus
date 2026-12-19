<?php

namespace App\Modules\Staffing\Notifications;

use App\Modules\Core\Notifications\HasMailDispatch;
use App\Modules\Core\Notifications\NotificationMessage;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Staffing\Rules\SelectionSlots;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Llega al docente que no cerró su turno cuando se arma la ronda extra, con su nueva hora (diseño 6.3 y 6.9), por la
 * campana y por correo.
 */
final class SelectionExtraRoundScheduled extends SelectionTeacherNotice implements HasMailDispatch
{
    public function __construct(
        private readonly string $termId,
        private readonly string $modalityId,
        private readonly CarbonImmutable $startsAt,
    ) {}

    public const string DISPATCH = 'staffing.selection_extra_round';

    public function mailDispatch(): string
    {
        return self::DISPATCH;
    }

    public static function typeKey(): string
    {
        return 'selection-extra-round';
    }

    public static function typeLabel(): string
    {
        return 'Ronda extra de selección';
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: 'Tienes un turno en la ronda extra',
            body: 'Tu nuevo turno es el '.$this->startsAt->setTimezone(SelectionSlots::TIMEZONE)->format('d/m/Y \a \l\a\s H:i').'.',
            icon: 'o-arrow-path',
            route: 'staffing.offer',
            termId: $this->termId,
            tone: 'warning',
            modalityId: $this->modalityId,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $start = $this->startsAt->setTimezone(SelectionSlots::TIMEZONE)->locale('es');

        return (new MailMessage)
            ->metadata(MailDispatches::HEADER, $this->mailDispatch())
            ->subject('Tienes un turno en la ronda extra de selección')
            ->greeting(self::greetingFor($notifiable))
            ->line('Tu carga quedó incompleta en tu turno, así que vuelves a elegir en la ronda extra, en el mismo orden.')
            ->line('Tu nuevo turno es el '.$start->translatedFormat('l j \d\e F').' a las '.$start->format('G:i').'. Lo que ya elegiste sigue a tu nombre.')
            ->action('Ver mi turno en Oferta Académica', route('staffing.offer'));
    }
}
