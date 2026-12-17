<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\Enums\NavigationGroup;
use Carbon\CarbonImmutable;

/**
 * La etapa en que va la carga del puesto activo (MN-10, supuesto por confirmar para varias cargas en estados distintos).
 */
final readonly class LoadMoment
{
    /**
     * @param  list<string>  $statusLabels  nombres de los estados, sin repetir, del menos al más avanzado («Ahora: …»)
     * @param  list<NavigationGroup>  $topGroups  grupos de Carga académica que van arriba, en el orden de NavigationGroup
     * @param  CarbonImmutable|null  $closesAt  el fin más próximo de las ventanas del calendario de esas etapas; null sin ventana
     */
    public function __construct(
        public array $statusLabels,
        public array $topGroups,
        public ?CarbonImmutable $closesAt = null,
    ) {}
}
