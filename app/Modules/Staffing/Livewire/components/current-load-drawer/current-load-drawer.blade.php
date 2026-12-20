{{--
    El cajón de un grupo de «Validar la carga» y «Carga actual» (fila 1.226; maqueta
    `.impeccable/mocks/decision/validar-carga-2026-12/cajon.html`: `x-drawer` a la derecha, hasta 576 px y nunca más ancho
    que la ventana). Sin pestañas: la materia y «CLAVE · grupo», los choques duros vigentes (solo lectura) y, en una
    columna, «Horario» (los mismos campos del cajón del editor de horarios, `<x-scheduling::group-schedule-fields>`),
    «Cupo» (stepper, cuántos caben en su salón y de qué carrera es), «Espacio de la materia», «Docente» (el actual con
    «Quitar»; «Cambiar de docente» plegado con el ranking y la búsqueda; motivo de HC-16 o de quitar) y, si hay `$changes`
    (VC-08, fila 1.228: lo que cambió desde la última revisión), la línea «Cambió …». Un pie fijo con «Cancelar» y un solo «Guardar» (en modo revisión,
    «Guardar y marcar revisado»). Todo sale de las Queries y Actions del componente; aquí solo se pinta.
--}}
<div>
    <x-drawer wire:model.live="show" right close-on-escape class="w-full max-w-xl p-0!" role="dialog" aria-modal="true" aria-labelledby="load-drawer-title" data-testid="load-drawer">
        @if ($show && $group)
            <div class="flex min-h-dvh flex-col" data-testid="load-drawer-body">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="load-drawer-title" class="text-xl leading-tight font-bold">{{ $group->subject->name }}</h2>
                        <p class="mt-0.5 text-neutral">
                            <span class="font-mono">{{ $group->subject->code }}</span> · grupo {{ $group->code }}
                            · {{ $group->ownerCareer?->code }} · Sem. {{ $group->semester }}@if ($group->campus) · {{ $group->campus->code }}@endif
                        </p>
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar" />
                </header>

                @if ($conflicts !== [])
                    <div role="alert" class="mx-5 mt-4 grid gap-1 rounded-field border border-error/40 bg-error/10 px-3 py-2 text-sm" data-testid="load-drawer-conflicts">
                        @foreach ($conflicts as $conflict)
                            <p class="flex items-start gap-2"><x-icon name="o-x-circle" class="mt-0.5 h-4 w-4 shrink-0 text-error" aria-hidden="true" /><span class="min-w-0 break-words"><b class="font-mono text-error">{{ $conflict['rule'] }}</b> · {{ $conflict['message'] }}</span></p>
                        @endforeach
                    </div>
                @endif

                @isset($changes)
                    <p class="mx-5 mt-4 flex items-start gap-2 rounded-field bg-warning/15 px-3 py-2 text-sm text-base-content" data-testid="load-drawer-changed"><x-icon name="o-pencil-square" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /><span>Cambió desde la última revisión: {{ $changes }}</span></p>
                @endisset

                <div class="flex-1" data-testid="group-schedule">
                    <x-scheduling::group-schedule-fields :schedule="$schedule" :panel="$panel" :rows="$rows" :room-id="$roomId" :room-search="$roomSearch" :saved="$saved" :focus-day="$focusDay" :change-day="false" />

                    <div class="grid gap-5 px-5 pb-6">
                        <section class="grid gap-2 border-t border-base-300 pt-4" aria-labelledby="load-capacity-title" data-testid="load-capacity">
                            <h3 id="load-capacity-title" class="text-base font-semibold">Cupo</h3>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                <span class="join">
                                    <button type="button" class="btn btn-sm join-item border-base-300 max-md:h-11" wire:click="stepCapacity(-1)" @disabled(! $canCapacity) aria-label="Quitar un lugar"><x-icon name="o-minus" class="h-4 w-4" aria-hidden="true" /></button>
                                    <input type="text" inputmode="numeric" wire:model.live.debounce.300ms="capacity" @disabled(! $canCapacity) aria-label="Lugares del grupo" data-testid="load-capacity-input"
                                        class="input input-sm join-item w-16 text-center font-mono tabular-nums max-md:h-11" />
                                    <button type="button" class="btn btn-sm join-item border-base-300 max-md:h-11" wire:click="stepCapacity(1)" @disabled(! $canCapacity) aria-label="Agregar un lugar"><x-icon name="o-plus" class="h-4 w-4" aria-hidden="true" /></button>
                                </span>
                                <span class="text-sm text-neutral">lugares @if ($fits) · caben <span class="font-mono">{{ $fits['seats'] }}</span> en <span class="font-mono">{{ $fits['room'] }}</span>@endif · {{ $group->ownerCareer?->code }} es la dueña del grupo</span>
                            </div>
                            @error('capacity') <p class="text-sm text-error" role="alert">{{ $message }}</p> @enderror
                        </section>

                        <section class="grid gap-2" aria-labelledby="load-space-title" data-testid="load-space">
                            <h3 id="load-space-title" class="flex flex-wrap items-baseline justify-between gap-x-3 text-base font-semibold">Espacio de la materia<span class="text-sm font-normal text-neutral">viene de {{ $group->subject->name }}</span></h3>
                            <div class="join justify-self-start" role="group" aria-label="Espacio de la materia">
                                @foreach ($spaces as [$option, $icon])
                                    <button type="button" wire:click="setSpaceChoice('{{ $option->value }}')" @disabled(! $canSpace) aria-pressed="{{ $space === $option->value ? 'true' : 'false' }}" data-space="{{ $option->value }}"
                                        class="btn btn-sm join-item gap-1.5 border-base-300 font-medium shadow-none aria-pressed:btn-primary not-aria-pressed:bg-base-100 max-md:h-11">
                                        <x-icon :name="$icon" class="h-4 w-4" aria-hidden="true" />{{ $option->label() }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="text-sm text-neutral">Aplica a todos los grupos de la materia.</p>
                        </section>

                        <section class="grid gap-2" aria-labelledby="load-teacher-title" data-testid="load-teacher">
                            <h3 id="load-teacher-title" class="text-base font-semibold">Docente</h3>
                            @unless ($canAssign)
                                <div role="note" class="alert alert-soft flex items-start gap-2 text-sm" data-testid="teacher-reason">
                                    <x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{{ $assignReason }}
                                </div>
                            @endunless
                            <div class="flex flex-wrap items-center gap-3 rounded-box border border-base-300 bg-base-200 px-3 py-2.5" data-testid="current-teacher">
                                @if ($group->teacher)
                                    <span @class(['font-semibold', 'line-through text-neutral' => $removing])>{{ $group->teacher->name }}</span>
                                    @if ($canAssign)
                                        <x-button :label="$removing ? 'Conservar' : 'Quitar'" :icon="$removing ? 'o-arrow-uturn-left' : 'o-x-mark'" class="btn-ghost btn-sm ms-auto" wire:click="toggleRemoving" data-testid="unassign" />
                                    @endif
                                @else
                                    <span class="text-neutral">Sin docente</span>
                                @endif
                                @if ($chosen)
                                    <span class="flex items-center gap-1.5 text-sm" data-testid="chosen-teacher"><x-icon name="o-arrow-right" class="h-4 w-4" aria-hidden="true" />Queda <b>{{ $chosen['name'] }}</b></span>
                                @endif
                            </div>

                            @if ($needsReason)
                                <div class="grid gap-2" data-testid="reason-form">
                                    <p class="text-sm">@if ($removing) Escribe el motivo para quitar al docente. @else <b>{{ $chosen['name'] }}</b> {{ $chosen['position'] === null ? 'no está en el ranking' : "ocupa el lugar {$chosen['position']} de {$chosen['size']}" }}. Escribe por qué no eliges al primer lugar <span class="font-mono">(HC-16)</span>. @endif</p>
                                    <x-textarea label="Motivo" wire:model="reason" rows="2" data-testid="reason-input" />
                                    @error('assignment') <p class="text-sm text-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            @if ($canAssign)
                                <details class="group rounded-box border border-base-300" data-testid="change-teacher">
                                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-box px-3 py-2.5 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
                                        <x-icon name="o-chevron-right" class="h-4 w-4 transition-transform group-open:rotate-90" aria-hidden="true" />Cambiar de docente
                                        @if ($canRank)<span class="ms-auto text-sm font-normal text-neutral">Ranking de {{ count($top) }} {{ count($top) === 1 ? 'docente' : 'docentes' }}</span>@endif
                                    </summary>
                                    <div class="grid gap-3 border-t border-base-300 px-3 py-3">
                                        @if ($canRank)
                                            @if ($top === [])
                                                <p class="rounded-box border border-dashed border-base-300 px-3 py-4 text-center text-sm text-neutral" data-testid="ranking-empty">Sin ranking: busca a un docente abajo.</p>
                                            @else
                                                <ul class="divide-y divide-base-300 overflow-hidden rounded-box border border-base-300" role="radiogroup" aria-label="Docentes sugeridos" data-testid="ranking-list">
                                                    @foreach ($top as $row)
                                                        <li wire:key="rank-{{ $row->teacherId }}" data-teacher="{{ $row->teacherId }}">
                                                            <button type="button" role="radio" aria-checked="{{ $newTeacher === $row->teacherId ? 'true' : 'false' }}" wire:click="chooseTeacher('{{ $row->teacherId }}')" data-testid="assign-ranked"
                                                                class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-left hover:bg-base-200 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-checked:bg-primary/5 max-md:min-h-11">
                                                                <span class="w-6 font-mono tabular-nums text-neutral">{{ $row->rank }}</span>
                                                                <span class="min-w-0 flex-1"><span class="font-medium">{{ $row->teacherName }}</span> <span class="text-sm text-neutral">{{ $row->positions }}</span></span>
                                                                <span class="font-mono text-sm tabular-nums">{{ number_format($row->score, 1) }}</span>
                                                                @if ($newTeacher === $row->teacherId)<x-icon name="o-check" class="h-4 w-4 text-primary" aria-hidden="true" />@endif
                                                            </button>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                        @endif
                                        <livewire:staffing::components.teacher-search :group-id="$group->id" :assignable="$canAssign" wire:key="search-{{ $group->id }}" />
                                    </div>
                                </details>
                            @endif
                        </section>
                    </div>
                </div>

                <footer class="sticky bottom-0 z-[1] flex flex-wrap items-center justify-end gap-x-2 gap-y-2 border-t border-base-300 bg-base-100 px-5 py-3.5" data-testid="load-drawer-footer">
                    <x-button label="Cancelar" class="btn-ghost" @click="close()" data-testid="load-drawer-cancel" />
                    <x-button :label="$reviewing ? 'Guardar y marcar revisado' : 'Guardar'" icon="o-check" class="btn-primary" wire:click="save" spinner="save" :disabled="! $reviewing && ! $dirty" data-testid="load-drawer-save" />
                </footer>
            </div>
        @endif
    </x-drawer>
</div>
