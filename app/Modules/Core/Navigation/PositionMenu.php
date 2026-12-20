<?php

namespace App\Modules\Core\Navigation;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\CurrentLoadMoment;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\ScopeKind;
use App\Modules\Core\Enums\WorkSection;
use Carbon\CarbonImmutable;

/**
 * El menú por puesto (MN-10, MN-11): acomoda por secciones de trabajo las entradas que Navigation::visibleByArea() ya
 * filtra, sin volver a evaluar permisos, así que siguen aplicando MN-02, MN-05, MN-06, MN-08 y MN-09. Las entradas
 * personales (`Personal`) salen solo con el puesto activo de docente o alumno, y con ese puesto solo salen ellas (MN-11).
 * «Carga del semestre» se pliega por etapa si el puesto ve la etapa de su carga (CurrentLoadMoment, MN-06). Es `scoped`:
 * depende del puesto activo.
 */
final readonly class PositionMenu
{
    public function __construct(
        private Navigation $navigation,
        private CurrentLoadMoment $moment,
    ) {}

    /**
     * Las secciones del puesto activo en el orden de WorkSection, solo las que tienen entradas. `fold` es null salvo en
     * «Carga del semestre» con etapa: `now` son los estados («Ahora: …»), `closesAt` el cierre de su ventana, `rest` las
     * entradas de las demás etapas por grupo y `open` si la pantalla actual (`$route`) está dentro de ellas. En una sección
     * plegada, `entries` son las de los grupos de arriba y las que no tienen grupo; sin plegado, todas.
     *
     * @return list<array{section: WorkSection, label: string, entries: list<MenuEntry>, fold: ?array{now: list<string>, closesAt: ?CarbonImmutable, rest: list<array{group: NavigationGroup, entries: list<MenuEntry>}>, open: bool}}>
     */
    public function for(Actor $context, ?string $route): array
    {
        $role = $context->activeRole();

        if ($role === null) {
            return [];
        }

        $personal = $role->isPersonalProfile();
        $bySection = [];

        foreach ($this->navigation->visibleByArea($context) as $area) {
            foreach ($area['groups'] as $group) {
                foreach ($group['entries'] as $entry) {
                    // «Mi puesto» es el Inicio de quien usa este menú (MN-12): su «Resumen» solo lo redirigiría allá.
                    if ($entry->item->route === 'core.summary') {
                        continue;
                    }

                    $section = $entry->item->section();

                    if (($section === WorkSection::Personal) === $personal) {
                        $bySection[$section->value][] = $entry;
                    }
                }
            }
        }

        $scope = $this->scopeKind($context);
        $sections = [];

        foreach (WorkSection::cases() as $section) {
            $entries = $bySection[$section->value] ?? [];

            if ($entries === []) {
                continue;
            }

            $fold = $section === WorkSection::CargaSemestre ? $this->fold($context, $entries, $route) : null;

            $sections[] = [
                'section' => $section,
                'label' => $section->label($scope),
                'entries' => $fold['top'] ?? $entries,
                'fold' => $fold === null ? null : ['now' => $fold['now'], 'closesAt' => $fold['closesAt'], 'rest' => $fold['rest'], 'open' => $fold['open']],
            ];
        }

        return $sections;
    }

    /**
     * El alcance del puesto activo, para nombrar «Mi departamento», «Mi carrera» o «Institución»: de carrera si alguno de
     * sus nombramientos lleva `career_id`; si no, de unidad si lleva `org_unit_id`; si no, de todo el instituto. Admin,
     * Subdirección y directivo son de todo el instituto aunque su nombramiento lleve una unidad (decisión del plan).
     */
    public function scopeKind(Actor $context): ScopeKind
    {
        $role = $context->activeRole();

        if ($role === null || $role->isInstitutional()) {
            return ScopeKind::Institution;
        }

        $scopes = $context->heldScopes($role);

        return match (true) {
            $scopes->contains(fn ($scope): bool => $scope->career_id !== null) => ScopeKind::Career,
            $scopes->contains(fn ($scope): bool => $scope->org_unit_id !== null) => ScopeKind::Unit,
            default => ScopeKind::Institution,
        };
    }

    /**
     * El plegado de «Carga del semestre», o null si no aplica: sin momento de la carga o sin entradas fuera de los grupos de
     * arriba.
     *
     * @param  list<MenuEntry>  $entries
     * @return array{top: list<MenuEntry>, now: list<string>, closesAt: ?CarbonImmutable, rest: list<array{group: NavigationGroup, entries: list<MenuEntry>}>, open: bool}|null
     */
    private function fold(Actor $context, array $entries, ?string $route): ?array
    {
        $moment = $this->moment->of($context);

        if ($moment === null) {
            return null;
        }

        $top = [];
        $byGroup = [];

        foreach ($entries as $entry) {
            $group = $entry->item->group;

            if ($group === null || in_array($group, $moment->topGroups, true)) {
                $top[] = $entry;
            } else {
                $byGroup[$group->value][] = $entry;
            }
        }

        // Sin entradas arriba la sección saldría vacía: se muestra sin plegar.
        if ($byGroup === [] || $top === []) {
            return null;
        }

        $rest = [];
        $open = false;

        foreach (NavigationGroup::cases() as $group) {
            if (isset($byGroup[$group->value])) {
                $rest[] = ['group' => $group, 'entries' => $byGroup[$group->value]];
                $open = $open || ($route !== null && array_filter($byGroup[$group->value], fn (MenuEntry $entry): bool => $entry->item->owns($route)) !== []);
            }
        }

        return ['top' => $top, 'now' => $moment->statusLabels, 'closesAt' => $moment->closesAt, 'rest' => $rest, 'open' => $open];
    }
}
