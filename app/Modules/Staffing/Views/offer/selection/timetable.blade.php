{{--
    El horario por hora (maqueta A, «Franjas por hora»): un renglón por hora de 7:00 a 21:00 (SelectionTimetableQuery::
    strips) con la hora, cuántos grupos y libres hay y «Tu hora» si tiene uno ahí (en lila con el riel, como sus fichas: LV-01); los grupos van como fichas lado a lado
    y los días como marcas en cada una. Una hora sin grupos, o sin ninguno con el filtro, es un renglón bajo («No tienes
    grupo a esta hora» bajo «Mis grupos de …» sin búsqueda). Para el docente de la cola, el encabezado de la caja es
    «Significado de los colores» con los cuatro estados de sus fichas (excepción de LV-01; no se pega arriba: la franja
    del turno ya ocupa ese lugar). En celular va plegada tras un botón de 24 px (se toca en 44), como la leyenda de cadenas de la
    retícula: abierta mide unos 180 px y la primera ficha libre ya no se vería al abrir el turno. En celular la hora va arriba de sus fichas,
    en una columna. Espera $strips, $data, $inQueue, $picks y $search.
--}}
@use('App\Modules\Core\Support\AssignedSurface')
@use('App\Modules\Scheduling\Validation\Minutes')
<section aria-label="Grupos por hora" data-testid="selection-timetable" class="overflow-hidden rounded-box border border-base-300 bg-base-100">
    @if ($inQueue)
        {{-- Abierta en celular, sigue abierta tras el refresco de 5 s: el morph de Livewire conserva el estado de Alpine (lo prueba SelectionFlowTest). --}}
        <div x-data="{ open: false }" class="flex flex-wrap items-center justify-between gap-x-7 gap-y-2.5 border-b border-base-300 bg-base-200/60 px-4 py-3.5 max-md:px-2 max-md:py-0" data-testid="selection-legend">
            <p id="selection-legend-title" class="text-[13px] font-medium uppercase tracking-[0.09em] text-neutral max-md:hidden">Significado de los colores</p>
            {{-- Se ve de 24 px y se toca en 44: plegado, su ::after sigue 20 px hacia abajo, sobre la hora del primer renglón, que no se toca; abierto, el ::after se queda en el botón y no cubre la lista. --}}
            <button type="button" class="btn btn-ghost btn-xs relative w-full justify-between text-[13px] font-medium uppercase tracking-[0.09em] text-neutral after:absolute after:inset-x-0 after:top-0 after:-bottom-5 md:hidden" x-bind:class="{ 'after:-bottom-5': ! open, 'after:bottom-0': open }" aria-controls="selection-legend-list" x-bind:aria-expanded="open.toString()" aria-expanded="false" x-on:click="open = ! open" data-testid="selection-legend-toggle">
                Significado de los colores<x-icon name="o-chevron-down" class="h-4 w-4" aria-hidden="true" />
            </button>
            <div id="selection-legend-list" class="max-md:hidden max-md:w-full max-md:px-2 max-md:pb-3" x-bind:class="{ 'max-md:hidden': ! open }">
                <ul aria-labelledby="selection-legend-title" class="flex flex-wrap gap-x-7 gap-y-2.5 text-[15px] font-semibold max-md:grid max-md:grid-cols-2">
                    <li class="inline-flex items-center gap-2.5"><span class="grid h-7 w-11 flex-none place-items-center rounded-field border-2 border-s-8 border-assigned-border bg-assigned-border/30 text-assigned-content" aria-hidden="true"><x-icon name="o-check-circle" class="h-4 w-4" /></span>Tu grupo</li>
                    <li class="inline-flex items-center gap-2.5"><span class="grid h-7 w-11 flex-none place-items-center rounded-field border border-info bg-info/45 text-base-content" aria-hidden="true"><x-icon name="o-lock-closed" class="h-4 w-4" /></span>De otro docente</li>
                    <li class="inline-flex items-center gap-2.5"><span class="grid h-7 w-11 flex-none place-items-center rounded-field border border-base-content/55 bg-base-200 text-base-content" aria-hidden="true"><x-icon name="o-plus-circle" class="h-4 w-4" /></span>Libre</li>
                    <li class="inline-flex items-center gap-2.5"><span class="grid h-7 w-11 flex-none place-items-center rounded-field border border-dashed border-base-content/55 bg-[image:repeating-linear-gradient(135deg,var(--color-base-200)_0_6px,color-mix(in_srgb,var(--color-base-content)_15%,var(--color-base-200))_6px_12px)] text-error" aria-hidden="true"><x-icon name="o-x-circle" class="h-4 w-4" /></span>Se empalma con tu horario</li>
                </ul>
            </div>
        </div>
    @endif
    <ol>
        @foreach ($strips as $strip)
            @php($empty = $strip['visible'] === [])
            <li wire:key="strip-{{ $strip['hour'] }}" data-testid="selection-strip-{{ substr($strip['hour'], 0, 2) }}"
                @class([
                    'grid border-t border-base-300 first:border-t-0',
                    'md:grid-cols-[7rem_minmax(0,1fr)]' => ! $empty,
                    'grid-cols-[5.5rem_minmax(0,1fr)] md:grid-cols-[7rem_minmax(0,1fr)]' => $empty,
                ])>
                <div @class([
                    'flex items-baseline gap-2.5 border-base-300 pe-3 md:grid md:content-start md:gap-0.5 md:border-e md:pe-3.5',
                    'py-2 max-md:border-b md:py-3' => ! $empty,
                    'py-2' => $empty,
                    'ps-4 md:ps-4.5 '.AssignedSurface::SURFACE => $strip['mine'],
                    'ps-3 md:ps-3.5 bg-base-200/60' => ! $strip['mine'],
                ])>
                    <p class="flex flex-wrap items-baseline gap-0.5">
                        <b @class(['font-mono leading-tight', 'text-xl' => ! $empty, 'text-[15px] text-neutral' => $empty])>{{ Minutes::labelOf($strip['hour']) }}</b>
                        @unless ($empty)
                            <span class="font-mono text-[13px] text-neutral">–{{ Minutes::labelOf($strip['until']) }}</span>
                        @endunless
                    </p>
                    @unless ($empty)
                        <p class="text-[12.5px] text-neutral">
                            <span class="font-mono font-semibold text-base-content">{{ count($strip['groups']) }}</span> {{ count($strip['groups']) === 1 ? 'grupo' : 'grupos' }},
                            <span class="font-mono font-semibold text-base-content">{{ $strip['free'] }}</span> {{ $strip['free'] === 1 ? 'libre' : 'libres' }}
                        </p>
                    @endunless
                    @if ($strip['mine'])
                        <p class="inline-flex items-center gap-1 text-[12.5px] font-bold text-assigned-content max-md:ms-auto"><x-icon name="o-check-circle" class="h-3.5 w-3.5" aria-hidden="true" />Tu hora</p>
                    @endif
                </div>
                @if ($empty)
                    <p class="self-center px-3.5 py-2 text-[13px] text-neutral">{{ match (true) { $strip['groups'] === [] => 'Sin grupos a esta hora', $picks === 'mios' && $search === '' => 'No tienes grupo a esta hora', default => 'Ninguno con el filtro' } }}</p>
                @else
                    <div class="grid min-w-0 gap-2 p-2 md:grid-cols-[repeat(auto-fill,minmax(15.5rem,1fr))] md:p-2.5 min-[1920px]:grid-cols-[repeat(auto-fill,minmax(16.5rem,1fr))]">
                        @foreach ($strip['visible'] as $card)
                            @include('staffing::offer.selection.card', ['card' => $card, 'days' => $data['days'], 'inQueue' => $inQueue])
                        @endforeach
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
</section>
