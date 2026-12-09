{{--
    «Carga actual» agrupada por docente (vista «Por profesor»): los mismos grupos a la vista que «Por materia», una sección
    plegable por docente y «Sin docente» al final. Solo reacomoda lo que la Query ya cargó. El cupo es texto y el tipo de
    espacio no se edita aquí; «Editar grupo» abre el mismo cajón. Abrir y cerrar es del cliente (Alpine). Espera `$sections`
    (list<CurrentLoadTeacher>) y `$searching`.
--}}
@php
    $plural = fn (int $n, string $one, string $many): string => $n === 1 ? "1 {$one}" : "{$n} {$many}";
    $withLoad = count(array_filter($sections, fn ($section): bool => $section->teacher !== null));
    $orphans = array_sum(array_map(fn ($section): int => $section->teacher === null ? count($section->groups) : 0, $sections));
@endphp
@if ($sections !== [])
    <div class="space-y-4" data-testid="current-load-by-teacher">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm text-neutral">
            <p class="flex flex-wrap gap-x-4" data-testid="teacher-summary">
                <span>{{ $plural($withLoad, 'docente con carga', 'docentes con carga') }}</span>
                @if ($orphans > 0)
                    <span>{{ $plural($orphans, 'grupo sin docente', 'grupos sin docente') }}</span>
                @endif
            </p>
            <div class="flex gap-1">
                <button type="button" class="btn btn-ghost btn-sm max-md:h-11" x-data x-on:click="$dispatch('load-teachers', true)">Expandir todos</button>
                <button type="button" class="btn btn-ghost btn-sm max-md:h-11" x-data x-on:click="$dispatch('load-teachers', false)">Contraer todos</button>
            </div>
        </div>

        @foreach ($sections as $section)
            @php($sectionKey = $section->teacher?->id ?? 'sin-docente')
            <section class="overflow-hidden rounded-box border border-base-300 bg-base-100" data-teacher-section="{{ $sectionKey }}" wire:key="teacher-{{ $sectionKey }}-{{ $searching ? 's' : 'n' }}"
                x-data="{ open: @js($searching || $loop->first) }" x-on:load-teachers.window="open = $event.detail">
                <h2>
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-expanded="{{ $searching || $loop->first ? 'true' : 'false' }}"
                        @class(['flex min-h-13 w-full flex-wrap items-center gap-x-3.5 gap-y-1.5 px-4 py-2 text-start', 'bg-base-200' => $section->teacher !== null, 'bg-warning/10' => $section->teacher === null])>
                        <x-icon name="o-chevron-right" class="h-4 w-4 shrink-0 transition-transform" x-bind:class="open && 'rotate-90'" />
                        <span class="min-w-48 flex-1 font-semibold">
                            @if ($section->teacher !== null)
                                {{ $section->teacher->name }}
                            @else
                                <x-core::missing-chip label="Sin docente" />
                            @endif
                        </span>
                        <span class="text-sm font-normal text-neutral">{{ $plural(count($section->groups), 'grupo', 'grupos') }}</span>
                        <span class="whitespace-nowrap rounded border border-base-content/25 bg-base-100 px-[7px] py-px font-mono text-xs font-medium">{{ $plural($section->credits, 'crédito', 'créditos') }}</span>
                        <span class="whitespace-nowrap text-end text-xs font-medium" title="Horas frente a grupo a la semana, en esta carga y con los filtros puestos" aria-label="Horas frente a grupo a la semana, en esta carga y con los filtros puestos"><span class="font-mono tabular-nums">{{ $section->hours }}</span> {{ $section->hours === 1 ? 'hora' : 'horas' }} a la semana</span>
                    </button>
                </h2>
                <ul class="divide-y divide-base-300 border-t border-base-300" x-show="open" x-cloak>
                    @foreach ($section->groups as $row)
                        @php($group = $row->group)
                        {{-- LV-01: el grupo con docente va en la superficie «asignado». --}}
                        <li @class(['grid gap-2 py-3 pr-4 md:grid-cols-[minmax(0,1.4fr)_minmax(0,12.5rem)_minmax(0,1.5fr)_auto] md:items-center md:gap-4', 'pl-4' => ! $row->hasTeacher(), 'pl-5 '.\App\Modules\Core\Support\AssignedSurface::SURFACE => $row->hasTeacher()]) data-group="{{ $group->id }}" @if ($row->hasTeacher()) data-assigned @endif wire:key="teacher-group-{{ $group->id }}">
                            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-semibold"><x-core::subject-link :id="$group->subject->id" :name="$group->subject->name" /></span>
                                <span class="whitespace-nowrap rounded border border-base-content/25 bg-base-100 px-[7px] py-px font-mono text-xs font-medium">{{ $plural((int) $group->subject->credits, 'crédito', 'créditos') }}</span>
                            </div>
                            <x-core::group-ref :subject-code="$group->subject->code" :group-code="$group->code" :career="$group->ownerCareer?->code" :career-name="$group->ownerCareer?->name"
                                :semester="$group->semester" :campus="$group->campus" :assigned="$row->hasTeacher()" />
                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach ($row->chips as $chip)
                                    <x-core::session-chip :label="$chip['label']" :room-id="$chip['roomId']" :room="$chip['room']" :virtual="$chip['virtual']" />
                                @endforeach
                                @if ($row->unscheduled)
                                    <x-core::missing-chip label="Sin horario" />
                                @endif
                                @if ($row->mixedRooms)
                                    <x-core::notice-chip label="Salones distintos" message="Sus sesiones usan más de un salón (aviso, no impide cerrar)" data-testid="mixed-rooms" />
                                @endif
                                @foreach ($row->conflicts as $conflict)
                                    <x-core::conflict-chip :label="'Choque · '.$conflict['rule']" :message="$conflict['message']" />
                                @endforeach
                            </div>
                            <div class="grid justify-items-start gap-1 text-sm whitespace-nowrap">
                                <span><span class="text-neutral">Cupo</span> <span class="font-mono text-xs text-base-content">{{ $group->capacity }}</span></span>
                                <button type="button" class="link" wire:click="$dispatchTo('staffing::components.current-load-drawer', 'open-load-group', { id: '{{ $group->id }}' })" data-testid="open-group">Editar grupo</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
@endif
