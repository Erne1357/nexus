{{--
    La lista de documentos de «Lineamientos» (L1, L2, L5): búsqueda, segmentado por vigencia y los documentos del TecNM
    agrupados por departamento del ITCJ, con su insignia de oficial o copia no oficial y la de vigencia. «Solo pendientes»
    (1.210) deja los que tienen artículos no cubiertos o por revisar; el plan está en docs/plan/lineamientos-pendientes.md.
--}}
@php
    $segments = ['' => ['Todos', $guidelineList['counts']['all']], 'current' => ['Vigentes', $guidelineList['counts']['current']], 'to_confirm' => ['Por confirmar', $guidelineList['counts']['toConfirm']], 'superseded' => ['Sustituidos', $guidelineList['counts']['superseded']]];
@endphp
<section aria-label="Documentos" data-testid="guidelines-list">
    <div class="mb-3 space-y-3">
        <x-input wire:model.live.debounce.300ms="guidelineSearch" icon="o-magnifying-glass" clearable aria-label="Buscar un lineamiento" placeholder="Documento, artículo o tema" />
        <div role="group" aria-label="Vigencia" class="join flex-wrap">
            @foreach ($segments as $value => [$label, $n])
                <button type="button" wire:click="$set('validityFilter', '{{ $value }}')" @class(['btn btn-sm join-item max-md:min-h-11', 'btn-active' => $validityFilter === $value]) aria-pressed="{{ $validityFilter === $value ? 'true' : 'false' }}" data-testid="validity-{{ $value === '' ? 'all' : str_replace('_', '-', $value) }}">
                    {{ $label }} <span class="font-mono">{{ $n }}</span>
                </button>
            @endforeach
        </div>
        <div data-testid="pending-toggle">
            <x-checkbox wire:model.live="onlyPending" :label="'Solo con pendientes ('.$guidelineList['counts']['pending'].')'" hint="Documentos con artículos que Nexus aún no cubre o que están por revisar" />
        </div>
    </div>

    @forelse ($guidelineList['groups'] as $group)
        <div class="mb-4">
            <h3 class="mb-1 flex items-center gap-2 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">
                {{ $group['department'] }}
                <span class="font-mono">{{ count($group['documents']) }}</span>
            </h3>
            <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100">
                @foreach ($group['documents'] as $row)
                    <li>
                        <button type="button" wire:click="pickDocument('{{ $row['slug'] }}')" x-on:click="$wire.showDrawer = window.innerWidth < 1024"
                            @class(['flex w-full flex-col gap-1.5 px-3 py-2.5 text-start max-md:min-h-11 hover:bg-base-200', 'bg-base-200' => $document === $row['slug']])
                            @if ($document === $row['slug']) aria-current="true" @endif data-testid="guideline-row-{{ $row['slug'] }}">
                            <span class="text-sm font-medium">{{ $row['title'] }}</span>
                            <span class="flex flex-wrap items-center gap-1.5">
                                @include('scheduling::rules.guideline-badges', ['row' => $row])
                                <span class="text-[12.5px] text-neutral">{{ $row['articleCount'] }} {{ $row['articleCount'] === 1 ? 'artículo' : 'artículos' }}@if ($row['pendingCount'] > 0) · {{ $row['pendingCount'] }} {{ $row['pendingCount'] === 1 ? 'pendiente' : 'pendientes' }}@endif</span>
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center" data-testid="guidelines-empty">
            <p class="font-semibold">Ningún documento coincide.</p>
            <p class="mt-1 text-sm text-neutral">Cambia la búsqueda, la vigencia o «Solo con pendientes».</p>
        </div>
    @endforelse
</section>
