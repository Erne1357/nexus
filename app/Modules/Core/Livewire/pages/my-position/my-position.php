<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Queries\PositionBoardQuery;
use App\Modules\Core\Support\HomePanels;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * «Mi puesto» (`/mi-puesto`, MN-12): la llegada de quien no es admin y el reemplazo de «Resumen» para él. Con el admin activo
 * redirige al Resumen. Con docente o alumno activo pinta su tablero de siempre (HomePanels, que ponen Staffing y Students);
 * con cualquier otro puesto, el tablero de PositionBoardQuery: avance, lo que le toca hoy, equipo y avisos. Es el perfil
 * activo quien decide, no los que tiene: la JPD con su perfil de docente ve el de docente.
 */
new #[Title('Mi puesto')] class extends Component
{
    public function mount(Actor $context): void
    {
        $role = $context->activeRole();

        if ($role !== null && ! $role->usesPositionMenu()) {
            $this->redirectRoute('core.summary', navigate: false);
        }
    }

    /**
     * @return array{panel: ?string, panelSubtitle: ?string, board: ?array<string, mixed>}
     */
    public function with(Actor $context, HomePanels $panels, PositionBoardQuery $query): array
    {
        $role = $context->activeRole();
        $panel = $role === null ? null : $panels->for($role);

        return [
            'panel' => $panel,
            'panelSubtitle' => $role === null ? null : $panels->subtitleFor($role),
            'board' => $panel === null ? $query->for($context) : null,
        ];
    }
};
