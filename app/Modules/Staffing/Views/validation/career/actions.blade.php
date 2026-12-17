{{--
    El menú «Acciones ▾» de una materia en «Validar la carga» de la coordinadora (1.227; maqueta `coord-a`): «Dejar
    observación» (o «Editar la observación» si la suya sigue pendiente) y, si puede, «Cambiar quién la imparte» (GD-01).
    Es un menú de Alpine que cierra con Escape, al hacer clic fuera y al elegir. `$row` es un CareerLoadSubject; `$canTeach`
    viene de la página.
--}}
<div class="relative" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false" data-testid="subject-actions">
    <button type="button" class="btn btn-sm gap-1 max-md:h-11" aria-haspopup="menu" x-bind:aria-expanded="open" x-on:click="open = ! open" aria-label="Acciones de {{ $row->subject->name }}" data-testid="subject-actions-toggle">
        Acciones <x-icon name="o-chevron-down" class="h-4 w-4" aria-hidden="true" />
    </button>
    <ul x-show="open" x-cloak x-transition.opacity.duration.100ms role="menu" class="menu absolute end-0 top-full z-20 mt-1 w-60 rounded-box border border-base-300 bg-base-100 p-1 shadow-md">
        <li role="none">
            @if ($row->observation?->isPending())
                <button type="button" role="menuitem" class="min-h-9 max-md:min-h-11" wire:click="editObservation('{{ $row->observation->id }}')" x-on:click="open = false" data-testid="observation-badge-edit"><x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />Editar la observación</button>
            @else
                <button type="button" role="menuitem" class="min-h-9 max-md:min-h-11" wire:click="openObservation('{{ $row->subject->id }}')" x-on:click="open = false" data-testid="observe"><x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />Dejar observación</button>
            @endif
        </li>
        @if ($canTeach)
            <li role="none">
                <button type="button" role="menuitem" class="min-h-9 max-md:min-h-11" wire:click="openTeaching('{{ $row->subject->id }}')" x-on:click="open = false" data-testid="teaching-open"><x-icon name="o-building-office-2" class="h-4 w-4" aria-hidden="true" />Cambiar quién la imparte</button>
            </li>
        @endif
    </ul>
</div>
