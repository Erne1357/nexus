<?php

namespace App\Modules\Staffing\Notifications;

use App\Modules\Core\Notifications\NexusNotification;
use App\Modules\Core\Notifications\NotificationMessage;

/**
 * VC-02: llega al coordinador que hizo la observación cuando el jefe o el JPD la atienden. Solo por la campana
 * (VC-S4: sin correo); lleva a «Revisar la carga» de su carrera.
 */
final class LoadObservationResolved extends NexusNotification
{
    public function __construct(
        private readonly string $termId,
        private readonly string $modalityId,
        private readonly string $subjectName,
        private readonly string $resolverName,
    ) {}

    public static function typeKey(): string
    {
        return 'load-observation-resolved';
    }

    public static function typeLabel(): string
    {
        return 'Observación atendida';
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: 'Atendieron tu observación',
            body: "{$this->subjectName} · {$this->resolverName}",
            icon: 'o-check-circle',
            route: 'staffing.validation.career',
            termId: $this->termId,
            modalityId: $this->modalityId,
        );
    }
}
