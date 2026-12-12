<?php

namespace App\Modules\Staffing\Notifications;

use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\HasMailDispatch;
use App\Modules\Core\Notifications\NotificationMessage;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Staffing\Rules\SelectionMail;
use App\Modules\Staffing\Rules\TeacherAssignmentMail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * VC-06: llega al docente cuando la jefatura (o el jefe de proyecto docente) le asigna un grupo o se lo quita, también
 * al reemplazarlo. Dice el grupo, la materia y, al quitar, el motivo. Lleva a «Oferta» si hay una selección a la vista
 * del docente y, si no, a «Mi carga». La campana sale siempre; el correo, solo con `staffing.notify_teacher_on_assignment`
 * y `staffing.selection_mail_automatic` encendidos (se decide al mandar, en via()).
 */
final class TeacherAssignmentChanged extends ChangeAlternativeNotice implements HasMailDispatch
{
    public function __construct(
        private readonly bool $assigned,
        private readonly string $group,
        private readonly ?string $subject,
        private readonly ?string $reason,
        private readonly string $termId,
        private readonly string $modalityId,
        private readonly bool $toOffer,
        private readonly bool $replaced = false,
    ) {
        $this->afterCommit();
    }

    public const string DISPATCH = 'staffing.teacher_assignment_changed';

    public function mailDispatch(): string
    {
        return self::DISPATCH;
    }

    public static function typeKey(): string
    {
        return 'teacher-assignment-changed';
    }

    public static function typeLabel(): string
    {
        return 'Cambió tu asignación de grupos';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = parent::via($notifiable);

        return TeacherAssignmentMail::enabled() && SelectionMail::automatic() ? $channels : array_values(array_diff($channels, ['mail']));
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: $this->title(),
            body: $this->detail(),
            icon: $this->assigned ? 'o-user-plus' : 'o-user-minus',
            route: $this->routeName(),
            termId: $this->termId,
            tone: $this->assigned ? 'info' : 'warning',
            modalityId: $this->modalityId,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->metadata(MailDispatches::HEADER, $this->mailDispatch())
            ->subject($this->title())
            ->greeting($notifiable instanceof User ? "Hola, {$notifiable->name}" : 'Hola')
            ->line($this->detail());

        return $mail->action($this->toOffer ? 'Abrir Oferta Académica' : 'Ver mi carga', route($this->routeName()));
    }

    private function routeName(): string
    {
        return $this->toOffer ? 'staffing.offer' : 'staffing.my-load';
    }

    private function title(): string
    {
        return $this->assigned ? "Te asignaron el grupo {$this->group}" : "Te quitaron el grupo {$this->group}";
    }

    private function detail(): string
    {
        $subject = $this->subject === null ? '' : " de {$this->subject}";

        if ($this->assigned) {
            return "Se te asignó el grupo {$this->group}{$subject}.";
        }

        return "Se te quitó el grupo {$this->group}{$subject}".($this->replaced ? ': se asignó a otro docente.' : '.').($this->reason === null ? '' : " Motivo: {$this->reason}");
    }
}
