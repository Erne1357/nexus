<?php

namespace App\Modules\AcademicLoad\Queries;

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\CurrentLoadMoment;
use App\Modules\Core\Authorization\LoadMoment;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermStage;
use Carbon\CarbonImmutable;

/**
 * En qué etapa va la carga del jefe de departamento o del JPD (MN-10, MN-06): los estados de las cargas de su alcance en su
 * periodo de carga (los mismos que LoadStagesQuery), el grupo del menú que va arriba por cada uno y la fecha de cierre más
 * próxima del calendario del periodo para esas etapas. Con cargas en estados distintos junta los grupos y nombra primero el
 * estado menos avanzado (supuesto por confirmar). Los estados salen de LoadStagesQuery, que ya los leyó para las etapas del menú
 * (AcademicLoadVisibility), y el momento se calcula una vez por petición. `scoped`.
 */
final class CurrentLoadMomentQuery implements CurrentLoadMoment
{
    /** @var array<string, ?LoadMoment> por usuario, perfil y periodo; `scoped` (Octane): vale para una petición */
    private array $memo = [];

    public function __construct(private readonly LoadStagesQuery $stages) {}

    /**
     * Olvida los momentos leídos: al terminar cada petición (RequestHandled), también sin Octane.
     */
    public function forget(): void
    {
        $this->memo = [];
    }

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

        // El menú, el tablero y el encabezado lo piden en la misma petición: se calcula una vez.
        $key = implode('|', [$context->user()?->getKey(), $role->value, $term->getKey()]);

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        return $this->memo[$key] = $this->moment($context, $term);
    }

    private function moment(Actor $context, Term $term): ?LoadMoment
    {
        $statuses = $this->stages->statuses($context, $term);

        if ($statuses->isEmpty()) {
            return null;
        }

        $ordered = array_values(array_filter(LoadStatus::cases(), fn (LoadStatus $status): bool => $statuses->contains($status)));
        $groups = array_map(fn (LoadStatus $status): NavigationGroup => $status->menuGroup(), $ordered);
        $topGroups = array_values(array_filter(NavigationGroup::cases(), fn (NavigationGroup $group): bool => in_array($group, $groups, true)));

        $end = $this->closesOn($context, $term, array_values(array_unique(array_map(fn (LoadStatus $status): string => $status->calendarStage()->value, $ordered))));

        return new LoadMoment(
            statusLabels: array_map(fn (LoadStatus $status): string => $status->label(), $ordered),
            topGroups: $topGroups,
            closesAt: $end,
        );
    }

    /**
     * El cierre más próximo de las etapas, por modalidad del puesto: la ventana propia de la modalidad reemplaza a la general
     * (TermStage) y las de otras modalidades no cuentan. Una ventana que ya terminó no dice cuándo cierra: «Cierra el» con
     * una fecha pasada confunde (MN-10).
     *
     * @param  list<string>  $stages
     */
    private function closesOn(Actor $context, Term $term, array $stages): ?CarbonImmutable
    {
        $modalityIds = $context->modalities()->modelKeys();

        $rows = TermStage::query()
            ->where('term_id', $term->getKey())
            ->whereIn('stage', $stages)
            ->where(fn ($query) => $query->whereNull('modality_id')->orWhereIn('modality_id', $modalityIds))
            ->get();

        $today = CarbonImmutable::today(config('app.timezone'));
        $ends = [];

        foreach ($modalityIds === [] ? [null] : $modalityIds as $modalityId) {
            foreach ($stages as $stage) {
                $forStage = $rows->filter(fn (TermStage $row): bool => $row->stage->value === $stage);
                $own = $forStage->filter(fn (TermStage $row): bool => $modalityId !== null && $row->modality_id === $modalityId);
                $window = $own->isNotEmpty() ? $own : $forStage->filter(fn (TermStage $row): bool => $row->modality_id === null);

                foreach ($window as $row) {
                    if ($row->ends_on->greaterThanOrEqualTo($today)) {
                        $ends[] = CarbonImmutable::parse($row->ends_on);
                    }
                }
            }
        }

        return $ends === [] ? null : collect($ends)->sort()->first();
    }
}
