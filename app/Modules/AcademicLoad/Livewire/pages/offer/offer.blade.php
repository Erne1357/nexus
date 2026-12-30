{{--
    Oferta académica del alumno (tarea 1.232; DESIGN.md, «Oferta académica del alumno»). Los grupos del plan van en la página
    y `academicOffer` (resources/js/offer.js) los filtra y los pinta. Debajo de 1200 px, los filtros se pliegan y los posibles
    horarios van en una hoja de alto fijo que abre la barra inferior; desde 1200 px, a un lado (OF-12: nada brinca).
--}}
<div @if ($config) x-data="academicOffer({{ \Illuminate\Support\Js::from($config) }})" @keydown.escape.window="closeSheet()" class="max-desktop:pb-24" @endif>
    <div class="mb-3 flex flex-wrap items-baseline gap-x-5 gap-y-0.5">
        <h1 class="text-2xl leading-tight font-bold md:text-3xl">Oferta académica</h1>
        @if ($term)
            <p class="flex flex-wrap gap-x-5 text-sm text-neutral">
                <span class="font-medium text-base-content">{{ $term->name }}</span>
                @if ($updated)
                    <span>Actualizada el {{ $updated->timezone(config('app.timezone'))->translatedFormat('j \d\e F, G:i') }}</span>
                @endif
            </p>
        @endif
    </div>

    @if ($term === null)
        <p class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="offer-empty">Todavía no hay oferta académica.</p>
    @else
        <div class="grid gap-2 desktop:grid-cols-[minmax(260px,1.2fr)_minmax(380px,1.6fr)_290px_minmax(170px,.8fr)] desktop:items-center desktop:gap-4">
            <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-2 desktop:grid-cols-1">
                {{-- Chrome no recorta el texto de un select y lo encima con la flecha: se pinta aparte y el select va encima, transparente. --}}
                <label class="select relative h-11 w-full text-base">
                    <span class="min-w-0 flex-1 truncate" aria-hidden="true">{{ $plans->firstWhere('code', $chosen?->code)['name'] ?? 'Elija su carrera' }}</span>
                    <select class="absolute! inset-0 m-0! h-full! w-full! cursor-pointer opacity-0" aria-label="Carrera" data-testid="offer-plan"
                        @if ($config) @change="changePlan($event.target.value)" @else x-data @change="window.location.assign($event.target.value)" @endif>
                        @if (! $chosen) <option value="" selected disabled>Elija su carrera</option> @endif
                        @foreach ($plans as $option)
                            <option value="{{ route('offer.index', ['plan' => $option['code']]) }}" @selected($option['code'] === $chosen?->code)>{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($config)
                    <button type="button" class="btn h-11 bg-base-100 desktop:hidden" @click="filtersOpen = ! filtersOpen" :aria-expanded="filtersOpen" aria-controls="offer-filters" data-testid="offer-filters-toggle">
                        <span x-text="filtering ? 'Filtros activos' : 'Filtros'">Filtros</span>
                    </button>
                @endif
            </div>

            @if ($config)
                <div role="group" aria-label="Semestres, puede elegir varios" class="flex gap-1" data-testid="offer-semesters">
                    <template x-for="semester in semesters" :key="semester">
                        <button type="button" class="btn h-11 min-w-0 flex-1 px-1 font-mono text-base font-semibold" :class="chosen.includes(semester) ? 'btn-primary' : 'bg-base-100'"
                            :aria-pressed="chosen.includes(semester)" :aria-label="semester === 0 ? 'Otras materias' : `Semestre ${semester}`" @click="toggleSemester(semester)" x-text="semesterName(semester)"></button>
                    </template>
                </div>

                <div id="offer-filters" class="contents max-desktop:hidden" :class="filtersOpen ? 'max-desktop:grid! max-desktop:gap-2' : ''">
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ([['from', 'Desde', range(7, 21)], ['to', 'Hasta', range(8, 22)]] as [$model, $label, $hours])
                            <label class="select h-11 w-full gap-1 text-base">
                                <span class="flex-none text-[13px] text-neutral">{{ $label }}</span>
                                <select class="ms-0! ps-1!" x-model.number="{{ $model }}" data-testid="offer-{{ $model }}">
                                    @foreach ($hours as $hour) <option value="{{ $hour }}">{{ $hour }}:00</option> @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <label class="input h-11 w-full text-base">
                        <x-icon name="o-magnifying-glass" class="h-5 w-5 text-neutral" aria-hidden="true" />
                        <input type="search" x-model.debounce.150ms="search" placeholder="Materia o docente" aria-label="Buscar materia o docente" data-testid="offer-search" />
                    </label>
                </div>
            @endif
        </div>

        @if (! $config)
            <p class="mt-4 rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral">Elija su carrera para ver sus grupos.</p>
        @else
            <div class="mt-2.5 mb-2 flex items-center justify-between gap-3">
                <p class="text-sm text-neutral" role="status" x-text="summary" data-testid="offer-summary"></p>
                <div role="group" aria-label="Forma de ver la oferta" class="join flex-none">
                    @foreach (['hora' => 'Por hora', 'materia' => 'Por materia'] as $value => $label)
                        <button type="button" class="btn join-item h-11 px-3" :class="view === '{{ $value }}' ? 'btn-primary' : 'bg-base-100'" :aria-pressed="view === '{{ $value }}'" @click="view = '{{ $value }}'" data-testid="offer-view-{{ $value }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            <div class="grid items-start gap-7 desktop:grid-cols-[minmax(0,1fr)_380px]">
                <div class="min-w-0">
                    <template x-if="shown.length === 0">
                        <p class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral">Ningún grupo coincide. Amplíe las horas o elija otro semestre.</p>
                    </template>
                    @include('academic-load::offer.by-hour')
                    @include('academic-load::offer.by-subject')
                </div>

                <aside class="sticky top-20 max-h-[calc(100dvh-6rem)] flex-col overflow-hidden rounded-box border border-base-300 bg-base-100 max-desktop:hidden desktop:flex" aria-label="Posibles horarios" data-testid="offer-aside">
                    <h2 class="px-4 pt-4 text-xl font-bold">Posibles horarios</h2>
                    @include('academic-load::offer.options')
                </aside>
            </div>

            <div class="fixed inset-x-0 bottom-0 z-20 flex h-[76px] items-center gap-3 border-t border-base-300 bg-base-100 px-4 desktop:hidden" data-testid="offer-bar">
                <p class="min-w-0 flex-1 text-sm leading-tight" role="status">
                    <b class="block truncate text-[15px]" :class="bar.clash && 'text-warning'" x-text="bar.title"></b>
                    <span class="block truncate" x-text="bar.first"></span>
                    <span class="block truncate text-neutral" x-text="bar.second"></span>
                </p>
                <button type="button" class="btn btn-primary h-11" x-ref="openSheet" @click="openSheet()" data-testid="offer-open">Ver horario</button>
            </div>

            <div class="fixed inset-0 z-40 flex items-end bg-band/50 transition-opacity duration-200 motion-reduce:transition-none desktop:hidden" x-cloak x-show="sheetOpen" x-transition.opacity.duration.200ms @click.self="closeSheet()">
                <div role="dialog" aria-modal="true" aria-labelledby="offer-sheet-title" class="flex h-[86dvh] w-full flex-col rounded-t-2xl bg-base-100" x-trap="sheetOpen" data-testid="offer-sheet">
                    <div class="flex items-center justify-between gap-3 px-4 pt-3">
                        <h2 id="offer-sheet-title" class="text-xl font-bold">Posibles horarios</h2>
                        <button type="button" class="btn btn-ghost btn-circle h-11 w-11" aria-label="Cerrar" x-ref="closeSheet" @click="closeSheet()"><x-icon name="o-x-mark" class="h-5 w-5" /></button>
                    </div>
                    @include('academic-load::offer.options')
                </div>
            </div>
        @endif
    @endif
</div>
