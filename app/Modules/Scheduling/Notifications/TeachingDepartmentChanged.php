<?php

namespace App\Modules\Scheduling\Notifications;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Notifications\NexusNotification;
use App\Modules\Core\Notifications\NotificationMessage;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Enums\SchedulingPermission;
use App\Modules\Scheduling\Models\Group;
use Illuminate\Support\Str;

/**
 * «ISIC pasó ACH-2307 Taller de Ética G a Sistemas y Computación» (GD-01): a los jefes del departamento de la materia
 * y de los departamentos que lo impartían y lo imparten ahora. Lleva al editor de horarios con el grupo (`?grupo=`).
 * Deja de poder abrirse si el grupo ya no existe o se canceló, o si el usuario ya no ve horarios.
 */
final class TeachingDepartmentChanged extends NexusNotification
{
    public static function typeKey(): string
    {
        return 'teaching-department-changed';
    }

    public static function typeLabel(): string
    {
        return 'Departamento que imparte un grupo';
    }

    public function __construct(
        private readonly string $termId,
        private readonly string $modalityId,
        private readonly string $groupId,
        private readonly string $group,
        private readonly string $career,
        private readonly string $from,
        private readonly string $to,
        private readonly string $actor,
    ) {}

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: "{$this->career}: {$this->group} lo imparte ahora {$this->to}",
            body: Str::limit("{$this->actor} cambió el departamento que imparte el grupo: antes {$this->from}, ahora {$this->to}. Lo asigna, valida y elige ese departamento.", 160),
            icon: 'o-arrows-right-left',
            route: 'scheduling.editor',
            parameters: ['grupo' => $this->groupId],
            termId: $this->termId,
            tone: 'info',
            modalityId: $this->modalityId,
        );
    }

    public static function unavailableReason(Actor $context, NotificationMessage $message): ?string
    {
        $group = KeyLookup::find(Group::query(), $message->parameters['grupo'] ?? '');

        if ($group === null) {
            return 'Ese grupo ya no existe.';
        }

        if ($group->status === GroupStatus::Cancelled) {
            return 'Ese grupo se canceló.';
        }

        if (! $context->allowsAny(SchedulingPermission::ScheduleView)) {
            return 'Ya no ves los horarios.';
        }

        return parent::unavailableReason($context, $message);
    }
}
