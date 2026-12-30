{{--
    La semana en celular (menos de 768 px): los días del perfil en botones («L», «M», «Mi»…, con sus horas ocupadas) y
    la lista de horas de cada día; el navegador muestra la del día elegido (`day` de `scheduleEditor`, en `?dia=`), sin
    ir al servidor. Cada hora lleva las sesiones que empiezan en ella. Con un grupo elegido, toda hora donde el grupo no
    tiene sesión dice si cabe («Cabe · colocar lunes a jueves»), si se guarda con aviso («Aviso: …»), si choca (también sobre
    la sesión de otro grupo) o si no se puede, y tocarla coloca esa hora en cada día marcado en los chips «Días» de la
    barra (D3, `placePattern`); sin grupo, las horas que una sesión cubre no llevan renglón y las libres dicen «Libre» o la
    disponibilidad del docente o el bloqueo del salón.
--}}
@php
    $title = $selected ? $selected['subject']['code'].' · '.$selected['code'] : '';
    $patternWhen = ($patternLabel ?? '') === '' ? '' : ' '.$patternLabel;
@endphp
<div class="grid gap-2.5 md:hidden" data-testid="day-list" data-day-list>
    <div class="grid grid-cols-(--days) gap-1.5" style="--days: repeat({{ count($grid->days) }}, minmax(0, 1fr))" role="group" aria-label="Día">
        @foreach ($grid->days as $day)
            <button type="button" x-on:click="day = '{{ $day['day'] }}'" data-day-button aria-pressed="{{ $day['day'] === $mobileDay ? 'true' : 'false' }}"
                x-bind:aria-pressed="String(day || '{{ $firstDay }}') === '{{ $day['day'] }}' ? 'true' : 'false'"
                aria-label="{{ $day['name'] }}, {{ $busy[$day['day']] }} h ocupadas"
                class="btn h-11 flex-col gap-0 border-base-300 px-0 leading-tight font-semibold shadow-none aria-pressed:btn-primary not-aria-pressed:bg-base-100">
                {{ $day['short'] }}
                <span class="font-mono text-[11.5px] font-normal">{{ $busy[$day['day']] }} h</span>
            </button>
        @endforeach
    </div>

    @foreach ($grid->days as $day)
        <div class="rounded-box border border-base-300 bg-base-100 px-3 pb-1" data-day="{{ $day['day'] }}" wire:key="day-list-{{ $day['day'] }}"
            x-show="String(day || '{{ $firstDay }}') === '{{ $day['day'] }}'" @if ($day['day'] !== $mobileDay) x-cloak @endif>
            <h3 class="pt-2.5 pb-1 text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">{{ $day['name'] }}</h3>
            @foreach ($dayRows[$day['day']] as $row)
                @php($cell = $row['cell'])
                <div class="grid grid-cols-[3rem_minmax(0,1fr)] items-start gap-2 border-t border-base-300 py-1.5 first-of-type:border-t-0" wire:key="row-{{ $day['day'] }}-{{ $row['block']['starts_at'] }}">
                    <span class="pt-2.5 font-mono text-[13px] text-neutral">{{ $row['block']['label'] }}</span>
                    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-1">
                        @foreach ($row['items'] as $item)
                            <x-scheduling::editor.session :item="$item" :chain-classes="$chainClasses" mobile />
                        @endforeach

                        @if ($cell && $canPlace && $cell['state'] !== 'blocked')
                            <button type="button" wire:click="placePattern('{{ $selected['id'] }}', '{{ $row['block']['starts_at'] }}', {{ $day['day'] }})"
                                @class(['flex h-11 w-full min-w-0 items-center gap-2 rounded-field px-2.5 text-left font-medium', $fills[$cell['state']]])
                                aria-label="Colocar {{ $title }}{{ $patternWhen }} a las {{ $row['block']['label'] }}{{ match ($cell['state']) { 'warns' => '; el '.mb_strtolower($day['name']).', con aviso: '.$cell['why'], 'clash' => '; el '.mb_strtolower($day['name']).', con choque: '.$cell['why'], default => '' } }}">
                                <x-icon :name="match ($cell['state']) { 'fits' => 'o-plus', 'warns' => 'o-exclamation-triangle', default => 'o-x-circle' }" class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="truncate">{{ match ($cell['state']) { 'fits' => $patternWhen === '' ? 'Cabe · marca los días' : 'Cabe · colocar'.$patternWhen, 'warns' => 'Aviso: '.$cell['why'], default => 'Choca: '.$cell['why'] } }}</span>
                            </button>
                        @elseif ($cell)
                            <div @class(['flex h-11 min-w-0 items-center gap-2 rounded-field px-2.5', $fills[$cell['state']]])>
                                <x-icon :name="match ($cell['state']) { 'fits' => 'o-plus', 'warns' => 'o-exclamation-triangle', 'clash' => 'o-x-circle', default => 'o-no-symbol' }" class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="truncate">{{ match ($cell['state']) { 'fits' => 'Cabe', 'warns' => 'Aviso: '.$cell['why'], 'clash' => 'Choca: '.$cell['why'], default => 'No se puede: '.$cell['why'] } }}</span>
                            </div>
                        @elseif ($row['items'] === [] && $row['band'])
                            <div @class(['flex h-11 min-w-0 items-center gap-2 rounded-field px-2.5', $row['band']['kind'] === 'preferred' ? $fills['preferred'] : $fills['blocked']])>
                                <x-icon :name="match ($row['band']['kind']) { 'preferred' => 'o-star', 'blocked' => 'o-lock-closed', default => 'o-no-symbol' }" class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="truncate">{{ $row['band']['label'] }}{{ ! empty($row['band']['reason']) ? ' · '.$row['band']['reason'] : '' }}</span>
                            </div>
                        @elseif ($row['items'] === [])
                            <div class="flex h-11 items-center px-1 text-neutral">Libre</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</div>
