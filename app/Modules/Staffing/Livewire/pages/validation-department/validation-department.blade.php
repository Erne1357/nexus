{{--
    Validar la carga del departamento (tarea 1.94, VC-02 y VC-03; 1.225, maquetas `jpd-a` y `jpd-listo`; DESIGN.md, «Revisión por
    registro» y «Validar la carga»): título con la chapa del periodo y el departamento, la modalidad y el estado de la carga; la
    guía; los filtros en un renglón (segmentado de revisión, carrera agrupada, búsqueda que a 1280 se pliega a una lupa); la
    tabla compacta con un encabezado por semestre y una sola acción por fila; el panel «Tu validación» a la derecha (arriba en
    el teléfono) y, para una materia sola, el lote «Marcar revisados los N». La selección y el teclado (J, K, Espacio, R y Enter)
    son del Alpine `catalogReviewList` (resources/js/app.js), el mismo de la revisión de catálogos: filas `tr[data-row]` con
    `data-pending` si falta revisarlas. Debajo de 1024 px, cada grupo es una tarjeta con su casilla a la izquierda. Corregir un
    grupo en su cajón lo deja revisado (VC-S3). Todo sale de DepartmentLoadReviewQuery. La fila y la tarjeta son
    `staffing::validation.department.row-desktop` y `row-card` y comparten las piezas del lenguaje de la carga (1.121, LV-01 a
    LV-03): superficie «asignado» si el grupo tiene docente, docente, salón y materia enlazados si se puede abrir su destino, y el
    faltante y el choque únicos.
--}}
<div class="space-y-5" data-testid="validation-department-page">
    @if ($board === null)
        <h1 class="text-2xl font-bold leading-tight md:text-3xl">Validar la carga</h1>
        <x-core::modality-scope :options="$modalityOptions" :selected="$shownModality->code" class="w-full md:w-56" />
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="validation-department-empty">{{ $message }}</div>
    @else
        @php($total = $board->total())
        @php($reviewed = $board->reviewed())
        @php($validation = $board->validation)
        @php($stamp = fn ($moment): string => $moment->timezone('America/Ciudad_Juarez')->locale('es')->isoFormat('D MMM, HH:mm'))
        <div class="flex flex-col gap-5 lg:grid lg:grid-cols-[minmax(0,1fr)_17rem] lg:items-start min-[1500px]:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-4">
            <div class="min-w-0 space-y-1.5">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <h1 class="text-2xl font-bold leading-tight md:text-3xl">Validar la carga</h1>
                    <span class="inline-flex h-6.5 items-center rounded bg-primary px-2 text-[12.5px] font-semibold text-primary-content" data-testid="term-badge">{{ $board->load->term->name }}</span>
                </div>
                <p class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-neutral" data-testid="validation-department-meta"><b class="text-base-content">{{ $board->load->department->name }}</b><span>{{ $board->load->modality->name }}</span><span>Carga en {{ mb_strtolower($board->load->load?->status->label() ?? 'Sin carga') }}</span></p>
                @if (count($departments) > 1 || $modalityOptions->count() > 1)
                    <div class="flex flex-wrap items-end gap-3 pt-1.5">
                        @if (count($departments) > 1)
                            <div class="w-full md:w-80">
                                <x-select label="Departamento" wire:model.live="depto" :options="$departments" option-value="code" option-label="name" class="select-sm max-md:h-11" />
                            </div>
                        @endif
                        @if ($modalityOptions->count() > 1)
                            <x-core::modality-scope :options="$modalityOptions" :selected="$shownModality->code" class="w-full md:w-56" />
                        @endif
                    </div>
                @endif
            </div>

            <p class="flex max-w-[75ch] items-start gap-2.5 text-[15px] leading-relaxed" data-testid="validation-guide"><x-icon name="o-information-circle" class="mt-0.5 h-5 w-5 shrink-0 text-neutral" aria-hidden="true" /><span>Revisa cada grupo de tu departamento: horario, salón, cupo y docente. Si algo está mal, ábrelo y corrígelo; al guardar queda revisado. Cuando termines, valida la carga.</span></p>

        <div x-data="catalogReviewList({})" x-on:keydown.window="onKey($event)" data-pending="{{ json_encode($pendingIds) }}" data-can-mark="true" class="space-y-3">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-3" data-testid="validation-toolbar" x-data="{ search: {{ $q !== '' ? 'true' : 'false' }} }">
                <div role="group" aria-label="Revisión" class="grid w-full grid-cols-4 md:join md:flex md:w-auto" data-testid="filter-segment">
                    @foreach ($segments as $option)
                        @php($pressed = $activeSegment === $option['id'])
                        <button type="button" wire:click="$set('revision', '{{ $option['id'] }}')" aria-pressed="{{ $pressed ? 'true' : 'false' }}" data-testid="segment-{{ $option['id'] }}"
                            @class([
                                'btn join-item h-auto min-h-11 min-w-0 flex-col gap-0 rounded-none px-1.5 py-1 text-[12.5px] leading-tight font-medium first:rounded-s-field last:rounded-e-field md:h-10 md:min-h-10 md:flex-row md:flex-none md:gap-1.5 md:whitespace-nowrap md:px-2 md:text-sm',
                                'btn-primary' => $pressed,
                                'border-base-300 bg-base-100' => ! $pressed,
                            ])>
                            {{ $option['label'] }}
                            <span class="font-mono text-[12.5px] tabular-nums opacity-85">{{ $option['count'] }}</span>
                        </button>
                    @endforeach
                </div>
                @if ($careerGroups['own'] !== [] || $careerGroups['others'] !== [])
                    <select wire:model.live="carrera" aria-label="Carrera" class="select h-10 w-full max-md:h-11 md:w-32 md:min-w-0" data-testid="career-filter">
                        <option value="">Carrera: todas</option>
                        @if ($careerGroups['own'] !== [])
                            <optgroup label="De tu departamento">
                                @foreach ($careerGroups['own'] as $career)
                                    <option value="{{ $career['code'] }}">{{ $career['code'] }} · {{ $career['name'] }} ({{ $career['count'] }})</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($careerGroups['others'] !== [])
                            <optgroup label="Otras carreras donde impartes">
                                @foreach ($careerGroups['others'] as $career)
                                    <option value="{{ $career['code'] }}">{{ $career['code'] }} · {{ $career['name'] }} ({{ $career['count'] }})</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                @endif
                {{-- Hasta 1365 px el panel se come el ancho: la búsqueda se pliega a una lupa y se abre al tocarla (o si ya hay texto). --}}
                <button type="button" class="btn btn-square h-10 border-base-300 bg-base-100 max-md:hidden min-[1366px]:hidden" x-show="! search" x-on:click="search = true; $nextTick(() => $refs.q.querySelector('input').focus())" aria-label="Buscar grupo, materia o docente" data-testid="search-toggle"><x-icon name="o-magnifying-glass" class="h-5 w-5" aria-hidden="true" /></button>
                <div class="w-full md:min-w-28 md:flex-1 min-[1440px]:min-w-48" x-ref="q" x-bind:class="search ? '' : 'md:max-[1365px]:hidden'">
                    <x-input wire:model.live.debounce.300ms="q" icon="o-magnifying-glass" placeholder="Grupo, materia o docente" aria-label="Buscar grupo, materia o docente" clearable data-testid="search" />
                </div>
            </div>

            @if ($estado !== 'todos')
                <p class="flex flex-wrap items-center gap-2 text-sm" data-testid="active-filter">
                    <span class="text-neutral">Mostrando solo:</span>
                    <button type="button" class="btn btn-sm max-md:h-11" wire:click="toggleEstado('{{ $estado }}')" aria-label="Quitar el filtro {{ $estateLabels[$estado] ?? $estado }}">{{ $estateLabels[$estado] ?? $estado }} <x-icon name="o-x-mark" class="h-4 w-4" aria-hidden="true" /></button>
                </p>
            @endif

            @if ($activeSegment === 'cambiaron')
                <p class="flex flex-wrap items-center gap-2 text-sm" data-testid="active-changed">
                    <span class="text-neutral">Mostrando solo:</span>
                    <button type="button" class="btn btn-sm max-md:h-11" wire:click="$set('revision', 'todos')" aria-label="Quitar el filtro Cambiaron después de revisarlos">Cambiaron después de revisarlos <x-icon name="o-x-mark" class="h-4 w-4" aria-hidden="true" /></button>
                </p>
            @endif

            @if ($subjectBatch > 0)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-field border border-base-300 bg-base-200 px-3 py-2 text-sm" data-testid="subject-batch">
                    <span>Todos los grupos de esta lista son de la misma materia.</span>
                    <button type="button" class="btn btn-outline btn-sm max-md:h-11" wire:click="markSubject" wire:loading.attr="disabled" wire:target="markSubject" data-testid="mark-subject"><x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />{{ $subjectBatchAgain ? 'Marcar de nuevo' : 'Marcar revisados' }} los {{ $subjectBatch }}</button>
                </div>
            @endif

            @error('selected')
                <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft text-sm" :title="$message" data-testid="selection-error" />
            @enderror

            <section class="rounded-box border border-base-300 bg-base-100" aria-label="Grupos de la carga">
                @if ($rows === [])
                    <div class="px-5 py-8 text-center text-neutral" data-testid="validation-none">
                        @if ($total > 0 && $pendingGroups === 0 && ($revision === 'por-revisar' || $revision === ''))
                            Revisaste los {{ $total }} grupos.
                        @else
                            No hay grupos con ese filtro.
                        @endif
                        <button type="button" class="link" wire:click="$set('revision', 'todos')">Ver todos</button>
                    </div>
                @else
                    <div class="overflow-x-auto max-lg:hidden">
                        <table class="table table-fixed [&_td]:px-2 [&_td]:py-1 [&_th]:px-2" data-testid="validation-table">
                            <colgroup><col class="w-10"><col class="w-[37%]"><col class="w-[25%] min-[1700px]:w-[32%]"><col class="w-14"><col></colgroup>
                            <thead class="bg-secondary/40 text-[11.5px] font-medium uppercase tracking-[0.09em] text-secondary-muted">
                                <tr>
                                    <th>
                                        @if ($pendingIds !== [])
                                            <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir los {{ count($pendingIds) }} por revisar de esta lista" data-testid="select-page" x-bind:checked="allPageChosen()" x-on:change="choosePage($el.checked)">
                                        @endif
                                    </th>
                                    <th>Grupo y materia</th>
                                    <th>Horario y docente</th>
                                    <th class="text-end">Cupo</th>
                                    <th>Revisión</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php($lastSemester = false)
                                @foreach ($rows as $line)
                                    @php($semester = $line['row']->group->semester)
                                    @if ($semester !== $lastSemester)
                                        @php($lastSemester = $semester)
                                        <tr class="bg-base-200/70" data-testid="semester-header" wire:key="semester-{{ $semester ?? 'none' }}">
                                            <th colspan="5" scope="colgroup" class="text-xs font-semibold normal-case tracking-normal text-neutral">{{ $semester === null ? 'Sin semestre' : 'Semestre '.$semester }} <span class="font-normal">· {{ $semesterCounts[$semester ?? 'none'] }} {{ $semesterCounts[$semester ?? 'none'] === 1 ? 'grupo' : 'grupos' }}</span></th>
                                        </tr>
                                    @endif
                                    @include('staffing::validation.department.row-desktop')
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <ul class="divide-y divide-base-300 lg:hidden" data-testid="validation-cards">
                        @foreach ($rows as $line)
                            @include('staffing::validation.department.row-card')
                        @endforeach
                    </ul>
                @endif

                <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-b-box border-t border-base-300 bg-base-200 px-4 py-2.5 shadow-float" role="region" aria-label="Selección" x-show="selected.length > 0" x-cloak data-testid="selection-bar">
                    <span class="text-sm" aria-live="polite"><b class="font-mono font-semibold" x-text="selected.length"></b> <span x-text="selected.length === 1 ? 'elegido' : 'elegidos'"></span></span>
                    <button type="button" class="link text-sm font-medium underline-offset-4" x-show="selected.length < pendingAll().length" x-on:click="chooseAllPending()" data-testid="choose-all-pending">Elegir los {{ count($pendingIds) }} por revisar</button>
                    <button type="button" class="link text-sm font-medium underline-offset-4" x-on:click="clear()" data-testid="clear-selection">Quitar la selección</button>
                    <button type="button" class="btn btn-primary btn-sm max-md:h-11 max-md:w-full md:ms-auto" x-on:click="markChosen()" x-bind:disabled="marking" data-testid="mark-selected">
                        <x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />
                        <span x-text="'Marcar ' + selected.length + (selected.length === 1 ? ' como revisado' : ' como revisados')"></span>
                    </button>
                </div>

                <p class="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-base-300 px-4 py-2.5 text-[12.5px] text-neutral" data-testid="validation-footnote">
                    <span>Mostrando {{ count($rows) }} de {{ $total }} grupos</span>
                    <span class="inline-flex flex-wrap items-center gap-x-4 gap-y-1.5 max-lg:hidden" aria-label="Atajos de teclado" data-testid="keyboard-hint">
                        <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">J</kbd><kbd class="kbd kbd-sm font-mono">K</kbd> moverte</span>
                        <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">Espacio</kbd> elegir</span>
                        <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">R</kbd> marcar revisado (o los elegidos)</span>
                        <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">Enter</kbd> abrir el grupo</span>
                    </span>
                    <span class="lg:hidden">Toca la clave del grupo para abrirlo y corregirlo; al guardar queda revisado.</span>
                </p>
            </section>
        </div>
        </div>

        @include('staffing::validation.department.panel')
        </div>

        <x-modal wire:model="showValidate" title="Validar la carga" box-class="max-w-lg" separator data-testid="validate-modal">
            <div class="space-y-3 text-sm">
                <p>Faltan {{ $pendingGroups }} {{ $pendingGroups === 1 ? 'grupo' : 'grupos' }} por revisar. La validación queda anotada con ese número.</p>
                <p class="text-neutral">Validar no detiene la selección ni cierra la carga. Si después cambia, puedes volver a validar.</p>
            </div>
            <x-slot:actions>
                <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
                    <x-button label="Cancelar" class="max-sm:h-11" @click="$wire.showValidate = false" />
                    <x-button label="Validar" icon="o-check" class="btn-primary max-sm:h-11" wire:click="validateLoad" spinner="validateLoad" data-testid="confirm-validate" />
                </div>
            </x-slot:actions>
        </x-modal>

        <x-modal wire:model="showResolve" title="Marcar atendida" box-class="max-w-lg" separator data-testid="resolve-modal">
            <div class="space-y-3 text-sm">
                <p>La coordinación que la hizo recibe el aviso en su campana.</p>
                <x-textarea wire:model="resolutionNote" label="Nota (opcional)" rows="3" maxlength="500" hint="Hasta 500 caracteres." data-testid="resolution-note" />
                @error('resolutionNote') <p class="text-sm text-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <x-slot:actions>
                <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
                    <x-button label="Cancelar" class="max-sm:h-11" @click="$wire.showResolve = false" />
                    <x-button label="Marcar atendida" icon="o-check" class="btn-primary max-sm:h-11" wire:click="resolve" spinner="resolve" data-testid="confirm-resolve" />
                </div>
            </x-slot:actions>
        </x-modal>

        <livewire:staffing::components.current-load-drawer :term-id="$termId" :modality-id="$modalityId" :department-id="$departmentId" wire:key="drawer-{{ $termId }}-{{ $modalityId }}-{{ $departmentId }}" />
    @endif
</div>
