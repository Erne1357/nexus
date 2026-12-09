{{--
    «Oferta» durante la orden de selección (tarea 1.33; maqueta A con el orden en un drawer, como la B): el encabezado
    con la insignia de la selección y, en casillas con su rótulo, «Departamento», «Modalidad» y «Periodo»; la
    barra del turno pegada arriba (a quien carga el jefe, SEL-27, un aviso en su lugar, con «Orden de selección»); la barra de filtros («Materia o clave» y «Mis grupos de {periodo}» (no para la jefatura), «Grupos libres», «Todos los grupos») con la leyenda de
    los tipos de espacio; el horario por hora; el drawer del orden, el modal «Terminar mi carga» y el drawer del grupo.
    Se refresca cada 5 s mientras la selección está viva; ya terminada (decisión 8) no se refresca. Para la jefatura sin
    renglón en la cola el título es «Orden de selección», como su entrada del menú.
--}}
@php
    [$tone, $icon, $label] = match ($selection->status) {
        \App\Modules\Staffing\Enums\SelectionStatus::Published => ['neutral', 'o-calendar', 'Selección publicada'],
        \App\Modules\Staffing\Enums\SelectionStatus::ExtraRound => ['info', 'o-arrow-path', 'Ronda extra'],
        \App\Modules\Staffing\Enums\SelectionStatus::Finished => ['success', 'o-check-circle', 'Selección terminada'],
        default => ['info', 'o-clock', 'Selección en curso'],
    };
    $inQueue = $teacher !== null;
    $pickOptions = ($inQueue ? ['mios' => 'Mis grupos de '.$selection->term?->name] : []) + ['libres' => 'Grupos libres', 'todos' => 'Todos los grupos'];
@endphp
<div class="space-y-4" @if ($selection->status->isLive()) wire:poll.5s @endif data-testid="selection-offer">
    <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-3">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <h1 class="text-2xl font-bold leading-tight md:text-3xl">{{ $inQueue ? 'Oferta Académica' : 'Orden de selección' }}</h1>
            <x-core::status-badge :tone="$tone" :icon="$icon" :label="$label" />
        </div>
        <dl class="mb-1 flex flex-wrap gap-x-7 gap-y-1.5 text-sm leading-snug" data-testid="selection-meta">
            <div>
                <dt class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Departamento</dt>
                <dd class="text-secondary-muted"><b class="font-mono text-base-content">{{ $selection->department?->code }}</b> {{ $selection->department?->name }}</dd>
            </div>
            <div>
                <dt class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Modalidad</dt>
                <dd class="text-secondary-muted">{{ $selection->modality?->name }}</dd>
            </div>
            <div>
                <dt class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Periodo</dt>
                <dd class="text-secondary-muted">{{ $selection->term?->name }}</dd>
            </div>
        </dl>
    </div>

    @if ($headLoaded)
        {{-- SEL-27: quien carga el jefe no tiene turno: en lugar de la barra del turno, un aviso. --}}
        <div role="note" class="alert alert-info alert-soft items-start text-sm" data-testid="selection-head-loaded">
            <x-icon name="o-information-circle" class="mt-0.5 h-5 w-5" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">Tu carga la captura la jefatura de tu departamento</p>
                <p>No eliges en esta selección: tu jefe de departamento o el JPD te asignan tus grupos.</p>
            </div>
            <x-button label="Orden de selección" icon="o-queue-list" class="btn-ghost btn-sm whitespace-nowrap max-md:h-11" wire:click="$set('showOrder', true)" data-testid="selection-order-open" />
        </div>
    @else
        @include('staffing::offer.selection.turn-bar')
    @endif

    @include('staffing::offer.selection.prior-confirm')

    <div class="flex flex-wrap items-center gap-3" role="search" aria-label="Filtrar el horario">
        <div class="w-full md:w-64">
            <x-input wire:model.live.debounce.300ms="search" icon="o-magnifying-glass" placeholder="Materia o clave" aria-label="Buscar por materia o clave" clearable data-testid="selection-search" />
        </div>
        <div class="min-w-0 max-md:w-full">
            @include('staffing::shared.segmented-filter', [
                'label' => 'Grupos',
                'property' => 'picks',
                'options' => $pickOptions,
                'current' => $picks,
                'counts' => $pickCounts,
                'testid' => 'selection-picks',
                'stack' => true,
            ])
        </div>
        <p class="flex flex-wrap gap-x-3.5 gap-y-1 text-[12.5px] text-neutral md:ms-auto" aria-label="Tipos de espacio">
            <span class="inline-flex items-center gap-1"><x-icon name="o-book-open" class="h-3.5 w-3.5" aria-hidden="true" />Aula</span>
            <span class="inline-flex items-center gap-1"><x-icon name="o-computer-desktop" class="h-3.5 w-3.5" aria-hidden="true" />Sala de cómputo</span>
            <span class="inline-flex items-center gap-1"><x-icon name="o-beaker" class="h-3.5 w-3.5" aria-hidden="true" />Laboratorio</span>
        </p>
    </div>

    <div class="sr-only" role="status">{{ $shown }} {{ $shown === 1 ? 'grupo' : 'grupos' }}</div>

    @include('staffing::offer.selection.timetable', ['strips' => $strips, 'data' => $data, 'inQueue' => $inQueue, 'picks' => $picks, 'search' => $search])

    @include('staffing::offer.selection.order')

    @if ($inQueue)
        @include('staffing::offer.selection.finish')
    @endif

    <livewire:staffing::components.selection-group-drawer :selection-id="$selection->id" wire:key="selection-drawer-{{ $selection->id }}" />
</div>
