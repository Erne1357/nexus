{{--
    Los botones de una materia en «Validar la carga» del coordinador, iguales en la tabla y en la tarjeta: la observación (la
    abre, la edita o muestra que ya se atendió) y, si puede, «Imparte» (GD-01). `$row` es un CareerLoadSubject; `$canTeach`
    viene de la página.
--}}
@if ($row->observation)
    <button type="button" class="btn btn-sm max-md:h-11 max-md:w-full {{ $row->observation->isPending() ? 'btn-warning btn-soft' : 'btn-success btn-soft' }}"
        @if ($row->observation->isPending()) wire:click="editObservation('{{ $row->observation->id }}')" @else wire:click="openObservation('{{ $row->subject->id }}')" @endif data-testid="observation-badge">
        <x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />{{ $row->observation->kind->label() }}@unless ($row->observation->isPending()) · atendida @endunless
    </button>
@else
    <button type="button" class="btn btn-sm btn-ghost max-md:h-11 max-md:w-full max-md:border-base-300" wire:click="openObservation('{{ $row->subject->id }}')" aria-label="Observar {{ $row->subject->name }}" data-testid="observe">
        <x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />Observación
    </button>
@endif
@if ($canTeach)
    <button type="button" class="btn btn-sm btn-ghost max-md:h-11 max-md:w-full max-md:border-base-300" wire:click="openTeaching('{{ $row->subject->id }}')" aria-label="Departamento que imparte {{ $row->subject->name }}" data-testid="teaching-open">
        <x-icon name="o-building-office-2" class="h-4 w-4" aria-hidden="true" />Imparte
    </button>
@endif
