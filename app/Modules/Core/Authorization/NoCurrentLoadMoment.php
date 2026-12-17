<?php

namespace App\Modules\Core\Authorization;

/**
 * Sin el módulo de la carga no hay cargas ni etapa: el menú por puesto no pliega nada (MN-10).
 */
final class NoCurrentLoadMoment implements CurrentLoadMoment
{
    public function of(Actor $context): ?LoadMoment
    {
        return null;
    }

    public function forget(): void {}
}
