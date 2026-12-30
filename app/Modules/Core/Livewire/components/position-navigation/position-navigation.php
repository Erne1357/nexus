<?php

use App\Modules\Core\Actions\SwitchRole;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Navigation\PositionMenu;
use App\Modules\Core\Navigation\RecentPages;
use App\Modules\Core\Queries\HomeDestination;
use App\Modules\Core\Queries\RoleSummaryQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * El menú por puesto (MN-10, DESIGN.md «Navigation»): para quien no es admin, una columna de 288 px con el buscador, la
 * ficha del puesto, «Mi puesto» y «Mapa del campus» y las secciones de trabajo de PositionMenu. «Carga del semestre» va
 * plegada por etapa: «Ahora: …», el cierre y «Otras etapas» con su cifra, abierta si la pantalla actual está dentro. En
 * tableta es una franja de 64 px con el icono y el nombre de cada sección; en el celular, la hoja que abre la liebre. Abrir
 * y cerrar lo hace nexusShell (resources/js/app.js); buscar, el Alpine del propio menú. Con una sola sección o con la
 * personal no hay encabezado. La ficha lleva «Cambiar a <otro puesto>» con dos puestos (switchTo) y «Cambiar de puesto»
 * con tres o más, que abre el selector de la credencial (MN-11); los perfiles van separados: lo personal solo sale con el
 * perfil de docente o alumno. El admin y quien no tiene puesto activo usan core::components.navigation.
 */
new class extends Component
{
    /**
     * Nombre de la ruta de la pantalla; por omisión, la de la petición que pinta el layout.
     */
    #[Locked]
    public ?string $route = null;

    public function mount(RecentPages $recentPages, ?string $route = null): void
    {
        $this->route = $route ?? request()->route()?->getName();

        // Solo la página que se pidió cuenta como visita, no una ruta que llega dada (igual que el menú por áreas).
        if ($route === null && $this->route !== null) {
            $recentPages->remember($this->route, request()->getRequestUri());
        }
    }

    /**
     * Cambia al otro puesto desde la ficha (SwitchRole) y lleva a «Mi puesto» (MN-12).
     */
    public function switchTo(string $role, SwitchRole $switchRole, Actor $context): void
    {
        // Solo entre los puestos que tiene: el nombre no se convierte con el enum.
        $target = collect($context->heldRoles())->first(fn (Role $held): bool => $held->value === $role);

        if ($target === null) {
            return;
        }

        try {
            $switchRole->handle($target);
        } catch (AuthorizationException) {
            return;
        }

        $this->redirect(route('core.my-position'));
    }

    /**
     * @return array{position: string, unit: ?string, switch: ?array{mode: string, role: ?string, name: ?string}, myPosition: array{href: string, current: bool}, map: array{href: string, current: bool}, sections: list<array<string, mixed>>, headings: bool, bare: bool}
     */
    public function with(PositionMenu $menu, Actor $context, RoleSummaryQuery $summaries, HomeDestination $destination): array
    {
        $role = $context->activeRole();
        $summaryOf = $summaries->forHeldRoles($context);
        $summary = $role === null ? '' : ($summaryOf[$role->value] ?? $role->label());
        [$position, $unit] = array_pad(explode(' · ', $summary, 2), 2, null);

        $held = $context->heldRoles();
        $others = array_values(array_filter($held, fn (Role $held): bool => $held !== $role));
        $switch = match (true) {
            count($held) < 2 => null,
            count($held) === 2 && $others !== [] => [
                'mode' => 'direct',
                'role' => $others[0]->value,
                'name' => explode(' · ', $summaryOf[$others[0]->value] ?? $others[0]->label(), 2)[0],
            ],
            default => ['mode' => 'selector', 'role' => null, 'name' => null],
        };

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
            'switch' => $switch,
            'myPosition' => ['href' => route('core.my-position'), 'current' => $this->route === 'core.my-position'],
            // SEL-23: con el Inicio llevando a otra pantalla (la Oferta del docente en su orden), el mapa se pide con ?mapa=1.
            'map' => ['href' => $destination->urlFor($context) === null ? route('home') : route('home', [HomeDestination::MAP_QUERY => 1]), 'current' => $this->route === 'home'],
            // MN-07: en el mapa del campus el menú queda en la franja también en escritorio; la liebre abre la columna encima.
            'bare' => $this->route === 'home',
            'sections' => $sections,
            // Con una sola sección visible, o la personal, la lista va plana, sin encabezado.
            'headings' => count($sections) > 1,
        ];
    }
};
