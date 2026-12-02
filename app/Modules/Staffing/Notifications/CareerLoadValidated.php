<?php

namespace App\Modules\Staffing\Notifications;

use App\Modules\Core\Notifications\NexusNotification;
use App\Modules\Core\Notifications\NotificationMessage;

/**
 * VC-01: llega al jefe del departamento y al JPD cuando la coordinación de una carrera valida su carga y el departamento
 * tiene grupos u observaciones en ella. Solo por la campana (VC-S4: sin correo ni aviso de puesto); lleva a «Validar
 * carga» del departamento, ya en ese departamento y, si tiene observaciones pendientes, filtrada a ellas.
 */
final class CareerLoadValidated extends NexusNotification
{
    public function __construct(
        private readonly string $termId,
        private readonly string $modalityId,
        private readonly string $careerCode,
        private readonly int $pending,
        private readonly string $departmentCode = '',
    ) {}

    public static function typeKey(): string
    {
        return 'career-load-validated';
    }

    public static function typeLabel(): string
    {
        return 'Carga validada por la coordinación';
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: "La coordinación de {$this->careerCode} validó la carga",
            body: match (true) {
                $this->pending === 0 => 'Sin observaciones pendientes.',
                $this->pending === 1 => '1 observación pendiente.',
                default => "{$this->pending} observaciones pendientes.",
            },
            icon: 'o-clipboard-document-check',
            route: 'staffing.validation.department',
            parameters: array_filter([
                'depto' => $this->departmentCode,
                'revision' => $this->pending > 0 ? 'con-observacion' : '',
            ], fn (string $value): bool => $value !== ''),
            termId: $this->termId,
            modalityId: $this->modalityId,
        );
    }
}
