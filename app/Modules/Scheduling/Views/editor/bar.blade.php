{{--
    La barra sobre la semana. En la vista por semestre, con un grupo elegido: su color, «CLAVE · grupo», su materia, sus
    horas, a quien lo acomoda los chips «Días» (D3, «Colocar por patrón»: un botón por día del perfil, L M Mi J V y Sá,
    con su nombre completo y `aria-pressed`; los marca el patrón y toggleDay() los prende y apaga) con lo que hace tocar una
    hora, la leyenda de las celdas («Cabe», «Aviso: se guarda con aviso», «Choca: se guarda con choque», como avisa al colocar, y «No se puede») y, si no se puede acomodar, el motivo, una sola vez;
    a la derecha «Editar el grupo» o «Ver el grupo» (su cajón: horario, salón y cupos) y «Quitar selección» (o Esc). Por docente: el docente, «Semana en todos los campus»
    y la leyenda de su disponibilidad. Por salón: el salón y la leyenda de sus bloqueos. Sin docente o salón que
    mostrar, lo dice.
--}}
@php
    $swatch = 'inline-grid h-5 w-5 shrink-0 place-items-center rounded-selector border';
@endphp
@if (in_array($view, ['semestre', 'materia'], true) && $selected)
    @php($done = $selected['placed_hours'] >= $selected['required_hours'])
    <div class="flex flex-wrap items-center gap-x-3.5 gap-y-2 rounded-box border border-primary bg-base-100 px-3 py-2" data-testid="selection-bar">
        <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 font-medium">
            <span @class([$chainClasses[$selectedChain % count($chainClasses)], 'h-6 w-3 shrink-0 rounded-[2px] bg-(--chain)']) aria-hidden="true"></span>
            <b class="font-mono font-semibold whitespace-nowrap">{{ $selected['subject']['code'] }} · {{ $selected['code'] }}</b>
            <span>{{ $selected['subject']['name'] }}</span>
            <span @class(['whitespace-nowrap', 'text-success' => $done, 'text-warning' => ! $done])><span class="font-mono">{{ $selected['placed_hours'] }}</span> de <span class="font-mono">{{ $selected['required_hours'] }}</span> h</span>
        </span>
        @if ($canPlace)
            <span class="flex flex-wrap items-center gap-x-2 gap-y-1" data-testid="pattern-days">
                <span class="text-sm font-medium" id="pattern-days-label">Días</span>
                <span class="flex gap-1" role="group" aria-labelledby="pattern-days-label">
                    @foreach ($grid->days as $day)
                        <button type="button" wire:click="toggleDay({{ $day['day'] }})" aria-pressed="{{ in_array($day['day'], $patternDays, true) ? 'true' : 'false' }}"
                            aria-label="{{ $day['name'] }}" title="{{ $day['name'] }}"
                            class="btn btn-sm min-w-9 px-1.5 font-bold shadow-none aria-pressed:btn-primary not-aria-pressed:border-base-300 not-aria-pressed:bg-base-100 max-md:h-11 max-md:min-w-11">{{ $day['day'] === 6 ? 'Sá' : $day['short'] }}</button>
                    @endforeach
                </span>
                <span class="text-[13px] text-neutral" data-testid="pattern-hint">{{ $patternDays === [] ? 'Marque los días donde va el grupo' : 'Toque una hora: se coloca '.$patternLabel }}</span>
            </span>
        @endif
        <span class="flex flex-wrap items-center gap-x-3.5 gap-y-1 text-[13px] text-neutral">
            <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-dashed border-success bg-success/15 text-success" aria-hidden="true"><x-icon name="o-plus" class="h-3.5 w-3.5" /></span>Cabe</span>
            <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} text-warning {{ $fills['warns'] }}" aria-hidden="true"><x-icon name="o-exclamation-triangle" class="h-3.5 w-3.5" /></span>Aviso: se guarda con aviso</span>
            <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-error text-error {{ $fills['clash'] }}" aria-hidden="true"><x-icon name="o-x-circle" class="h-3.5 w-3.5" /></span>Choca: se guarda con choque</span>
            <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-base-300 text-secondary-muted {{ $fills['blocked'] }}" aria-hidden="true"><x-icon name="o-no-symbol" class="h-3.5 w-3.5" /></span>No se puede</span>
        </span>
        @if ($editReason)
            <span class="flex basis-full items-center gap-1.5 text-sm text-neutral" data-testid="edit-reason"><x-icon name="o-lock-closed" class="h-4 w-4 shrink-0" aria-hidden="true" />{{ $editReason }}</span>
        @endif
        <span class="ms-auto flex gap-1.5">
            <x-button :label="(($selected['can']['editSessions'] || $selected['can']['manageQuotas']) ? 'Editar' : 'Ver').' el grupo'" :icon="($selected['can']['editSessions'] || $selected['can']['manageQuotas']) ? 'o-pencil-square' : 'o-eye'" class="btn-ghost btn-sm"
                wire:click="$dispatchTo('scheduling::components.group-drawer', 'open-group', { id: '{{ $selected['id'] }}' })" data-opener />
            <x-button label="Quitar selección" icon="o-x-mark" class="btn-outline btn-sm" wire:click="clearSelection" data-testid="clear-selection" />
        </span>
    </div>
@elseif ($view === 'docente')
    <div class="flex flex-wrap items-center gap-x-3.5 gap-y-2 rounded-box border border-base-300 bg-base-100 px-3 py-2" data-testid="person-bar">
        @if ($person)
            <span class="flex items-center gap-2"><x-icon name="o-user" class="h-5 w-5 shrink-0" aria-hidden="true" /><b class="font-medium">{{ $person['name'] }}</b><span class="text-neutral">Semana en todos los campus</span></span>
            <span class="ms-auto flex flex-wrap items-center gap-x-3.5 gap-y-1 text-[13px] text-neutral">
                <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-base-300 text-secondary-muted {{ $fills['blocked'] }}" aria-hidden="true"><x-icon name="o-no-symbol" class="h-3.5 w-3.5" /></span>No disponible</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-base-300 bg-success/15 text-success" aria-hidden="true"><x-icon name="o-star" class="h-3.5 w-3.5" /></span>Preferido</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-dashed border-base-300 bg-base-200" aria-hidden="true"></span>Otro semestre u otro campus</span>
            </span>
        @else
            <span class="flex items-center gap-2 text-neutral"><x-icon name="o-user-minus" class="h-5 w-5" aria-hidden="true" />Los grupos de este semestre no tienen docente.</span>
        @endif
    </div>
@elseif ($view === 'salon')
    <div class="flex flex-wrap items-center gap-x-3.5 gap-y-2 rounded-box border border-base-300 bg-base-100 px-3 py-2" data-testid="person-bar">
        @if ($person)
            <span class="flex items-center gap-2"><x-icon name="o-building-office" class="h-5 w-5 shrink-0" aria-hidden="true" /><b class="font-mono font-semibold">{{ $person['name'] }}</b><span class="text-neutral">Semana del salón</span></span>
            <span class="ms-auto flex flex-wrap items-center gap-x-3.5 gap-y-1 text-[13px] text-neutral">
                <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-base-300 text-secondary-muted {{ $fills['blocked'] }}" aria-hidden="true"><x-icon name="o-lock-closed" class="h-3.5 w-3.5" /></span>Bloqueado</span>
                <span class="inline-flex items-center gap-1.5"><span class="{{ $swatch }} border-dashed border-base-300 bg-base-200" aria-hidden="true"></span>Otro semestre</span>
            </span>
        @else
            <span class="flex items-center gap-2 text-neutral"><x-icon name="o-building-office" class="h-5 w-5" aria-hidden="true" />Las sesiones de este semestre no tienen salón.</span>
        @endif
    </div>
@endif
