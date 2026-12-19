{{--
    Validar la carga de la coordinadora (tarea 1.93, VC-01 y VC-02; 1.227, maqueta `coord-a`): título con la chapa del periodo,
    la carrera y la modalidad; la guía; los filtros en un renglón (segmentado «Todas» / «Con observación», semestre y búsqueda);
    un renglón por materia con sus grupos en sublíneas (horario con salón, docente y lugares, de solo lectura: D2) y el menú
    «Acciones ▾» («Dejar observación», «Cambiar quién la imparte»); a la derecha (arriba en el teléfono) el panel «Tu
    validación» (`staffing::validation.career.panel`). VC-08 (1.228): el segmento «Cambiaron» y la chapa «Cambió» de la materia y del grupo aparecen cuando algo cambió desde la validación. La observación va en un cajón y la confirmación de validar en un modal
    (ADR-0023). Todo sale de CareerLoadQuery; la materia, sus grupos y su menú son los parciales `staffing::validation.career.*`.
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
        <div class="flex flex-col gap-5 lg:grid lg:grid-cols-[minmax(0,1fr)_17rem] lg:items-start min-[1500px]:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-4">
                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        <h1 class="text-2xl font-bold leading-tight md:text-3xl">Validar la carga</h1>
                        <span class="inline-flex h-6.5 items-center rounded bg-primary px-2 text-[12.5px] font-semibold text-primary-content" data-testid="term-badge">{{ $board->term->name }}</span>
                    </div>
                    <p class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-neutral" data-testid="validation-career-meta"><b class="text-base-content">{{ $board->career->name }}</b><span>{{ $board->modality->name }}</span></p>
                    @if ($modalityOptions->count() > 1 || count($careerOptions) > 1)
                        <div class="flex flex-wrap items-end gap-3 pt-1.5">
                            @if (count($careerOptions) > 1)
                                <x-select label="Carrera" wire:model.live="carrera" :options="$careerOptions" class="select-sm max-md:h-11" data-testid="validation-career-select" />
                            @endif
                            @if ($modalityOptions->count() > 1)
                                <x-core::modality-scope :options="$modalityOptions" :selected="$shownModality->code" class="w-full md:w-56" />
                            @endif
                        </div>
                    @endif
                </div>

                <p class="flex max-w-[75ch] items-start gap-2.5 text-[15px] leading-relaxed" data-testid="validation-note"><x-icon name="o-information-circle" class="mt-0.5 h-5 w-5 shrink-0 text-neutral" aria-hidden="true" /><span>Revisa que la carga traiga lo que propusiste para tu carrera. Si falta o sobra algo, déjale una observación al departamento que imparte la materia; ellos hacen el cambio. Validar no frena nada: los docentes siguen eligiendo grupos.</span></p>

                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-3" data-testid="validation-toolbar">
                    <div role="group" aria-label="Segmento" class="join" data-testid="segments">
                        <button type="button" wire:click="$set('segmento', 'todas')" aria-pressed="{{ $segmento === 'todas' ? 'true' : 'false' }}" @class(['btn join-item h-10 min-h-10 text-[12.5px] max-md:h-11', 'btn-primary' => $segmento === 'todas', 'border-base-300 bg-base-100' => $segmento !== 'todas'])>Todas <span class="font-mono tabular-nums">{{ count($board->subjects) }}</span></button>
                        <button type="button" wire:click="$set('segmento', 'con-observacion')" aria-pressed="{{ $segmento === 'con-observacion' ? 'true' : 'false' }}" @class(['btn join-item h-10 min-h-10 text-[12.5px] max-md:h-11', 'btn-primary' => $segmento === 'con-observacion', 'border-base-300 bg-base-100' => $segmento !== 'con-observacion'])>Con observación <span class="font-mono tabular-nums">{{ $withObservation }}</span></button>
                        @if ($changedSubjects > 0 || $segmento === 'cambiaron')
                            <button type="button" wire:click="$set('segmento', 'cambiaron')" aria-pressed="{{ $segmento === 'cambiaron' ? 'true' : 'false' }}" data-testid="segment-cambiaron" @class(['btn join-item h-10 min-h-10 text-[12.5px] max-md:h-11', 'btn-primary' => $segmento === 'cambiaron', 'border-base-300 bg-base-100' => $segmento !== 'cambiaron'])>Cambiaron <span class="font-mono tabular-nums">{{ $changedSubjects }}</span></button>
                        @endif
                    </div>
                    <div class="w-full min-w-0 md:w-44">
                        <x-select wire:model.live="semestre" :options="$semesterOptions" aria-label="Semestre" data-testid="semester" />
                    </div>
                    <div class="min-w-0 flex-1 md:min-w-48">
                        <x-input wire:model.live.debounce.300ms="q" icon="o-magnifying-glass" placeholder="Materia, clave o docente" aria-label="Buscar materia, clave o docente" clearable data-testid="search" />
                    </div>
                </div>

                <ul class="divide-y divide-base-300 overflow-hidden rounded-box border border-base-300 bg-base-100" data-testid="validation-table" aria-label="Materias de la carga">
                    @foreach ($visible as $row)
                        <li class="@container flex gap-3 p-3 max-md:flex-col md:p-4" wire:key="subject-{{ $row->subject->id }}-{{ $row->department->id }}" data-subject="{{ $row->subject->code }}">
                            <span class="w-5 shrink-0 pt-0.5 font-mono text-sm tabular-nums text-neutral max-md:w-auto"><span class="md:sr-only">Semestre </span>{{ $row->semester }}</span>
                            <div class="min-w-0 flex-1">
                                @include('staffing::validation.career.subject')
                                @include('staffing::validation.career.groups')
                            </div>
                            <div class="shrink-0 max-md:order-first max-md:self-end md:self-start">@include('staffing::validation.career.actions')</div>
                        </li>
                    @endforeach
                    @if ($visible === [])
                        <li class="py-6 text-center text-neutral" data-testid="validation-none">No hay materias con ese filtro.</li>
                    @endif
                </ul>
            </div>

            @include('staffing::validation.career.panel')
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
                    <p class="text-sm text-neutral">El departamento que imparte el grupo le pone salón, lo asigna y lo valida. Solo se cambia mientras el grupo no tenga docente; se avisa a los jefes de los departamentos.</p>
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
