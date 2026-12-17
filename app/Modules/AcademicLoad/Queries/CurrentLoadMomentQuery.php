<?php

namespace App\Modules\AcademicLoad\Queries;

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\CurrentLoadMoment;
use App\Modules\Core\Authorization\LoadMoment;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Models\TermStage;
use Carbon\CarbonImmutable;

/**
 * En qué etapa va la carga del jefe de departamento o del JPD (MN-10, MN-06): los estados de las cargas de su alcance en su
 * periodo de carga (los mismos que LoadStagesQuery), el grupo del menú que va arriba por cada uno y la fecha de cierre más
 * próxima del calendario del periodo para esas etapas. Con cargas en estados distintos junta los grupos y nombra primero el
 * estado menos avanzado (supuesto por confirmar). Dos consultas como mucho.
 */
final class CurrentLoadMomentQuery implements CurrentLoadMoment
{
    public function __construct(private readonly LoadStagesQuery $stages) {}

    public function of(Actor $context): ?LoadMoment
    {
        $role = $context->activeRole();

        if ($role === null || ! in_array($role, AcademicLoadVisibility::HEADS, true)) {
            return null;
        }

        $term = $context->loadTerm();

        if ($term === null) {
            return null;
        }

        $statuses = $this->stages->statuses($context, $term);

        if ($statuses->isEmpty()) {
            return null;
        }

        $ordered = array_values(array_filter(LoadStatus::cases(), fn (LoadStatus $status): bool => $statuses->contains($status)));
        $groups = array_map(fn (LoadStatus $status): NavigationGroup => $status->menuGroup(), $ordered);
        $topGroups = array_values(array_filter(NavigationGroup::cases(), fn (NavigationGroup $group): bool => in_array($group, $groups, true)));

        $end = TermStage::query()
            ->where('term_id', $term->getKey())
            ->whereIn('stage', array_values(array_unique(array_map(fn (LoadStatus $status): string => $status->calendarStage()->value, $ordered))))
            // Una ventana que ya terminó no dice cuándo cierra: «Cierra el» con una fecha pasada confunde (MN-10).
            ->whereDate('ends_on', '>=', CarbonImmutable::now()->toDateString())
            ->min('ends_on');

        return new LoadMoment(
            statusLabels: array_map(fn (LoadStatus $status): string => $status->label(), $ordered),
            topGroups: $topGroups,
            closesAt: $end === null ? null : CarbonImmutable::parse($end),
        );
    }
}
