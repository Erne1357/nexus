{{--
    La lista de choques de «Reglas de la carga»: búsqueda, segmentado por estado, «solo con excepciones», las
    reglas por familia y, plegadas, las que no se configuran (HC-14 a HC-21 y umbrales del código).
--}}
@php
    $stateTone = ['blocks' => 'error', 'warns' => 'warning', 'off' => 'neutral'];
    $stateIcon = ['blocks' => 'o-no-symbol', 'warns' => 'o-exclamation-triangle', 'off' => 'o-minus-circle'];
    $familyIcon = ['teachers' => 'o-user', 'rooms' => 'o-building-office', 'groups' => 'o-user-group', 'structure' => 'o-squares-2x2'];
    $segments = ['' => ['Todas', $list['counts']['all']], 'blocks' => ['Bloquea', $list['counts']['blocks']], 'warns' => ['Avisa', $list['counts']['warns']], 'off' => ['Apagado', $list['counts']['off']]];
@endphp
<section aria-label="Choques" data-testid="rules-list">
    <div class="mb-3 space-y-3">
        <x-input wire:model.live.debounce.300ms="search" icon="o-magnifying-glass" clearable aria-label="Buscar una regla" placeholder="Clave o nombre de la regla" />
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <div role="group" aria-label="Estado" class="join">
                @foreach ($segments as $value => [$label, $n])
                    <button type="button" wire:click="$set('stateFilter', '{{ $value }}')" @class(['btn btn-sm join-item max-md:min-h-11', 'btn-active' => $stateFilter === $value]) aria-pressed="{{ $stateFilter === $value ? 'true' : 'false' }}">
                        {{ $label }} <span class="font-mono">{{ $n }}</span>
                    </button>
                @endforeach
            </div>
            <x-checkbox wire:model.live="onlyExceptions" label="Solo con excepciones" />
        </div>
    </div>

    @forelse ($list['groups'] as $group)
        <div class="mb-4">
            <h3 class="mb-1 flex items-center gap-2 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">
                <x-icon :name="$familyIcon[$group['family']->value]" class="h-4 w-4" aria-hidden="true" />
                {{ $group['family']->label() }}
                <span class="font-mono">{{ count($group['rules']) }}</span>
            </h3>
            <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100">
                @foreach ($group['rules'] as $row)
                    <li>
                        <button type="button" wire:click="pickRule('{{ $row->id }}')" x-on:click="$wire.showDrawer = window.innerWidth < 1024"
                            @class(['flex w-full items-start gap-3 px-3 py-2.5 text-start max-md:min-h-11 hover:bg-base-200', 'bg-base-200' => $rule === $row->id])
                            @if ($rule === $row->id) aria-current="true" @endif data-testid="rule-row-{{ $row->id }}">
                            <span class="w-14 shrink-0 font-mono text-sm font-semibold">{{ $row->id }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium">{{ $row->label }}
                                    @if ($row->isNew)<x-core::status-badge tone="primary" icon="" label="Nuevo" class="ms-1" />@endif
                                </span>
                                @if ($row->parameterSummary !== '' || $row->exceptions > 0)
                                    <span class="block text-[12.5px] text-neutral">{{ $row->parameterSummary }}{{ $row->parameterSummary !== '' && $row->exceptions > 0 ? ' · ' : '' }}{{ $row->exceptions > 0 ? $row->exceptions.($row->exceptions === 1 ? ' excepción' : ' excepciones') : '' }}</span>
                                @endif
                            </span>
                            @if ($row->lock)
                                <x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0 text-neutral" aria-hidden="true" />
                                <span class="sr-only">{{ $row->lock->isPhysical() ? 'Candado físico' : 'Candado de lineamiento' }}</span>
                            @endif
                            <x-core::status-badge :tone="$stateTone[$row->state->value]" :icon="$stateIcon[$row->state->value]" :label="$row->state->label()" />
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center" data-testid="rules-empty">
            <p class="font-semibold">Ninguna regla coincide.</p>
            <p class="mt-1 text-sm text-neutral">Cambia la búsqueda o el estado.</p>
            <button type="button" class="btn btn-sm btn-ghost mt-3" wire:click="clearFilters">Quitar filtros</button>
        </div>
    @endforelse

    @include('scheduling::rules.process-rules')
</section>
