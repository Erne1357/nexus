<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Authorization\Actor;

/**
 * El Inicio por omisión: el mapa para todos, mientras ningún módulo diga otra cosa (HomeDestination).
 */
final class NoHomeDestination implements HomeDestination
{
    public function urlFor(Actor $context): ?string
    {
        return null;
    }
}
