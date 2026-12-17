{{--
    El cajón del grupo (D4, «Cajón del grupo», variante A: maqueta `.impeccable/mocks/decision/horarios-tanda1-2026-12/a-cajon.html`;
    hasta 448 px y nunca más ancho que la ventana): su materia y «CLAVE · grupo»; arriba su horario, que se edita y se
    guarda de una vez, y debajo el docente de solo lectura («Lo asignan el jefe o la JPD en Asignación docente», D8), el
    departamento que imparte, la capacidad, «Campus» (M8, MS9, solo si quien lo abre puede cambiarlo, con confirmación,
    ADR-0023) y «Cupos por carrera» (scheduling::components.group-quotas, con «Guardar cupos» en su propio pie fijo).

    El horario va primero y con su pie fijo («Descartar» y «Guardar», o «Guardar y pedir préstamo»), que se queda abajo
    mientras se ve el horario: a 1280×720 se ven el horario, el salón y «Guardar» sin buscarlos.
    - «Horario»: junto al título, las horas del horario sin guardar contra las de la materia y «Otro horario», que
      agrega un renglón. Un renglón por horario con los chips de días (L M Mi J V, y Sá si el perfil lo trae; nombre
      completo y `aria-pressed`), inicio y fin en Mono, tipo (Teoría, Práctica, Virtual), el bote que lo quita y debajo
      lo que dice el renglón («Lunes a jueves de 10:00 a 11:00 · Teoría», con su salón si cada horario conserva el suyo).
    - «Cambiar un día» (plegado; desplegado en el día del bloque que abrió el cajón): un chip por día con sesión y las
      sesiones de ese día con «Cambiar solo el viernes», que pasa al cajón de la sesión (`data-drawer-switch`).
    - «Salón para todas las sesiones»: radios con los salones de RoomSuggestionQuery::forSlots() para el horario sin
      guardar, los tres mejores a la vista y «Ver N más»; los que están ocupados algún día van deshabilitados con «Ocupado
      el jueves» y quién; el de otro departamento lleva «Préstamo» y, elegido, la nota «Se pide préstamo a <dueño> para
      <días>; el dueño decide día por día». Si el grupo tiene varios salones, «Cada horario con su salón» los deja. El
      buscador encuentra otro por clave. Quien acomoda pero no asigna salón (el coordinador) lo ve de solo lectura con
      quién lo asigna.
    Quien no acomoda el grupo ve todo deshabilitado, con el motivo una vez arriba. El error del validador (HC-01, HC-02,
    con el día) queda sobre el pie.
--}}
<div>
    <x-drawer wire:model.live="show" right close-on-escape class="w-full max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="group-drawer-title" data-testid="group-drawer">
        @if ($panel)
            <div class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="group-drawer-title" class="text-xl leading-tight font-bold"><x-core::subject-link :id="$panel['subjectId']" :name="$panel['subject']" /></h2>
                        <x-core::group-ref class="mt-0.5" :subject-code="$panel['subjectCode']" :group-code="$panel['groupCode']" :career="$panel['career']" :career-name="$panel['careerName']" :semester="$panel['semester']" :assigned="$panel['teacher'] !== null" />
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar" />
                </header>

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
                <div class="flex flex-col" data-testid="group-schedule">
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

                        @if ($schedule['days'] !== [])
                            <details class="group rounded-box border border-base-300" data-testid="change-day" @if ($focus) open @endif
                                x-on:toggle="if ($el.open && $wire.focusDay === null) $wire.$set('focusDay', {{ $schedule['days'][0]['day'] }}, false); if (! $el.open && $wire.focusDay !== null) $wire.$set('focusDay', null, false)">
                                <summary class="flex cursor-pointer list-none items-center gap-2 rounded-box px-3 py-2.5 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
                                    <x-icon name="o-chevron-right" class="h-4 w-4 transition-transform group-open:rotate-90" aria-hidden="true" />Cambiar un día
                                    <span class="ms-auto text-sm font-normal text-neutral">{{ $focus ? $focus['name'] : 'Elige un día' }}</span>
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
                                    <p class="text-sm text-neutral">Marca los días y las horas para ver los salones libres.</p>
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
                                    <x-input wire:model.live.debounce.400ms="roomSearch" icon="o-magnifying-glass" placeholder="Busca otro salón por clave" aria-label="Busca otro salón por clave" clearable />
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
                    <footer class="sticky bottom-0 z-[1] flex flex-wrap items-center justify-end gap-x-2 gap-y-2 border-t border-base-300 bg-base-100 px-5 py-3.5" data-testid="group-schedule-footer">
                        <x-button label="Descartar" class="btn-ghost" wire:click="discard" :disabled="$readonly || ! $schedule['dirty']" data-testid="group-schedule-discard" />
                        <x-button :label="$schedule['loanNote'] ? 'Guardar y pedir préstamo' : 'Guardar'" icon="o-check" class="btn-primary" wire:click="save" spinner="save" :disabled="$readonly || ! $schedule['dirty']" data-testid="group-schedule-save" />
                    </footer>
                </div>

                <div class="flex flex-1 flex-col gap-5 px-5 pt-5">
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3">
                        <div>
                            <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">Imparte</dt>
                            <dd>{{ $panel['department'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">Capacidad</dt>
                            <dd class="font-mono">{{ $panel['capacity'] }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">Docente</dt>
                            {{-- LV-01: con docente, la caja lleva la superficie «asignado»; sin él, el gris de siempre con el faltante (LV-03). --}}
                            <dd @class(['mt-1 flex items-start gap-2 rounded-field border py-2 pe-3', 'border-base-300 bg-base-200 ps-3' => $panel['teacher'] === null, 'ps-4 '.\App\Modules\Core\Support\AssignedSurface::SURFACE.' '.\App\Modules\Core\Support\AssignedSurface::BORDER => $panel['teacher'] !== null]) data-testid="group-drawer-teacher" @if ($panel['teacher'] !== null) data-assigned @endif>
                                <x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="grid justify-items-start gap-1">
                                    <x-core::teacher-link :id="$panel['teacherId']" :name="$panel['teacher']" />
                                    <small class="text-neutral">Lo asignan el jefe o la JPD en Asignación docente</small>
                                </span>
                            </dd>
                        </div>
                    </dl>

                    @if ($campusOptions !== [])
                        <section class="grid gap-2" aria-labelledby="group-campus-title" data-testid="group-campus">
                            <h3 id="group-campus-title" class="text-base font-semibold">Campus</h3>
                            <p class="text-sm text-neutral">Es de {{ $currentCampus->name }}. Para cambiarlo, la carga debe estar abierta y sus sesiones sin salón.</p>
                            <div class="flex flex-wrap items-end gap-2">
                                <x-select wire:model="targetCampus" :options="$campusOptions" placeholder="Elige el campus" placeholder-value="" aria-label="Campus nuevo" class="min-w-40 flex-1" data-testid="group-campus-select" :disabled="$moveBlocked" />
                                @if ($moveBlocked)
                                    <button type="button" class="btn btn-outline max-sm:h-11" disabled aria-describedby="group-campus-blocked" data-testid="group-campus-move-disabled">Cambiar de campus</button>
                                @else
                                    <x-button class="btn-outline max-sm:h-11" wire:click="moveToCampus" spinner="moveToCampus"
                                        x-confirm="El grupo deja {{ $currentCampus->name }} con sus sesiones; el salón se asigna en el campus nuevo."
                                        data-confirm-title="¿Cambiar {{ $panel['code'] }} de campus?" data-confirm-button="Cambiar" data-confirm-tone="warning"
                                        data-testid="group-campus-move">Cambiar de campus</x-button>
                                @endif
                            </div>
                            @if ($moveReasons !== [])
                                <p id="group-campus-blocked" class="flex items-start gap-1.5 text-sm text-neutral" data-testid="group-campus-blocked"><x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{{ implode(' ', $moveReasons) }}</p>
                            @endif
                            @error('campus')<p class="text-sm text-error" role="alert">{{ $message }}</p>@enderror
                        </section>
                    @endif

                    <livewire:scheduling::components.group-quotas :group-id="$panel['id']" :key="'quotas-'.$panel['id']" />
                </div>
            </div>
        @endif
    </x-drawer>
</div>
