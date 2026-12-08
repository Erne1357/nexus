{{--
    Validar la carga (tarea 1.93, VC-01 y VC-02; maqueta 1-coord-b «Lista y panel»): encabezado con la carrera, la
    modalidad, el periodo y el estado de la validación; la nota; la barra (búsqueda, semestre y segmento «Todas» / «Con
    observación»); la tabla de materias con sus grupos, lugares, espacio y observación, y al final «Falta una materia». A
    la derecha (desde 1100 px; debajo de la tabla en pantallas menores) un panel fijo con «Tus observaciones» y la tarjeta
    de «Validar la carga». La observación va en un cajón y la confirmación de validar en un modal (ADR-0023). Todo sale de
    CareerLoadQuery.
--}}
<div class="space-y-5" data-testid="validation-career-page">
    @if ($board === null)
        <h1 class="text-2xl font-bold leading-tight md:text-3xl">Validar la carga</h1>
        <x-core::modality-scope :options="$modalityOptions" :selected="$shownModality->code" class="w-full md:w-56" />
        @if (count($careerOptions) > 1)
            <x-select label="Carrera" wire:model.live="carrera" :options="$careerOptions" class="select-sm w-full md:w-72" data-testid="validation-career-select" />
        @endif
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="validation-career-empty">{{ $message }}</div>
    @else
        @php($validation = $board->validation)
        @php($pending = $board->pendingObservations())
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold leading-tight md:text-3xl">Validar la carga</h1>
                <p class="mt-1.5 text-neutral" data-testid="validation-career-meta">{{ $board->career->name }} · {{ $board->modality->name }} · {{ $board->term->name }}</p>
            </div>
            @if ($validation)
                <x-core::status-badge tone="success" :label="'Validada · '.($validatedBy?->name ?? 'Sin nombre').' · '.$validation->validated_at->timezone('America/Ciudad_Juarez')->format('d/m/Y H:i')" data-testid="validation-status" />
            @else
                <x-core::status-badge tone="neutral" label="Sin validar" data-testid="validation-status" />
            @endif
        </div>

        @if ($modalityOptions->count() > 1)
            <x-core::modality-scope :options="$modalityOptions" :selected="$shownModality->code" class="w-full md:w-56" />
        @endif
        @if (count($careerOptions) > 1)
            <x-select label="Carrera" wire:model.live="carrera" :options="$careerOptions" class="select-sm w-full md:w-72" data-testid="validation-career-select" />
        @endif

        <x-alert icon="o-information-circle" class="alert-info alert-soft text-sm" data-testid="validation-note">
            Revisa que la carga traiga lo que propusiste. Si falta o sobra algo, márcalo con una observación: la atienden el jefe y el jefe de proyecto docente del departamento que imparte la materia. Validar no detiene la orden de selección.
        </x-alert>

        <div class="grid gap-5 min-[1100px]:grid-cols-[minmax(0,1fr)_21rem] min-[1100px]:items-start">
            <section class="min-w-0 space-y-3" aria-label="Materias de la carga">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="w-full md:w-72">
                        <x-input wire:model.live.debounce.300ms="q" icon="o-magnifying-glass" placeholder="Materia o grupo" aria-label="Buscar materia o grupo" clearable data-testid="search" />
                    </div>
                    <div class="w-full md:w-52">
                        <x-select wire:model.live="semestre" :options="$semesterOptions" aria-label="Semestre" data-testid="semester" />
                    </div>
                    <div role="group" aria-label="Segmento" class="join" data-testid="segments">
                        <button type="button" wire:click="$set('segmento', 'todas')" aria-pressed="{{ $segmento === 'todas' ? 'true' : 'false' }}" @class(['btn btn-sm join-item max-md:h-11', 'btn-primary' => $segmento === 'todas'])>Todas <span class="font-mono tabular-nums">{{ count($board->subjects) }}</span></button>
                        <button type="button" wire:click="$set('segmento', 'con-observacion')" aria-pressed="{{ $segmento === 'con-observacion' ? 'true' : 'false' }}" @class(['btn btn-sm join-item max-md:h-11', 'btn-primary' => $segmento === 'con-observacion'])>Con observación <span class="font-mono tabular-nums">{{ $withObservation }}</span></button>
                    </div>
                </div>

                {{-- Desde md, la tabla; en celular cada materia es un bloque apilado (DESIGN.md, «Revisión por registro»). --}}
                <ul class="space-y-3 md:hidden" data-testid="validation-cards">
                    @foreach ($visible as $row)
                        <li class="space-y-2 rounded-box border border-base-300 bg-base-100 p-3" wire:key="card-{{ $row->subject->id }}-{{ $row->department->id }}" data-subject="{{ $row->subject->code }}">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-sm tabular-nums text-neutral">Sem. {{ $row->semester }}</span>
                                <div class="min-w-0">
                                    <div class="font-semibold leading-snug">{{ $row->subject->name }}</div>
                                    <div class="font-mono text-xs text-neutral">{{ $row->subject->code }}@if ((string) $row->department->getKey() !== (string) $majorityDepartment) · {{ $row->department->code }}@endif</div>
@if ((string) $row->department->getKey() !== (string) $row->subject->department_id)
<span class="badge badge-sm badge-info badge-soft mt-1" data-testid="teaching-tag">Imparte: {{ $row->department->name }}</span>
@endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
@foreach ($row->groups as $line)
@forelse ($line['chips'] as $chip)
<span class="whitespace-nowrap rounded bg-base-200 px-1.5 py-0.5 font-mono text-xs font-medium"><b>{{ $line['group']->code }}</b> {{ $chip['label'] }}</span>
@empty
<span class="whitespace-nowrap rounded border border-dashed border-warning px-1.5 py-0.5 font-mono text-xs"><b>{{ $line['group']->code }}</b> Sin horario</span>
@endforelse
@endforeach
                            </div>
                            <p class="text-sm text-neutral"><span class="font-mono tabular-nums text-base-content">{{ $row->seats }}</span> lugares · {{ $row->subject->required_space?->label() ?? 'Sin marcar' }}</p>
@if ($row->observation)
<button type="button" class="btn btn-sm max-md:h-11 max-md:w-full {{ $row->observation->isPending() ? 'btn-warning btn-soft' : 'btn-success btn-soft' }}"
@if ($row->observation->isPending()) wire:click="editObservation('{{ $row->observation->id }}')" @else wire:click="openObservation('{{ $row->subject->id }}')" @endif data-testid="observation-badge">
<x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />{{ $row->observation->kind->label() }}@unless ($row->observation->isPending()) · atendida @endunless
</button>
@else
<button type="button" class="btn btn-sm btn-ghost max-md:h-11 max-md:w-full max-md:border-base-300" wire:click="openObservation('{{ $row->subject->id }}')" aria-label="Observar {{ $row->subject->name }}" data-testid="observe">
<x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />Observación
</button>
@endif
@if ($canTeach)
<button type="button" class="btn btn-sm btn-ghost max-md:h-11 max-md:w-full max-md:border-base-300" wire:click="openTeaching('{{ $row->subject->id }}')" aria-label="Departamento que imparte {{ $row->subject->name }}" data-testid="teaching-open">
<x-icon name="o-building-office-2" class="h-4 w-4" aria-hidden="true" />Imparte
</button>
@endif
                        </li>
                    @endforeach
                    @if ($visible === [])
                        <li class="rounded-box border border-base-300 bg-base-100 py-6 text-center text-neutral">No hay materias con ese filtro.</li>
                    @endif
                    <li>
                        <button type="button" class="btn btn-sm btn-ghost w-full max-md:h-11" wire:click="openMissingSubject"><x-icon name="o-plus" class="h-4 w-4" aria-hidden="true" />Falta una materia que no está en la carga</button>
                    </li>
                </ul>

                <div class="hidden overflow-x-auto rounded-box border border-base-300 bg-base-100 md:block">
                    <table class="table table-sm" data-testid="validation-table">
                        <thead>
                            <tr class="bg-base-200 text-base-content">
                                <th class="text-right">Sem.</th>
                                <th class="min-w-44">Materia</th>
                                <th>Grupos</th>
                                <th class="text-right">Lugares</th>
                                <th class="whitespace-nowrap">Espacio</th>
                                <th><span class="sr-only">Observación</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($visible as $row)
                                <tr wire:key="subject-{{ $row->subject->id }}-{{ $row->department->id }}" data-subject="{{ $row->subject->code }}">
                                    <td class="text-right font-mono tabular-nums">{{ $row->semester }}</td>
                                    <td>
                                        <div class="font-semibold">{{ $row->subject->name }}</div>
                                        <div class="font-mono text-xs text-neutral">{{ $row->subject->code }}@if ((string) $row->department->getKey() !== (string) $majorityDepartment) · {{ $row->department->code }}@endif</div>
@if ((string) $row->department->getKey() !== (string) $row->subject->department_id)
<span class="badge badge-sm badge-info badge-soft mt-1" data-testid="teaching-tag">Imparte: {{ $row->department->name }}</span>
@endif
                                    </td>
                                    <td><div class="flex flex-wrap gap-1.5">
@foreach ($row->groups as $line)
@forelse ($line['chips'] as $chip)
<span class="whitespace-nowrap rounded bg-base-200 px-1.5 py-0.5 font-mono text-xs font-medium"><b>{{ $line['group']->code }}</b> {{ $chip['label'] }}</span>
@empty
<span class="whitespace-nowrap rounded border border-dashed border-warning px-1.5 py-0.5 font-mono text-xs"><b>{{ $line['group']->code }}</b> Sin horario</span>
@endforelse
@endforeach
                                    </div></td>
                                    <td class="text-right font-mono tabular-nums">{{ $row->seats }}</td>
                                    <td class="whitespace-nowrap">{{ $row->subject->required_space?->label() ?? 'Sin marcar' }}</td>
                                    <td class="text-right whitespace-nowrap">
@if ($row->observation)
<button type="button" class="btn btn-sm max-md:h-11 max-md:w-full {{ $row->observation->isPending() ? 'btn-warning btn-soft' : 'btn-success btn-soft' }}"
@if ($row->observation->isPending()) wire:click="editObservation('{{ $row->observation->id }}')" @else wire:click="openObservation('{{ $row->subject->id }}')" @endif data-testid="observation-badge">
<x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />{{ $row->observation->kind->label() }}@unless ($row->observation->isPending()) · atendida @endunless
</button>
@else
<button type="button" class="btn btn-sm btn-ghost max-md:h-11 max-md:w-full max-md:border-base-300" wire:click="openObservation('{{ $row->subject->id }}')" aria-label="Observar {{ $row->subject->name }}" data-testid="observe">
<x-icon name="o-flag" class="h-4 w-4" aria-hidden="true" />Observación
</button>
@endif
@if ($canTeach)
<button type="button" class="btn btn-sm btn-ghost max-md:h-11 max-md:w-full max-md:border-base-300" wire:click="openTeaching('{{ $row->subject->id }}')" aria-label="Departamento que imparte {{ $row->subject->name }}" data-testid="teaching-open">
<x-icon name="o-building-office-2" class="h-4 w-4" aria-hidden="true" />Imparte
</button>
@endif
                                    </td>
                                </tr>
                            @endforeach
                            @if ($visible === [])
                                <tr><td colspan="6" class="py-6 text-center text-neutral" data-testid="validation-none">No hay materias con ese filtro.</td></tr>
                            @endif
                            <tr>
                                <td colspan="6">
                                    <button type="button" class="btn btn-sm btn-ghost" wire:click="openMissingSubject" data-testid="missing-subject">
                                        <x-icon name="o-plus" class="h-4 w-4" aria-hidden="true" />Falta una materia que no está en la carga
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <aside class="space-y-4 min-[1100px]:sticky min-[1100px]:top-4" aria-label="Observaciones y validación">
                <section class="rounded-box border border-base-300 bg-base-100 p-4" aria-labelledby="mine-title" data-testid="my-observations">
                    <h2 id="mine-title" class="text-base font-bold">Tus observaciones</h2>
                    @if ($board->observations === [])
                        <p class="mt-2 text-sm text-neutral">Aún no observas nada.</p>
                    @else
                        <ul class="mt-3 divide-y divide-base-300">
                            @foreach ($board->observations as $observation)
                                <li class="space-y-1 py-2.5 text-sm" wire:key="obs-{{ $observation->id }}" data-observation="{{ $observation->id }}">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-core::status-badge :tone="$observation->isPending() ? 'warning' : 'success'" :label="$observation->kind->label().($observation->quantity ? ' · '.$observation->quantity : '')" />
                                    </div>
                                    <div><span class="font-mono text-xs text-neutral">{{ $observation->subject?->code }}</span> {{ $observation->subject?->name }}</div>
                                    @if ($observation->note)
                                        <p class="text-neutral">{{ $observation->note }}</p>
                                    @endif
                                    @if ($observation->resolved_at)
                                        <p class="text-neutral">Atendida por {{ $observation->resolver?->name ?? 'el departamento' }} · {{ $observation->resolved_at->timezone('America/Ciudad_Juarez')->format('d/m/Y') }}@if ($observation->resolution_note) · {{ $observation->resolution_note }}@endif</p>
                                    @elseif ($observation->isPending())
                                        <div class="flex gap-3">
                                            <button type="button" class="link max-md:py-2" wire:click="editObservation('{{ $observation->id }}')">Editar</button>
                                            <button type="button" class="link max-md:py-2" wire:click="withdraw('{{ $observation->id }}')">Retirar</button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="rounded-box border border-base-300 bg-base-100 p-4" aria-labelledby="validate-title" data-testid="validate-card">
                    <h2 id="validate-title" class="text-base font-bold">Validar la carga</h2>
                    <p class="mt-2 text-sm">Validas lo que ves hoy: {{ count($board->subjects) }} materias, {{ $board->groups() }} grupos, {{ $board->seats() }} lugares, con {{ $pending }} {{ $pending === 1 ? 'observación pendiente' : 'observaciones pendientes' }}.</p>
                    <x-button :label="$validation ? 'Validar de nuevo' : 'Validar la carga'" icon="o-check" class="btn-primary mt-3 w-full max-md:h-11" wire:click="confirmValidate" data-testid="validate" />
                    <p class="mt-2 text-sm text-neutral">Si después cambia, puedes volver a validar.</p>
                </section>
            </aside>
        </div>

        <x-drawer wire:model.live="showObservation" right close-on-escape class="w-full max-w-[480px] p-0!" role="dialog" aria-modal="true" aria-labelledby="observation-title" data-testid="observation-drawer">
            <form wire:submit="saveObservation" class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="observation-title" class="text-xl font-bold leading-tight">{{ $editingId ? 'Editar la observación' : 'Nueva observación' }}</h2>
                        @if ($formSubject)
                            <p class="mt-1 text-sm text-neutral"><span class="font-mono">{{ $formSubject->subject->code }}</span> {{ $formSubject->subject->name }}</p>
                        @endif
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle max-md:h-11 max-md:w-11" @click="close()" aria-label="Cerrar el panel" />
                </header>

                <div class="flex-1 space-y-4 px-5 pt-4 pb-6">
                    @error('observation')
                        <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft text-sm" :title="$message" />
                    @enderror

                    <fieldset>
                        <legend class="mb-1.5 text-sm font-medium">Qué observas</legend>
                        <div class="flex flex-wrap gap-1.5" data-testid="kinds">
                            @foreach ($kinds as $option)
                                @continue($editingId !== null && $option->value === 'missing_subject' && $kind !== 'missing_subject')
                                @continue($editingId === null && $option->value === 'missing_subject' && $kind !== 'missing_subject')
                                @continue($kind === 'missing_subject' && $option->value !== 'missing_subject')
                                <button type="button" wire:click="$set('kind', '{{ $option->value }}')" aria-pressed="{{ $kind === $option->value ? 'true' : 'false' }}" data-testid="kind-{{ $option->value }}"
                                    @class(['btn btn-sm max-md:h-11', 'btn-primary' => $kind === $option->value])>{{ $option->label() }}</button>
                            @endforeach
                        </div>
                        @error('kind') <p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p> @enderror
                    </fieldset>

                    @if ($kind === 'missing_subject' && $editingId === null)
                        <x-select wire:model.live="subjectId" label="Materia que falta" :options="$missing->map(fn ($subject) => ['id' => $subject->id, 'name' => $subject->code.' · '.$subject->name])->all()" placeholder="Elige una materia" placeholder-value="" data-testid="missing-select" />
                    @endif

                    @if ($kind === 'change_seats' && $formSubject && count($formSubject->groups) > 0)
                        <x-select wire:model="groupId" label="Grupo" :options="collect($formSubject->groups)->map(fn ($line) => ['id' => $line['group']->id, 'name' => 'Grupo '.$line['group']->code.' · '.$line['group']->capacity.' lugares'])->prepend(['id' => '', 'name' => 'Todos los grupos'])->all()" data-testid="group-select" />
                    @endif

                    @if ($needsQuantity)
                        <div>
                            <x-input wire:model="quantity" type="number" min="1" inputmode="numeric" class="font-mono"
                                :label="match ($kind) {
                                    'change_seats' => 'Lugares por grupo',
                                    'missing_subject' => 'Grupos que pides',
                                    default => $formSubject ? 'Hay '.count($formSubject->groups).' · propusiste' : 'Propusiste',
                                }" data-testid="quantity" />
                            @error('quantity') <p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div>
                        <x-textarea wire:model="note" label="Nota" rows="3" maxlength="500" hint="{{ $kind === 'other' ? 'Obligatoria en «Otra».' : 'Opcional, hasta 500 caracteres.' }}" data-testid="note" />
                        @error('note') <p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <p class="text-sm text-neutral" data-testid="destination">
                        Va a: <span class="font-medium text-base-content">{{ $formDepartment?->name ?? 'el departamento que imparte la materia' }}</span>
                    </p>
                </div>

                <footer class="flex flex-col-reverse gap-2 border-t border-base-300 px-5 py-3 sm:flex-row sm:justify-end">
                    <x-button label="Cancelar" class="max-sm:h-11" @click="close()" />
                    <x-button type="submit" label="Guardar la observación" icon="o-check" class="btn-primary max-sm:h-11" spinner="saveObservation" data-testid="save-observation" />
                </footer>
            </form>
        </x-drawer>

        <x-drawer wire:model.live="showTeaching" right close-on-escape class="w-full max-w-[480px] p-0!" role="dialog" aria-modal="true" aria-labelledby="teaching-title" data-testid="teaching-drawer">
            <div class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="teaching-title" class="text-xl font-bold leading-tight">Departamento que imparte</h2>
                        @if ($teachingSubjectRow)
                            <p class="mt-1 text-sm text-neutral"><span class="font-mono">{{ $teachingSubjectRow->subject->code }}</span> {{ $teachingSubjectRow->subject->name }}</p>
                        @endif
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle max-md:h-11 max-md:w-11" @click="$wire.showTeaching = false" aria-label="Cerrar el panel" />
                </header>

                <div class="flex-1 space-y-4 px-5 pt-4 pb-6">
                    <p class="text-sm text-neutral">El departamento que imparte el grupo le pone salón, lo asigna, lo valida y lo lleva en su orden de selección. Solo se cambia mientras el grupo no tenga docente; se avisa a los jefes de los departamentos.</p>
                    <ul class="space-y-3">
                        @foreach ($teaching as $line)
                            <li class="space-y-2 rounded-box border border-base-300 p-3" wire:key="teaching-{{ $line['group']->id }}" data-group="{{ $line['group']->code }}">
                                <div class="font-semibold">Grupo <span class="font-mono">{{ $line['group']->code }}</span></div>
                                <x-select wire:model="teachingChoice.{{ $line['group']->id }}" label="Departamento que imparte" :options="$line['options']" :disabled="$line['blocked'] !== null" data-testid="teaching-select" />
                                @if ($line['blocked'])
                                    <p class="text-sm text-neutral" data-testid="teaching-blocked">{{ $line['blocked'] }}</p>
                                @else
                                    <x-button label="Guardar" icon="o-check" class="btn-primary btn-sm max-md:h-11 max-md:w-full" wire:click="saveTeaching('{{ $line['group']->id }}')" spinner="saveTeaching('{{ $line['group']->id }}')" data-testid="teaching-save" />
                                @endif
                                @error('teaching.'.$line['group']->id) <p class="text-sm text-error" role="alert">{{ $message }}</p> @enderror
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </x-drawer>

        <x-modal wire:model="showValidate" title="Validar la carga" box-class="max-w-lg" separator data-testid="validate-modal">
            <div class="space-y-3 text-sm">
                <p>Vas a validar la carga de <strong>{{ $board->career->name }}</strong>: {{ count($board->subjects) }} materias, {{ $board->groups() }} grupos y {{ $board->seats() }} lugares, con {{ $pending }} {{ $pending === 1 ? 'observación pendiente' : 'observaciones pendientes' }}.</p>
                <p class="text-neutral">Se avisa a los jefes de departamento y a los jefes de proyecto docente. Si después cambia, puedes volver a validar.</p>
            </div>
            <x-slot:actions>
                <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
                    <x-button label="Cancelar" class="max-sm:h-11" @click="$wire.showValidate = false" />
                    <x-button label="Validar" icon="o-check" class="btn-primary max-sm:h-11" wire:click="validateLoad" spinner="validateLoad" data-testid="confirm-validate" />
                </div>
            </x-slot:actions>
        </x-modal>
    @endif
</div>
