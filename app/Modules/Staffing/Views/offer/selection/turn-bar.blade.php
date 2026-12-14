{{--
    La barra del turno, pegada arriba (maqueta B, «turnbar»): qué momento es, la cuenta de horas y las acciones
    («Orden de selección» siempre; «Terminar mi carga» en su turno). Según `$bar['kind']`:
    - mine: «Es tu turno», la cuenta regresiva en minutos y segundos, o con las horas desde una hora (Alpine, desde
      `ends_at` del servidor y con el desfase del reloj del navegador; el refresco de cada 5 s la vuelve a poner en su
      lugar), y «Tu turno termina a las 11:00»; «Terminar mi carga» es el único botón sólido de la barra;
    - other: quién está en turno y hasta cuándo, «Solo consulta hasta tu turno» y «Tu turno: martes 8, 10:30–11:00»;
    - published: cuándo empieza la selección y su turno;
    - idle: nadie en turno ahora y quién sigue;
    - done: ya terminó su carga; extra: cerró con menos y vuelve en la ronda extra;
    - manager: la jefatura, con quién está en turno, cuántos terminaron y «Asignas cualquier grupo, a cualquier hora.»;
    - finished: la selección terminó (decisión 8): el docente solo consulta, salvo quien quedó sin resolver, que confirma
      su carga (SEL-14); la jefatura ve quiénes quedaron sin resolver y asigna o quita a mano.
    Espera $bar, $data, $selection y $assigns.
--}}
@php
    $kind = $bar['kind'];
    $mineSlot = $bar['mine_day'] === null ? null : $bar['mine_day'].', '.$bar['mine_time'];
@endphp
<div role="region" aria-label="Turno de la selección" data-testid="selection-turn-bar"
    @class([
        'sticky top-[calc(var(--shell-top)+0.625rem)] z-10 flex flex-wrap items-center gap-x-7 gap-y-3.5 rounded-box border px-5 py-3.5 shadow-sm max-md:top-[calc(var(--shell-top)+0.375rem)] max-md:gap-x-3 max-md:gap-y-2.5 max-md:px-2.5 max-md:py-2',
        'border-info/40 bg-[color-mix(in_oklab,var(--color-info)_7%,var(--color-base-100))]' => $kind === 'mine',
        'border-base-300 bg-base-100' => $kind !== 'mine',
    ])>
    <div @class(['flex min-w-0 items-center gap-3', 'max-md:basis-full' => $kind === 'mine'])>
        @if ($kind === 'mine')
            {{-- En celular, la cuenta a la derecha de «Es tu turno» y de su hora de fin, como hasta hoy. --}}
            <div class="grid gap-0.5 max-md:w-full max-md:grid-cols-[minmax(0,1fr)_auto] max-md:items-center max-md:gap-x-3">
                <p class="flex items-center gap-2 text-[11.5px] font-bold uppercase leading-tight tracking-[0.09em] text-info">
                    <span class="relative flex h-2.5 w-2.5 flex-none" aria-hidden="true">
                        <span class="absolute inline-flex h-full w-full rounded-full bg-info opacity-40 motion-safe:animate-ping"></span>
                        <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-info"></span>
                    </span>
                    Es tu turno
                </p>
                <p class="flex items-baseline gap-1.5 max-md:col-start-2 max-md:row-span-2 max-md:row-start-1">
                    <span class="font-mono text-[26px] font-semibold leading-[1.1] tabular-nums md:text-4xl" role="timer" aria-live="off" data-testid="selection-countdown" data-ends-at="{{ $bar['ends_at'] }}" wire:key="countdown-{{ $bar['ends_at'] }}"
                        x-data="{ ends: {{ (int) $bar['ends_ms'] }}, skew: {{ (int) $bar['now_ms'] }} - Date.now(), left: @js($bar['left']), timer: null, init() { this.tick(); this.timer = setInterval(() => this.tick(), 1000) }, destroy() { clearInterval(this.timer) }, tick() { const s = Math.max(0, Math.ceil((this.ends - Date.now() - this.skew) / 1000)); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), p = (n) => String(n).padStart(2, '0'); this.left = h > 0 ? h + ':' + p(m) + ':' + p(s % 60) : m + ':' + p(s % 60) } }"
                        x-text="left">{{ $bar['left'] }}</span>
                    <span class="text-sm text-neutral max-md:hidden">para terminar</span>
                </p>
                <p class="text-[13px] leading-tight text-neutral">Tu turno termina a las {{ $bar['until'] }}</p>
            </div>
        @else
            @php($icon = match ($kind) { 'other' => 'o-eye', 'published' => 'o-calendar-days', 'done', 'finished' => 'o-check-circle', 'extra' => 'o-arrow-path', default => 'o-clock' })
            <x-icon :name="$icon" :class="'h-5.5 w-5.5 flex-none md:h-6 md:w-6 '.match ($kind) { 'done', 'finished' => 'text-success', 'published' => 'text-neutral', default => 'text-info' }" aria-hidden="true" />
            <div class="min-w-0">
                @switch ($kind)
                    @case ('finished')
                        <p class="leading-tight"><b class="md:text-[17px]">La selección terminó</b></p>
                        @if ($bar['confirmable'])
                            <p class="text-sm text-neutral">Quedaste sin resolver: confirma tu carga con lo que llevas. Ya no tomas grupos ni eliminas selecciones.</p>
                        @elseif ($bar['in_queue'])
                            <p class="text-sm text-neutral">Solo consulta: los cambios los hacen tu jefe de departamento o el JPD.</p>
                        @elseif ($bar['unresolved'] !== [])
                            <p class="text-sm text-neutral" data-testid="selection-unresolved"><b class="text-base-content">{{ count($bar['unresolved']) }} sin resolver:</b> {{ implode(', ', $bar['unresolved']) }}; terminaron {{ $bar['done'] }} de {{ $bar['total'] }}</p>
                        @else
                            <p class="text-sm text-neutral">Todos terminaron su carga: {{ $bar['done'] }} de {{ $bar['total'] }}</p>
                        @endif
                        @break
                    @case ('other')
                        <p class="leading-tight"><b class="md:text-[17px]">En turno: {{ $bar['current'] }}</b> <span class="text-neutral md:text-[15px]">hasta las {{ $bar['until'] }}</span></p>
                        <p class="text-sm text-neutral max-md:hidden">Solo consulta hasta tu turno.</p>
                        @break
                    @case ('published')
                        <p class="leading-tight"><b class="md:text-[17px]">La selección empieza el {{ $bar['starts']?->isoFormat('dddd D [de] MMMM') }} a las {{ $bar['starts']?->format('G:i') }}</b></p>
                        <p class="text-sm text-neutral max-md:hidden">
                            @if ($bar['published'])
                                El orden se publicó el {{ $bar['published']->isoFormat('dddd D') }}. Mientras tanto, revisa la oferta.
                            @else
                                Mientras tanto, revisa la oferta.
                            @endif
                        </p>
                        @break
                    @case ('done')
                        <p class="leading-tight"><b class="md:text-[17px]">Terminaste tu carga</b></p>
                        <p class="text-sm text-neutral max-md:hidden">Tus grupos quedan a tu nombre; solo tu jefe de departamento o el JPD la cambian.</p>
                        @break
                    @case ('extra')
                        <p class="leading-tight"><b class="md:text-[17px]">Vuelves a elegir en la ronda extra</b></p>
                        <p class="text-sm text-neutral max-md:hidden">En el mismo orden, cuando termine la primera ronda.</p>
                        @break
                    @case ('manager')
                        @if ($bar['current'] !== null)
                            <p class="leading-tight"><b class="md:text-[17px]">En turno: {{ $bar['current'] }}</b></p>
                            <p class="text-sm text-neutral">Lugar {{ $bar['current_position'] }} de {{ $bar['total'] }}, hasta las {{ $bar['until'] }}, terminaron {{ $bar['done'] }}</p>
                        @elseif ($selection->status === \App\Modules\Staffing\Enums\SelectionStatus::Published)
                            <p class="leading-tight"><b class="md:text-[17px]">La selección empieza el {{ $bar['starts']?->isoFormat('dddd D [de] MMMM') }} a las {{ $bar['starts']?->format('G:i') }}</b></p>
                            <p class="text-sm text-neutral">{{ $bar['total'] }} docentes en la cola.</p>
                        @else
                            <p class="leading-tight"><b class="md:text-[17px]">Nadie en turno ahora</b></p>
                            <p class="text-sm text-neutral">
                                @if ($bar['next'])
                                    Sigue {{ $bar['next']['name'] }} el {{ $bar['next']['at']->isoFormat('dddd D') }} a las {{ $bar['next']['at']->format('G:i') }},
                                @endif
                                terminaron {{ $bar['done'] }} de {{ $bar['total'] }}
                            </p>
                        @endif
                        @break
                    @default
                        <p class="leading-tight"><b class="md:text-[17px]">Nadie en turno ahora</b></p>
                        @if ($bar['next'])
                            <p class="text-sm text-neutral">Sigue {{ $bar['next']['name'] }} el {{ $bar['next']['at']->isoFormat('dddd D') }} a las {{ $bar['next']['at']->format('G:i') }}.</p>
                        @endif
                @endswitch
            </div>
        @endif
    </div>

    @if ($kind === 'manager' || ($kind === 'finished' && ! $bar['in_queue']))
        @if ($assigns)
            <p class="flex items-center gap-1.5 text-sm text-neutral max-desktop:hidden"><x-icon name="o-user-plus" class="h-4 w-4" aria-hidden="true" />{{ $kind === 'finished' ? 'Asignas o quitas el docente de cualquier grupo.' : 'Asignas cualquier grupo, a cualquier hora.' }}</p>
        @endif
    @else
        @if (in_array($kind, ['other', 'published', 'idle', 'extra'], true) && $mineSlot !== null)
            <div class="grid leading-tight md:border-s md:border-base-300 md:ps-5" data-testid="selection-my-slot">
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Tu turno</span>
                <b class="md:text-[17px]">{{ $mineSlot }}</b>
                <span class="text-[13px] text-neutral">{{ $bar['mine_in'] ? $bar['mine_in'].', ' : '' }}lugar {{ $bar['position'] }} de {{ $bar['total'] }}</span>
            </div>
        @endif
        @include('staffing::offer.selection.meter', ['hours' => $data['my_hours'], 'base' => $data['base_hours'], 'administrative' => $data['administrative_hours'], 'cap' => $data['administrative_cap'], 'career' => $data['career_plaza'] ?? false, 'compact' => $kind !== 'mine'])
    @endif

    {{-- En escritorio, la acción principal arriba y «Orden de selección» debajo, en contorno; en celular, lado a lado y en el orden de siempre. --}}
    <div class="ms-auto flex flex-col items-stretch gap-1.5 max-md:ms-0 max-md:w-full max-md:flex-row max-md:gap-2">
        @if ($kind === 'mine')
            <x-button label="Terminar mi carga" icon="o-check" class="btn-primary h-11 whitespace-nowrap px-5 text-[15px] font-bold max-md:flex-1 max-md:px-2 max-md:text-[13px]" wire:click="$set('showFinish', true)" data-testid="selection-finish" />
        @elseif ($bar['confirmable'])
            <x-button label="Confirmar mi carga" icon="o-check" class="btn-primary h-11 whitespace-nowrap px-5 text-[15px] font-bold max-md:flex-1 max-md:px-2 max-md:text-[13px]" wire:click="$set('showFinish', true)" data-testid="selection-confirm" />
        @endif
        <x-button label="Orden de selección" icon="o-queue-list" :class="'btn-outline h-9 whitespace-nowrap border-primary/25 max-md:order-first max-md:h-11 max-md:flex-1 max-md:px-2 max-md:text-[13px] '.($kind === 'mine' ? 'bg-transparent' : 'bg-base-200')" wire:click="$set('showOrder', true)" data-testid="selection-order-open" />
    </div>
</div>
