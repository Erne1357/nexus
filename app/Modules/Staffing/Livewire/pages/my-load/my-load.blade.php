{{--
    La carga del docente (tareas 3.10 y 1.234), maqueta B «Lista y semana»: primero «Sus grupos», por hora, con los inscritos
    del SII si el periodo tiene oferta, y debajo «Su semana», en columnas por día. Antes, la ecuación de horas (base − otra modalidad − asignadas = restantes),
    los días de lunes a viernes (el sábado solo con sesiones) con un bloque por sesión (materia, grupo, salón, campus y,
    si el grupo tiene una solicitud abierta, su estado), el hueco entre dos sesiones y el traslado cuando el campus
    cambia, con sus minutos libres (SC-09: con menos del mínimo, en aviso). Los días van en columnas cuando su caja mide
    56rem o más; antes, uno debajo de otro. Al final «Mis solicitudes» con el modal «Solicitar cambio» (tarea 3.11).
    Con una carga publicada, bajo el título, «Publicado el … · vN» (P8). Todo viene de MyLoadQuery y
    MyChangeRequestsQuery.

    Lenguaje de la carga (tarea 1.121): todo bloque es un grupo suyo, así que va en lila con el riel de 4 px (LV-01; antes
    el color decía el campus). El campus lo dice `x-core::campus-tag` y el cambio de campus, la línea «Traslado» (SC-09,
    en `warning` si el tiempo no alcanza). La materia es `x-core::subject-link` y el salón `x-core::room-link` (al mapa)
    o el faltante «Sin salón» (LV-03).
--}}
@use('App\Modules\Core\Support\AssignedSurface')
<div class="space-y-4">
    <div>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <h1 class="text-2xl font-bold leading-tight md:text-3xl">{{ $term ? 'Carga de '.$term->name : 'Carga Semestre Actual' }}</h1>
            {{-- HT-02: el horario de trabajo en la hoja del SII; el navegador lo abre en otra pestaña para imprimirlo. --}}
            @if ($offer !== null)
                <a href="{{ route('staffing.my-load.schedule', $period === '' ? [] : ['periodo' => $period]) }}" target="_blank" rel="noopener" class="btn btn-primary max-md:w-full" data-testid="print-schedule">
                    <x-icon name="o-printer" class="h-5 w-5" aria-hidden="true" />Imprimir horario
                </a>
            @endif
        </div>
        @if ($offer !== null)
            <p class="mt-1.5 text-sm text-neutral" data-testid="my-load-enrollment-date">
                {{ $offer['enrollment'] && $offer['updated_at'] !== null
                    ? 'Inscritos al '.$offer['updated_at']->timezone('America/Ciudad_Juarez')->locale('es')->isoFormat('D [de] MMMM, HH:mm').', según el SII.'
                    : 'La inscripción todavía no abre en el SII.' }}
            </p>
        @elseif ($fromSii)
            <p class="mt-1.5 text-sm text-neutral" data-testid="my-load-sii-source">Horario del SII del periodo {{ $term->name }}. Solo lectura.</p>
        @endif
        @if ($planning)
            <div class="mt-2 flex items-center gap-2" data-testid="my-load-term-picker">
                <label for="my-load-period" class="text-sm text-neutral">Periodo</label>
                <select id="my-load-period" wire:model.live="period" class="select select-sm w-auto max-md:h-11">
                    {{-- El que se ve sin elegir lleva el valor vacío: así el selector y la página dicen lo mismo. --}}
                    @foreach ($periods as $id => $name)
                        <option value="{{ $period === '' && $id === $term->id ? '' : $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @if (($load['published'] ?? []) !== [])
            <p class="mt-0.5 flex flex-wrap gap-x-4 text-sm text-neutral" data-testid="my-load-published">@include('staffing::shared.published', ['stamps' => $load['published']])</p>
        @endif
    </div>

    @if ($teacher === null)
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="my-load-empty">
            Su usuario no está ligado a una ficha de docente activa. Pida a su jefe de departamento que la vincule para ver su carga.
        </div>
    @elseif ($load === null)
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="my-load-empty">No hay un periodo activo.</div>
    @else
        @php $h = $load['hours']; @endphp
        <div class="grid grid-cols-2 overflow-hidden rounded-box border border-base-300 bg-base-100 md:flex md:items-stretch" role="group" aria-label="Sus horas" data-testid="my-load-hours">
            {{-- HC-08 (tarea 1.50): el tope es el de su banda de horas frente a grupo (+2, art. 147), el de honorarios o lo que autorizó su casilla. --}}
            <div class="min-w-0 px-4 py-3 md:flex-1">
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">{{ $h['no_plaza'] ? 'Sin plaza docente' : ($h['administrative'] !== null ? 'Tope con su plaza administrativa' : ($h['honorarios_cap'] !== null ? 'Tope de honorarios' : ($h['limit'] > $h['band_limit'] ? 'Autorizadas' : 'Tope de su carga'))) }}</span>
                <b class="block font-mono text-3xl leading-tight" data-testid="hours-base">{{ $h['limit'] }}<small class="text-sm font-normal text-neutral"> h</small></b>
                @if ($h['no_plaza'])
                    {{-- PL-04 (tarea 1.83): sin plaza docente no hay banda; todas sus horas son de honorarios. --}}
                    <span class="text-sm text-neutral" data-testid="hours-band">{{ \App\Modules\Scheduling\Rules\TeacherHourLimit::NO_PLAZA_LABEL }}</span>
                @elseif ($h['administrative'] !== null)
                    <span class="text-sm text-neutral" data-testid="hours-band">{{ $h['administrative_cap'] }} h − plaza administrativa <span class="font-mono">{{ $h['administrative'] }}</span> h</span>
                @elseif ($h['honorarios_cap'] === null)
                    <span class="text-sm text-neutral" data-testid="hours-band">Frente a grupo <span class="font-mono">{{ $h['teaching'] }}</span> h ({{ $h['band_from'] }} a {{ $h['band_to'] }}){{ $h['tolerance'] > 0 ? " + {$h['tolerance']} de tolerancia" : '' }}{{ $h['limit'] > $h['band_limit'] ? ', con su casilla' : '' }}</span>
                @endif
            </div>
            <div class="hidden items-center px-0.5 font-mono text-2xl text-neutral md:flex" aria-hidden="true">−</div>
            <div class="min-w-0 px-4 py-3 md:flex-1">
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Otra modalidad</span>
                <b class="block font-mono text-3xl leading-tight" data-testid="hours-external">{{ $h['external'] }}<small class="text-sm font-normal text-neutral"> h</small></b>
                <span class="flex flex-wrap gap-x-3 text-sm text-neutral">
                    @forelse ($h['sources'] as $source)
                        <span>{{ $source['source'] }} <span class="font-mono">{{ $source['hours'] }} h</span></span>
                    @empty
                        <span>Sin carga académica en otra modalidad</span>
                    @endforelse
                </span>
            </div>
            <div class="hidden items-center px-0.5 font-mono text-2xl text-neutral md:flex" aria-hidden="true">−</div>
            <div class="min-w-0 px-4 py-3 max-md:border-t max-md:border-base-300 md:flex-1">
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Asignadas</span>
                <b class="block font-mono text-3xl leading-tight" data-testid="hours-assigned">{{ $h['assigned'] }}<small class="text-sm font-normal text-neutral"> h</small></b>
                <span class="text-sm text-neutral">{{ count($load['groups']) }} {{ count($load['groups']) === 1 ? 'grupo' : 'grupos' }}</span>
                {{-- PL-02: las materias que ocupan su horario sin contar en su carga (las tutorías) se nombran bajo sus asignadas. --}}
                @php $notCounted = collect($load['groups'])->reject(fn (array $group): bool => $group['counts_teacher_hours'])->pluck('subject_name')->unique()->implode(', '); @endphp
                @if ($notCounted !== '')
                    <span class="block text-sm text-neutral" data-testid="hours-not-counted">Incluye {{ $notCounted }}, que no cuenta en su carga</span>
                @endif
            </div>
            <div class="hidden items-center px-0.5 font-mono text-2xl text-neutral md:flex" aria-hidden="true">=</div>
            <div @class(['min-w-0 px-4 py-3 max-md:border-t max-md:border-base-300 md:flex-1 lg:flex-none', 'bg-success/10 text-success' => $h['remaining'] >= 0, 'bg-warning/10 text-warning' => $h['remaining'] < 0])>
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] lg:whitespace-nowrap">Actividades de Apoyo/<wbr>Administración</span>
                <b class="block font-mono text-3xl leading-tight" data-testid="hours-remaining">{{ $h['remaining'] }}<small class="text-sm font-normal"> h</small></b>
                @if ($h['remaining'] < 0 && ! $h['no_plaza'])
                    <span class="text-sm">{{ $h['administrative'] !== null ? 'Pasa del tope de su plaza' : 'Pasa de su carga' }}</span>
                @endif
            </div>
        </div>
        @if ($h['over_band'])
            <p role="note" @class(['flex items-start gap-2 text-sm', 'text-warning' => ! $h['accepted'], 'text-neutral' => $h['accepted']]) data-testid="hours-notice">
                <x-icon :name="$h['accepted'] ? 'o-check-circle' : 'o-document-text'" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                @if ($h['administrative'] !== null)
                    Pasa del tope de {{ $h['administrative_cap'] }} h de su plaza administrativa: Nexus no deja asignarle más clases.
                @else
                    {{ $h['accepted'] ? 'Pasa de su banda de horas frente a grupo; lo aceptó con la casilla.' : (($h['honorarios_eligible'] ?? true) === false ? 'Pasa su banda de horas frente a grupo: requiere oficio de conformidad.' : 'Pasa de sus horas de nombramiento: '.($h['extra_label'] ?? $h['extra'].' h extra · honorarios por autorizar (jefe de depto)').'.') }}
                @endif
            </p>
        @endif

        @if ($load['groups'] === [])
            <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="my-load-no-groups">Todavía no tiene grupos asignados en este periodo.</div>
        @else
            @include('staffing::my-load.groups')

            <h2 class="pt-2 text-lg font-bold">Su semana</h2>
            <div class="@container overflow-hidden rounded-box border border-base-300 bg-base-100">
                <div @class(['grid', '@[56rem]:grid-cols-5' => count($load['days']) === 5, '@[56rem]:grid-cols-6' => count($load['days']) === 6]) data-testid="my-load-days">
                    @foreach ($load['days'] as $number => $day)
                        <section class="flex min-w-0 flex-col border-t border-base-300 first:border-t-0 @[56rem]:border-l @[56rem]:border-t-0 @[56rem]:first:border-l-0" aria-label="{{ $day['name'] }}" data-testid="day-{{ $number }}">
                            <h2 class="flex items-baseline justify-between bg-secondary/40 px-3 py-2 text-[11.5px] font-semibold uppercase tracking-[0.09em] text-neutral">
                                {{ $day['name'] }}
                                <small class="font-mono text-xs normal-case tracking-normal">{{ $day['hours'] > 0 ? $day['hours'].' h' : '—' }}</small>
                            </h2>
                            <div class="flex flex-1 flex-col gap-1.5 p-2">
                                @forelse ($day['blocks'] as $block)
                                    @if ($transfer = $block['transfer'])
                                        <p data-testid="transfer" data-short="{{ $transfer['short'] ? 'true' : 'false' }}"
                                            @if ($transfer['short']) title="Tiene menos de {{ $this::span($load['travel_minutes']) }} para llegar al otro campus." @endif
                                            @class([
                                                'flex items-center gap-1.5 rounded-field border border-dashed px-2 py-1 text-xs font-medium',
                                                'border-warning/60 bg-warning/10 text-warning' => $transfer['short'],
                                                'border-base-300 text-neutral' => ! $transfer['short'],
                                            ])>
                                            <x-icon :name="$transfer['short'] ? 'o-exclamation-triangle' : 'o-arrows-right-left'" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                            <span>Traslado {{ $transfer['from'] }} → {{ $block['campus_code'] }} · <span class="font-mono">{{ $this::span($transfer['free_minutes']) }}</span></span>
                                        </p>
                                    @endif
                                    @if ($block['gap'])
                                        <p class="px-1 text-xs text-neutral" data-testid="gap">Hueco de {{ $this::span($block['gap']) }}</p>
                                    @endif
                                    <div class="flex min-w-0 flex-col gap-0.5 rounded-field border {{ AssignedSurface::BORDER }} py-2 ps-3.5 pe-2.5 {{ AssignedSurface::SURFACE }}" data-testid="block-{{ $block['group_id'] }}" data-campus="{{ $block['campus_code'] }}">
                                        <b class="line-clamp-2 text-sm leading-tight"><x-core::subject-link :id="$block['subject_id'] ?? null" :name="$block['subject_name']" /></b>
                                        <span class="font-mono text-xs text-neutral">{{ $block['time'] }}</span>
                                        @unless ($block['counts_teacher_hours'])
                                            {{-- PL-02 (tarea 1.73): ocupa su horario, pero sus horas no cuentan en su carga (supuesto por confirmar). --}}
                                            <span class="text-xs text-neutral" data-testid="no-teacher-hours-{{ $block['group_id'] }}"><span class="font-mono">0 h</span> · no cuenta en su carga</span>
                                        @endunless
                                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                            <span class="font-mono font-semibold {{ AssignedSurface::KEY }}">{{ $block['group_code'] }}</span>
                                            <x-core::room-link :id="$block['room_id'] ?? null" :code="$block['room']" />
                                            <x-core::campus-tag :campus="($block['campus_code'] ?? '') === '' ? null : (object) ['code' => $block['campus_code'], 'name' => $block['campus_name']]" size="xs" />
                                        </span>
                                        @if ($open = $mine['groups'][$block['group_id']]['open'] ?? null)
                                            <span @class(['mt-0.5 flex items-start gap-1 text-xs font-medium', 'text-warning' => $open === \App\Modules\Staffing\Enums\ChangeRequestStatus::Pending, 'text-info' => $open === \App\Modules\Staffing\Enums\ChangeRequestStatus::Approved]) data-testid="request-open-{{ $block['group_id'] }}">
                                                <x-icon :name="$open->icon()" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />Solicitud {{ mb_strtolower($open->label()) }}
                                            </span>
                                        @endif
                                    </div>
                                @empty
                                    <p class="px-1 py-2 text-sm text-neutral">Sin clases</p>
                                @endforelse
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- OF-03: con oferta del SII no se piden cambios aquí; las solicitudes que ya hizo se siguen viendo. --}}
        @if ($offer === null || $mine['requests'] !== [])
            @include('staffing::my-load.requests')
        @endif

        @if ($canRequest)
        <x-modal wire:model="showRequest" box-class="max-w-xl" aria-labelledby="request-title" data-testid="request-modal">
            @if ($showRequest)
                @include('staffing::my-load.request-form')
            @endif
        </x-modal>
        @endif
    @endif
</div>
