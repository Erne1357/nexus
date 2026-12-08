<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Queries\HomeDestination;

/**
 * SEL-22: mientras un docente está en su orden de selección, su pantalla de llegada es la Oferta (`staffing.offer`) y no
 * el mapa. Desde que se publica la selección de su departamento y hasta que su renglón cierra, o la selección termina o se
 * cancela. Solo con el perfil activo de Docente; los de elección previa (SEL-16, sin turno) y quienes no tienen renglón
 * en el periodo de carga siguen en el mapa. Una consulta (más la del periodo de carga, que el Actor
 * recuerda); sin estado propio, así que no guarda nada entre peticiones (Octane).
 */
final class HomeDestinationQuery implements HomeDestination
{
    public function __construct(private readonly MySelectionTurnQuery $turns) {}

    public function urlFor(Actor $context): ?string
    {
        $user = $context->user();

        if ($user === null || ! $context->actsAsTeacher()) {
            return null;
        }

        $term = $context->loadTerm();

        return $term !== null && $this->turns->hasOpenEntry((string) $user->getKey(), $term) ? route('staffing.offer') : null;
    }
}
