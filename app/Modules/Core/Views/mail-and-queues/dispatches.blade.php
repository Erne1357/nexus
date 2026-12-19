{{--
    La pestaña «Envíos» de «Correos y colas» (1.162, CE-03), maqueta A: los envíos del catálogo en una tabla agrupada por
    área, cada uno con su tipo, a quién llega, su último envío, su interruptor y el botón «Información» (drawer). Los
    interruptores son de quien administra la cuenta de envío (`$canManageSending`); los demás los ven deshabilitados.
    Debajo de 768 px la tabla cede su lugar a renglones apilados, que no repiten los data-testid de la tabla.
    Espera $groups, $counts, $areaTotals, $areaOn, $kindOptions, $stateOptions y $canManageSending.
--}}
@php
    $typeTone = fn (\App\Modules\Core\Mail\Dispatch\MailDispatch $dispatch): string => match ($dispatch->kind) {
        \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Manual => 'neutral',
        \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Automatic => 'info',
        \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Scheduled => 'warning',
    };
    $typeLabel = fn (\App\Modules\Core\Mail\Dispatch\MailDispatch $dispatch): string => $dispatch->kind === \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Scheduled && $dispatch->schedule !== null
        ? $dispatch->kind->label().' · '.mb_strtolower($dispatch->schedule)
        : $dispatch->kind->label();
    $stamp = fn (?\Carbon\CarbonImmutable $at): string => $at === null ? '' : $at->translatedFormat('j M Y · H:i');
@endphp

<p class="mb-3 text-base font-semibold" data-testid="dispatch-count">{{ $counts['on'] }} de {{ $counts['total'] }} encendidos</p>

<x-core::catalog-toolbar narrow>
    <x-slot:search>
        <x-input wire:model.live.debounce.300ms="dispatchSearch" placeholder="Buscar envío" aria-label="Buscar envíos" icon="o-magnifying-glass" clearable />
    </x-slot:search>

    <x-select wire:model.live="dispatchKind" aria-label="Tipo" :options="$kindOptions" placeholder="Tipo" />
    <x-select wire:model.live="dispatchState" aria-label="Estado del interruptor" :options="$stateOptions" placeholder="Estado" />
</x-core::catalog-toolbar>

<div class="overflow-x-auto rounded-box border border-base-300 bg-base-100" data-testid="dispatches-table">
    <table class="table max-md:hidden [&_td]:px-3 [&_td]:py-2.5 [&_th]:px-3 [&_th]:text-[11.5px] [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-[0.09em] [&_th]:text-secondary-muted [&_thead]:bg-secondary/40">
        <thead>
            <tr>
                <th>Envío</th>
                <th>Tipo</th>
                <th>A quién</th>
                <th>Último envío</th>
                <th>Encendido</th>
                <th><span class="sr-only">Información</span></th>
            </tr>
        </thead>
        @foreach ($groups as $area => $rows)
            <tbody wire:key="dispatch-area-{{ $loop->index }}" data-testid="dispatch-area-{{ $loop->index }}">
                <tr class="bg-base-200/60">
                    <th colspan="6" class="py-2! normal-case!">
                        <span class="text-[11.5px] font-semibold uppercase tracking-[0.09em]">{{ $area }}</span>
                        <span class="ms-2 text-xs font-normal tracking-normal text-neutral">{{ $areaOn[$area] }} de {{ $areaTotals[$area] }} encendidos</span>
                    </th>
                </tr>
                @foreach ($rows as $row)
                    @php($dispatch = $row['dispatch'])
                    <tr wire:key="dispatch-{{ $dispatch->key }}" data-testid="dispatch-{{ $dispatch->key }}">
                        <td class="max-w-md">
                            <span class="block font-semibold">{{ $dispatch->name }}</span>
                            <span class="block text-xs text-neutral">{{ $dispatch->trigger }}</span>
                        </td>
                        <td><x-core::status-badge :tone="$typeTone($dispatch)" :label="$typeLabel($dispatch)" icon="" /></td>
                        <td class="max-w-xs text-sm">{{ $dispatch->recipients }}</td>
                        <td class="whitespace-nowrap text-sm">
                            @if ($row['lastSentAt'])
                                <span class="block tabular-nums">{{ $stamp($row['lastSentAt']) }}</span>
                                <button type="button" class="link block text-xs tabular-nums text-neutral" wire:click="showMailOf('{{ $dispatch->key }}')" data-testid="mail-of-{{ $dispatch->key }}">{{ $row['sentLast30Days'] }} en 30 días</button>
                            @else
                                <span class="text-neutral">Nunca</span>
                            @endif
                        </td>
                        <td>
                            <x-toggle id="switch-{{ $dispatch->key }}" :checked="$row['enabled']" :disabled="! $canManageSending" wire:click="toggle('{{ $dispatch->key }}', {{ $row['enabled'] ? 'false' : 'true' }})" aria-label="{{ $dispatch->name }}" data-testid="switch-{{ $dispatch->key }}" />
                        </td>
                        <td class="text-end">
                            <x-button icon="o-information-circle" class="btn-ghost btn-sm btn-circle" wire:click="openInfo('{{ $dispatch->key }}')" aria-label="Información de {{ $dispatch->name }}" data-testid="info-{{ $dispatch->key }}" />
                        </td>
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>

    <div class="md:hidden" data-testid="dispatch-cards">
        @foreach ($groups as $area => $rows)
            <section wire:key="dispatch-card-area-{{ $loop->index }}" aria-label="{{ $area }}">
                <h3 class="border-y border-base-300 bg-base-200/60 px-4 py-2 text-[11.5px] font-semibold uppercase tracking-[0.09em] first:border-t-0">
                    {{ $area }}
                    <span class="ms-1 text-xs font-normal normal-case tracking-normal text-neutral">{{ $areaOn[$area] }} de {{ $areaTotals[$area] }} encendidos</span>
                </h3>
                <ul class="divide-y divide-base-300">
                    @foreach ($rows as $row)
                        @php($dispatch = $row['dispatch'])
                        <li wire:key="dispatch-card-{{ $dispatch->key }}" class="space-y-1.5 px-4 py-3">
                            <div class="flex items-start gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold">{{ $dispatch->name }}</p>
                                    <p class="text-xs text-neutral">{{ $dispatch->trigger }}</p>
                                </div>
                                <x-toggle id="switch-card-{{ $dispatch->key }}" :checked="$row['enabled']" :disabled="! $canManageSending" wire:click="toggle('{{ $dispatch->key }}', {{ $row['enabled'] ? 'false' : 'true' }})" aria-label="{{ $dispatch->name }}" />
                                <x-button icon="o-information-circle" class="btn-ghost btn-sm btn-circle max-md:size-11" wire:click="openInfo('{{ $dispatch->key }}')" aria-label="Información de {{ $dispatch->name }}" />
                            </div>
                            <x-core::status-badge :tone="$typeTone($dispatch)" :label="$typeLabel($dispatch)" icon="" />
                            <p class="text-sm">{{ $dispatch->recipients }}</p>
                            <p class="text-sm tabular-nums text-neutral">
                                @if ($row['lastSentAt'])
                                    {{ $stamp($row['lastSentAt']) }} · <button type="button" class="link" wire:click="showMailOf('{{ $dispatch->key }}')">{{ $row['sentLast30Days'] }} en 30 días</button>
                                @else
                                    Nunca
                                @endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>

    @if ($groups === [])
        <p class="px-4 py-6 text-center text-neutral" data-testid="dispatches-empty">Ningún envío coincide con la búsqueda.</p>
    @endif
</div>

<x-drawer wire:model.live="showInfo" right close-on-escape class="w-full max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="dispatch-info-title" data-testid="dispatch-info-drawer">
    @if ($info)
        @include('core::mail-and-queues.dispatch-info', ['info' => $info])
    @endif
</x-drawer>
