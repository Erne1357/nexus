<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Navigation\PositionMenu;
use App\Modules\Core\Queries\RoleSummaryQuery;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * El menú por puesto (MN-10, DESIGN.md «Navigation»): para quien no es admin, una columna de 288 px con el buscador, la
 * ficha del puesto, «Mi puesto» y «Mapa del campus» y las secciones de trabajo de PositionMenu. «Carga del semestre» va
 * plegada por etapa: «Ahora: …», el cierre y «Otras etapas» con su cifra, abierta si la pantalla actual está dentro. En
 * tableta es una franja de 64 px con el icono y el nombre de cada sección; en el celular, la hoja que abre la liebre. Abrir
 * y cerrar lo hace nexusShell (resources/js/app.js); buscar, el Alpine del propio menú. Con una sola sección o con la
 * personal no hay encabezado. El admin y quien no tiene puesto activo usan core::components.navigation.
 */
new class extends Component
{
    /**
     * Nombre de la ruta de la pantalla; por omisión, la de la petición que pinta el layout.
     */
    #[Locked]
    public ?string $route = null;

    public function mount(?string $route = null): void
    {
        $this->route = $route ?? request()->route()?->getName();
    }

    /**
     * @return array{position: string, unit: ?string, myPosition: array{href: string, current: bool}, map: array{href: string, current: bool}, sections: list<array<string, mixed>>, headings: bool, bare: bool}
     */
    public function with(PositionMenu $menu, Actor $context, RoleSummaryQuery $summaries): array
    {
        $role = $context->activeRole();
        $summary = $role === null ? '' : ($summaries->forHeldRoles($context)[$role->value] ?? $role->label());
        [$position, $unit] = array_pad(explode(' · ', $summary, 2), 2, null);

        $scopeKind = $menu->scopeKind($context);

        $sections = array_map(function (array $section) use ($scopeKind): array {
            $fold = $section['fold'];

            return $section + [
                'icon' => $section['section']->icon(),
                // La franja de la tableta nombra siempre; la sección personal no lleva encabezado en la columna (supuesto por confirmar).
                'name' => $section['label'] !== '' ? $section['label'] : 'Mi espacio',
                'railName' => $section['section']->railLabel($scopeKind),
                'closes' => $fold === null || $fold['closesAt'] === null ? null : 'Cierra el '.$fold['closesAt']->locale('es')->translatedFormat('l j \d\e F'),
                'restCount' => $fold === null ? 0 : array_sum(array_map(fn (array $group): int => count($group['entries']), $fold['rest'])),
            ];
        }, $menu->for($context, $this->route));

        return [
            'position' => $position,
            'unit' => $unit,
            'myPosition' => ['href' => route('core.summary'), 'current' => $this->route === 'core.summary'],
            'map' => ['href' => route('home'), 'current' => $this->route === 'home'],
            // MN-07: en el mapa del campus el menú queda en la franja también en escritorio; la liebre abre la columna encima.
            'bare' => $this->route === 'home',
            'sections' => $sections,
            // Con una sola sección visible, o la personal, la lista va plana, sin encabezado.
            'headings' => count($sections) > 1,
        ];
    }
};
