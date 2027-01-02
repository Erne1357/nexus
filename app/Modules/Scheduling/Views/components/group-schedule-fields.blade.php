{{--
    Los campos del horario de un grupo, compartidos por el cajón del editor de horarios (`scheduling::components.group-drawer`)
    y el cajón de «Validar la carga» y «Carga actual» (un módulo posterior en el mapa); sus estados y acciones
    son los del trait `EditsGroupSchedule`. Ver el detalle de cada sección en group-drawer.blade.php (D4, «Cajón del grupo»).
    - «Horario» (horas contra las de la materia, «Otro horario», un renglón por horario con días, inicio, fin y tipo).
    - «Cambiar un día» (plegado; solo si `changeDay`: necesita el cajón de la sesión del editor de horarios).
    - «Salón para todas las sesiones» (radios con `scheduling::editor.room-option`, buscador, préstamo HC-10) o, sin
      permiso para asignarlo, el salón de solo lectura con su motivo.
    - El error del validador (HC-01, HC-02) y el motivo de solo lectura. El pie con «Guardar» es de quien lo usa.
--}}
@props(['schedule', 'panel', 'rows', 'roomId', 'roomSearch', 'saved', 'focusDay' => null, 'changeDay' => true])
@php
    $readonly = ! $schedule['canEdit'];
    $done = $schedule['hours'] >= $panel['required'];
    $suggestions = $schedule['suggestions'];
    $current = $suggestions['current'] ?? null;
    $options = $suggestions === null ? [] : array_values(array_filter($suggestions['rooms'], fn (array $row): bool => $row['id'] !== ($current['id'] ?? null)));
    $results = $suggestions['results'] ?? [];
    $free = count(array_filter([...array_filter([$current]), ...$options], fn (array $row): bool => $row['state']['free']));
    $focus = collect($schedule['days'])->firstWhere('day', $focusDay);
    $shown = 3;
@endphp
    <div class="grid gap-5 px-5 pt-4 pb-5">
        @if ($schedule['editReason'])
            <div role="note" class="alert alert-soft flex items-start gap-2 text-sm" data-testid="group-schedule-reason">
                <x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{{ $schedule['editReason'] }}
            </div>
        @endif

        <section class="grid gap-2.5" aria-labelledby="group-schedule-title">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h3 id="group-schedule-title" class="text-base font-semibold">Horario</h3>
                <span @class(['inline-flex items-center gap-1 text-sm', 'text-success' => $done, 'text-warning' => ! $done]) data-testid="group-schedule-hours">
                    <x-icon :name="$done ? 'o-check-circle' : 'o-exclamation-triangle'" class="h-4 w-4" aria-hidden="true" />
                    <span><span class="font-mono">{{ $schedule['hours'] }}</span> de <span class="font-mono">{{ $panel['required'] }}</span> h</span>
                </span>
                @unless ($readonly)
                    <x-button label="Otro horario" icon="o-plus" class="btn-ghost btn-sm ms-auto -me-2" wire:click="addRow" data-testid="add-schedule-row" />
                @endunless
            </div>
            @foreach ($rows as $index => $row)
                <div class="grid gap-2.5 rounded-box border border-base-300 px-3 pt-2 pb-2.5" data-testid="schedule-row" wire:key="schedule-row-{{ $index }}">
                    <div class="flex flex-wrap items-end gap-x-2.5 gap-y-2">
                        <div class="grid gap-1">
                            <span class="text-[13px] font-medium" id="row-days-{{ $index }}">Días</span>
                            <span class="flex gap-1" role="group" aria-labelledby="row-days-{{ $index }}">
                                @foreach ($panel['grid']['days'] as $day)
                                    <button type="button" data-day-chip wire:click="toggleDay({{ $index }}, {{ $day['day'] }})" @disabled($readonly)
                                        aria-pressed="{{ in_array($day['day'], $row['days'], true) ? 'true' : 'false' }}" aria-label="{{ $day['name'] }}" title="{{ $day['name'] }}"
                                        class="btn btn-sm min-w-8 px-1.5 font-bold shadow-none aria-pressed:btn-primary not-aria-pressed:border-base-300 not-aria-pressed:bg-base-100 max-md:h-11 max-md:min-w-11">{{ $day['day'] === 6 ? 'Sá' : $day['short'] }}</button>
                                @endforeach
                            </span>
                        </div>
                        <x-select label="Inicio" wire:model.live="rows.{{ $index }}.starts_at" :options="array_map(fn (string $time): array => ['id' => $time, 'name' => \App\Modules\Core\Support\WeekGrid::clock($time)], $schedule['starts'])" class="select-sm w-24 font-mono" :disabled="$readonly" />
                        <x-select label="Fin" wire:model.live="rows.{{ $index }}.ends_at" :options="array_map(fn (string $time): array => ['id' => $time, 'name' => \App\Modules\Core\Support\WeekGrid::clock($time)], $schedule['ends'])" class="select-sm w-24 font-mono" :disabled="$readonly" />
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="join" role="group" aria-label="Tipo">
                            @foreach ($schedule['kinds'] as [$kind, $icon])
                                <button type="button" data-kind wire:click="$set('rows.{{ $index }}.kind', '{{ $kind->value }}')" @disabled($readonly)
                                    aria-pressed="{{ $row['kind'] === $kind->value ? 'true' : 'false' }}"
                                    class="btn btn-sm join-item gap-1.5 border-base-300 font-medium shadow-none aria-pressed:btn-primary not-aria-pressed:bg-base-100 max-md:h-11">
                                    <x-icon :name="$icon" class="h-4 w-4" aria-hidden="true" />{{ $kind->label() }}
                                </button>
                            @endforeach
                        </div>
                        @if (count($rows) > 1 && ! $readonly)
                            <x-button icon="o-trash" class="btn-ghost btn-sm btn-circle text-neutral" wire:click="removeRow({{ $index }})" aria-label="Quitar este horario" title="Quitar este horario" />
                        @endif
                    </div>
                    <p class="flex flex-wrap items-center gap-x-2 text-sm text-neutral">
                        <span data-testid="schedule-row-summary">{{ $schedule['summaries'][$index] }}</span>
                        @if (($roomId === '' || ! $schedule['canAssign']) && $schedule['rowRooms'][$index])
                            <span>· <x-core::room-link :code="$schedule['rowRooms'][$index]" :link="false" /></span>
                        @endif
                    </p>
                </div>
            @endforeach
        </section>

        @if ($changeDay && $schedule['days'] !== [])
            <details class="group rounded-box border border-base-300" data-testid="change-day" @if ($focus) open @endif
                x-on:toggle="if ($el.open && $wire.focusDay === null) $wire.$set('focusDay', {{ $schedule['days'][0]['day'] }}, false); if (! $el.open && $wire.focusDay !== null) $wire.$set('focusDay', null, false)">
                <summary class="flex cursor-pointer list-none items-center gap-2 rounded-box px-3 py-2.5 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
                    <x-icon name="o-chevron-right" class="h-4 w-4 transition-transform group-open:rotate-90" aria-hidden="true" />Cambiar un día
                    <span class="ms-auto text-sm font-normal text-neutral">{{ $focus ? $focus['name'] : 'Elija un día' }}</span>
                </summary>
                <div class="grid gap-2.5 border-t border-base-300 px-3 py-3">
                                                        <span class="flex flex-wrap items-center gap-1" role="group" aria-label="Día que cambia">
                        @foreach ($schedule['days'] as $day)
                            <button type="button" wire:click="$set('focusDay', {{ $day['day'] }})" aria-pressed="{{ $focusDay === $day['day'] ? 'true' : 'false' }}" aria-label="{{ $day['name'] }}" title="{{ $day['name'] }}"
                                class="btn btn-sm min-w-9 px-1.5 font-bold shadow-none aria-pressed:btn-primary not-aria-pressed:border-base-300 not-aria-pressed:bg-base-100 max-md:h-11 max-md:min-w-11">{{ $day['sessions'][0]['day'] }}</button>
                        @endforeach
                    </span>
                    @if ($focus)
                        @foreach ($focus['sessions'] as $session)
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-field bg-base-200 py-1.5 ps-3 pe-1.5">
                                <span class="flex flex-wrap items-center gap-x-1.5"><b class="font-medium">{{ $focus['name'] }}</b><span class="font-mono">{{ $session['hours'] }}</span>· {{ $session['kind'] }} · <x-core::room-link :id="$session['roomId']" :code="$session['room']" :link="false" /></span>
                                <x-button :label="($readonly ? 'Ver el ' : 'Cambiar solo el ').mb_strtolower($focus['name'])" icon-right="o-arrow-right" class="btn-ghost btn-sm" data-testid="change-day-open" data-drawer-switch
                                    x-on:click="close()" wire:click="$dispatchTo('scheduling::components.session-drawer', 'open-session', { id: '{{ $session['id'] }}' })" />
                            </div>
                        @endforeach
                    @endif
                </div>
            </details>
        @endif

        <section class="grid min-w-0 gap-2" aria-labelledby="group-room-title" data-testid="group-rooms">
            <h3 id="group-room-title" class="flex flex-wrap items-baseline justify-between gap-x-3 text-base font-semibold">
                Salón para todas las sesiones
                @if ($free > 0)
                    <span class="inline-flex items-center gap-1 text-sm font-normal text-success"><x-icon name="o-check-circle" class="h-4 w-4 self-center" aria-hidden="true" /><span class="font-mono">{{ $free }}</span> {{ $free === 1 ? 'libre' : 'libres' }} en todos sus días</span>
                @endif
            </h3>
            @if ($schedule['canAssign'])
                @if ($current === null && $options === [] && $results === [] && trim($roomSearch) === '')
                    <p class="text-sm text-neutral">Marque los días y las horas para ver los salones libres.</p>
                @else
                    <div class="grid gap-2" x-data="{ more: false }">
                        <div role="radiogroup" aria-labelledby="group-room-title" class="grid divide-y divide-base-300 overflow-hidden rounded-box border border-base-300">
                            @if ($saved['roomId'] === '' && $schedule['manyRooms'])
                                @include('scheduling::editor.room-option', ['row' => null, 'checked' => $roomId === '', 'loanNote' => null, 'hidden' => false])
                            @endif
                            @foreach ([...array_filter([$current]), ...$options] as $position => $row)
                                @include('scheduling::editor.room-option', ['row' => $row, 'checked' => $roomId === $row['id'], 'loanNote' => $roomId === $row['id'] ? $schedule['loanNote'] : null, 'hidden' => $position >= $shown && $roomId !== $row['id']])
                            @endforeach
                        </div>
                        @if (count($options) + ($current ? 1 : 0) > $shown)
                            <button type="button" class="btn btn-ghost btn-sm justify-self-start" x-show="! more" x-on:click="more = true" data-testid="group-rooms-more">
                                <x-icon name="o-chevron-down" class="h-4 w-4" aria-hidden="true" />Ver {{ count($options) + ($current ? 1 : 0) - $shown }} más
                            </button>
                        @endif
                    </div>
                    <x-input wire:model.live.debounce.400ms="roomSearch" icon="o-magnifying-glass" placeholder="Busque otro salón por clave" aria-label="Busque otro salón por clave" clearable />
                    @if (trim($roomSearch) !== '')
                        <div role="radiogroup" aria-label="Resultados de la búsqueda" class="grid divide-y divide-base-300 overflow-hidden rounded-box border border-base-300 empty:hidden" data-testid="group-room-results">
                            @foreach ($results as $row)
                                @include('scheduling::editor.room-option', ['row' => $row, 'checked' => $roomId === $row['id'], 'loanNote' => $roomId === $row['id'] ? $schedule['loanNote'] : null, 'hidden' => false])
                            @endforeach
                        </div>
                        @if ($results === [])
                            <p class="text-sm break-words text-neutral">Sin otros salones para «{{ trim($roomSearch) }}».</p>
                        @endif
                    @endif
                    @if ($schedule['selected'] && ! in_array($roomId, array_column([...array_filter([$current]), ...$options, ...$results], 'id'), true))
                        <p class="text-sm text-neutral">Elegido: <x-core::room-link :code="$schedule['selected']['code']" :link="false" />@if ($schedule['loanNote']) · {{ $schedule['loanNote'] }}@endif</p>
                    @endif
                @endif
            @else
                <div class="grid gap-1.5 rounded-box border border-base-300 bg-base-200 px-3 py-2.5" data-testid="group-room-readonly">
                    @php($rowRooms = array_values(array_unique(array_filter($schedule['rowRooms']))))
                    @if ($rowRooms === [])
                        <div><x-core::missing-chip label="Sin salón" /></div>
                    @else
                        <p class="flex flex-wrap items-center gap-2">@foreach ($rowRooms as $code)<x-core::room-link :code="$code" :link="false" class="font-mono font-semibold" />@endforeach</p>
                    @endif
                    @if ($schedule['roomReason'])
                        <p class="flex items-start gap-1.5 text-sm text-neutral"><x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{{ $schedule['roomReason'] }}.</p>
                    @endif
                </div>
            @endif
        </section>

        @error('schedule')
            <div role="alert" class="alert alert-error alert-soft flex items-start gap-2 text-sm" data-testid="group-schedule-error">
                <x-icon name="o-x-circle" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /><span class="min-w-0 break-words">{{ $message }}</span>
            </div>
        @enderror
    </div>
