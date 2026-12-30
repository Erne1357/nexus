<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Navigation\Navigation;

/**
 * Lo que dice la página de «no disponible» (MN-02, MN-06; tarea 1.204) cuando una pantalla del menú responde 403 porque está
 * cerrada por el periodo o por la etapa: el título de la pantalla, el motivo y, si el módulo lo sabe, cuándo abre y qué hacer
 * mientras. Un 403 de permiso, o una ruta que no es del menú, no tiene página propia: devuelve null.
 */
final class UnavailablePageQuery
{
    public const string STAGE_REASON = 'La carga académica no está disponible por ahora.';

    public function __construct(
        private readonly Navigation $navigation,
        private readonly AcademicLoadVisibility $visibility,
    ) {}

    /**
     * @return array{title: string, reason: string, hint: ?string}|null
     */
    public function for(?string $route, Actor $context): ?array
    {
        if ($route === null || $context->user() === null) {
            return null;
        }

        $item = $this->navigation->forRoute($route, $context);

        if ($item === null) {
            return null;
        }

        // Sin permiso para abrirla no se le dice ni cómo se llama la pantalla: la página de siempre.
        if (! $item->isPermittedTo($context)) {
            return null;
        }

        $closedByStage = $item->area === NavigationArea::CargaAcademica && AcademicLoadVisibility::isLoadRoute($route) && $this->visibility->closesFor($context, $route);

        // Un 403 de permiso (la entrada no es suya) conserva la página de siempre.
        if (! $closedByStage && ! $item->isVisibleTo($context)) {
            return null;
        }

        $reason = $item->whyUnavailable === null ? null : ($item->whyUnavailable)($context);
        $reason ??= $closedByStage ? self::STAGE_REASON : null;

        if ($reason === null) {
            return null;
        }

        return [
            'title' => $item->label,
            'reason' => $reason,
            'hint' => $item->unavailableMessage === null ? null : ($item->unavailableMessage)($context),
        ];
    }
}
