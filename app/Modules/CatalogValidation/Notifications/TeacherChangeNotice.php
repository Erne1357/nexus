<?php

namespace App\Modules\CatalogValidation\Notifications;

use App\Modules\CatalogValidation\Queries\HeadMailAddressQuery;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\HasMailDispatch;
use App\Modules\Core\Notifications\NexusNotification;
use App\Modules\Core\Notifications\NotificationMessage;
use App\Modules\Core\Notifications\RoutesMailAddress;
use App\Modules\Core\Rules\MailDispatches;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Lo que un jefe hizo o pide sobre un docente, a la bandeja de Recursos Humanos (TeacherRequestRecipients): una
 * solicitud de baja o de plaza (CV26) o un docente agregado (CV27). Campana y correo, con el envío apagado de
 * nacimiento. Lleva a la ficha del docente.
 */
final class TeacherChangeNotice extends NexusNotification implements HasMailDispatch, RoutesMailAddress, ShouldQueue
{
    use Queueable;

    public const string DISPATCH = 'catalog_validation.teacher_change_notice';

    public static function typeKey(): string
    {
        return 'teacher-change';
    }

    public static function typeLabel(): string
    {
        return 'Cambios de docentes';
    }

    public function __construct(
        private readonly string $title,
        private readonly string $body,
        private readonly ?string $teacherId,
    ) {
        $this->afterCommit();
    }

    public function mailDispatch(): string
    {
        return self::DISPATCH;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && $this->mailAddressFor($notifiable) !== null ? ['database', 'mail'] : ['database'];
    }

    public function mailAddressFor(User $user): ?string
    {
        return app(HeadMailAddressQuery::class)->for($user);
    }

    /**
     * La campana en el momento; el correo, en la conexión de cola por omisión.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: $this->title,
            body: $this->body,
            icon: 'o-user',
            route: $this->teacherId === null ? 'faculty.teachers' : 'faculty.teachers.show',
            parameters: $this->teacherId === null ? [] : ['teacher' => $this->teacherId],
            tone: 'warning',
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->metadata(MailDispatches::HEADER, $this->mailDispatch())
            ->subject($this->title)
            ->greeting("Hola, {$notifiable->name}")
            ->line($this->body)
            ->action(
                $this->teacherId === null ? 'Abrir Docentes' : 'Abrir la ficha del docente',
                $this->teacherId === null ? route('faculty.teachers') : route('faculty.teachers.show', ['teacher' => $this->teacherId]),
            );
    }
}
