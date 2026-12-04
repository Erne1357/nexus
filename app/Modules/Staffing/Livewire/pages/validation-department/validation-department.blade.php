{{--
    Validar la carga del departamento (tarea 1.94, VC-02 y VC-03; maqueta 2-depto-b «Tabla de revisión»; DESIGN.md,
    «Revisión por registro»): encabezado con el departamento, la modalidad, el periodo y el estado de la carga, la
    insignia de la validación y «Validar la carga» con su aviso; «N de M revisados» con su barra; las observaciones de
    las coordinaciones (se abren mientras haya pendientes); el filtro segmentado con las cuentas de todo el departamento,
    los filtros rápidos de «Carga actual», la carrera y la búsqueda; y la tabla de grupos con su columna «Revisión».
    La selección y el teclado (J, K, Espacio, R y Enter) son del Alpine `catalogReviewList` (resources/js/app.js), el
    mismo de la revisión de catálogos: filas `tr[data-row]` con `data-pending` si falta revisarlas. Debajo de 1024 px,
    cada grupo es una tarjeta apilada con su casilla a la izquierda. Corregir un grupo en su cajón lo deja revisado
    (VC-S3). Todo sale de DepartmentLoadReviewQuery.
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
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold leading-tight md:text-3xl">Validar la carga</h1>
                <p class="mt-1.5 text-neutral" data-testid="validation-department-meta">{{ $board->load->department->name }} · {{ $board->load->modality->name }} · {{ $board->load->term->name }} · carga en {{ mb_strtolower($board->load->load?->status->label() ?? 'Sin carga') }}</p>
                @if (count($departments) > 1 || $modalityOptions->count() > 1)
                    <div class="mt-3 flex flex-wrap items-end gap-3">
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
            <div class="flex w-full flex-col gap-1.5 md:ml-auto md:w-auto md:items-end">
                <div class="flex flex-wrap items-center gap-3">
                    @if ($validation)
                        <x-core::status-badge tone="success" :label="'Validada · '.($validation->validator?->name ?? 'Sin nombre').' · '.$stamp($validation->validated_at)" data-testid="validation-status" />
                    @else
                        <x-core::status-badge tone="neutral" label="Sin validar" data-testid="validation-status" />
                    @endif
                    <x-button :label="$validation ? 'Validar de nuevo' : 'Validar la carga'" icon="o-check" class="btn-primary max-md:h-11" wire:click="confirmValidate" spinner="confirmValidate" data-testid="validate" />
                </div>
                @if ($pendingGroups > 0)
                    <p class="flex items-center gap-1.5 text-[12.5px] text-neutral" data-testid="validate-note"><x-icon name="o-clock" class="h-4 w-4 shrink-0" aria-hidden="true" />Quedan {{ $pendingGroups }} {{ $pendingGroups === 1 ? 'grupo sin revisar' : 'grupos sin revisar' }}: puedes validar y quedará anotado.</p>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5" data-testid="review-progress">
            <span><b class="font-mono tabular-nums">{{ $reviewed }} de {{ $total }}</b> revisados</span>
            <progress class="progress progress-success h-2 w-full max-w-60" value="{{ $reviewed }}" max="{{ max($total, 1) }}" aria-label="Grupos revisados: {{ $reviewed }} de {{ $total }}"></progress>
        </div>

        @if ($board->observations !== [])
            <details class="rounded-box border border-base-300 bg-base-100" @if ($pendingObservations !== []) open @endif data-testid="observations">
                <summary class="flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1.5 px-4 py-3 max-md:min-h-11">
                    <b>Observaciones de las coordinaciones</b>
                    @if ($pendingObservations !== [])
                        <x-core::status-badge tone="warning" :label="count($pendingObservations).(count($pendingObservations) === 1 ? ' pendiente' : ' pendientes')" />
                    @endif
                    @if ($resolvedObservations !== [])
                        <x-core::status-badge tone="draft" :label="count($resolvedObservations).(count($resolvedObservations) === 1 ? ' atendida' : ' atendidas')" />
                    @endif
                    <span class="text-[12.5px] text-neutral md:ms-auto" data-testid="career-validations">
                        @foreach ($careerLines as $code => $careerValidation)
                            {{ $loop->first ? '' : ' · ' }}{{ $code }} {{ $careerValidation ? 'validó el '.$stamp($careerValidation->validated_at) : 'sin validar' }}
                        @endforeach
                    </span>
                </summary>
                <ul class="divide-y divide-base-300 border-t border-base-300">
                    @foreach ([...$pendingObservations, ...$resolvedObservations] as $observation)
                        <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 py-3" wire:key="obs-{{ $observation->id }}" data-observation="{{ $observation->id }}">
                            <div class="min-w-0 space-y-0.5">
                                <div><b>{{ $observation->subject?->name }}</b> <span class="font-mono text-xs text-neutral">{{ $observation->subject?->code }}</span></div>
                                <div class="text-sm"><b>{{ $observation->kind->label() }}.</b>@if ($observation->quantity) <span class="font-mono tabular-nums">{{ $observation->quantity }}</span>@endif @if ($observation->note) {{ $observation->note }} @endif <span class="text-neutral">({{ $observation->career?->code }})</span></div>
                                @if ($observation->resolved_at)
                                    <div class="text-xs text-neutral">Atendida por {{ $observation->resolver?->name ?? 'el departamento' }} · {{ $stamp($observation->resolved_at) }}@if ($observation->resolution_note) · {{ $observation->resolution_note }}@endif</div>
                                @endif
                            </div>
                            @if ($observation->isPending())
                                <div class="flex flex-wrap gap-2">
                                    @if ($observation->kind !== \App\Modules\Staffing\Enums\LoadObservationKind::MissingSubject)
                                    <button type="button" class="btn btn-ghost btn-sm max-md:h-11" wire:click="showSubject('{{ $observation->subject?->code }}')" data-testid="see-groups">Ver grupos</button>
                                    @endif
                                    <button type="button" class="btn btn-outline btn-sm max-md:h-11" wire:click="openResolve('{{ $observation->id }}')" data-testid="resolve-observation">Marcar atendida</button>
                                </div>
                            @else
                                <x-core::status-badge tone="success" icon="o-check" label="Atendida" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif

        <div x-data="catalogReviewList({})" x-on:keydown.window="onKey($event)" data-pending="{{ json_encode($pendingIds) }}" data-can-mark="true" class="space-y-3">
            <div class="flex flex-wrap items-start gap-x-2.5 gap-y-3 md:items-center" data-testid="validation-toolbar">
                <div class="w-full md:w-72">
                    <x-input wire:model.live.debounce.300ms="q" icon="o-magnifying-glass" placeholder="Grupo, materia o docente" aria-label="Buscar grupo, materia o docente" clearable data-testid="search" />
                </div>
                <div role="group" aria-label="Revisión" class="grid w-full grid-cols-4 md:join md:flex md:w-auto" data-testid="filter-segment">
                    @foreach ($segments as $option)
                        @php($pressed = $activeSegment === $option['id'])
                        <button type="button" wire:click="$set('revision', '{{ $option['id'] }}')" aria-pressed="{{ $pressed ? 'true' : 'false' }}" data-testid="segment-{{ $option['id'] }}"
                            @class([
                                'btn join-item h-auto min-h-11 min-w-0 flex-col gap-0 rounded-none px-1.5 py-1 text-[12.5px] leading-tight font-medium first:rounded-s-field last:rounded-e-field md:h-10 md:min-h-10 md:flex-row md:flex-none md:gap-1.5 md:whitespace-nowrap md:px-3 md:text-sm',
                                'btn-primary' => $pressed,
                                'border-base-300 bg-base-100' => ! $pressed,
                            ])>
                            {{ $option['label'] }}
                            <span class="font-mono text-[12.5px] tabular-nums opacity-85">{{ $option['count'] }}</span>
                        </button>
                    @endforeach
                </div>
                @if (count($careerOptions) > 1)
                    <div class="w-full md:w-48">
                        <x-select wire:model.live="carrera" aria-label="Carrera" :options="$careerOptions" placeholder="Carrera: todas" placeholder-value="" data-testid="career-filter" />
                    </div>
                @endif
            </div>

            <div role="group" aria-label="Filtro rápido" class="flex flex-wrap items-center gap-1.5" data-testid="validation-chips">
                <span class="text-[12.5px] text-neutral">También:</span>
                @foreach ($chips as $key => $label)
                    <button type="button" wire:click="toggleEstado('{{ $key }}')" aria-pressed="{{ $estado === $key ? 'true' : 'false' }}" data-testid="chip-{{ $key }}"
                        @class(['btn btn-sm max-md:h-11', 'btn-primary' => $estado === $key])>{{ $label }} <span class="font-mono tabular-nums">{{ $chipCounts[$key] }}</span></button>
                @endforeach
            </div>

            <p class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[12.5px] text-neutral max-lg:hidden" aria-label="Atajos de teclado" data-testid="keyboard-hint">
                <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">J</kbd><kbd class="kbd kbd-sm font-mono">K</kbd> moverte</span>
                <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">Espacio</kbd> elegir</span>
                <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">R</kbd> marcar revisado (o los elegidos)</span>
                <span class="inline-flex items-center gap-1.5"><kbd class="kbd kbd-sm font-mono">Enter</kbd> editar</span>
            </p>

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
                        <table class="table [&_td]:px-2 [&_td]:py-2.5 [&_th]:px-2 min-[1280px]:[&_td]:px-2.5 min-[1280px]:[&_th]:px-2.5" data-testid="validation-table">
                            <thead class="bg-secondary/40 text-[11.5px] font-medium uppercase tracking-[0.09em] text-secondary-muted">
                                <tr>
                                    <th class="w-1">
                                        @if ($pendingIds !== [])
                                            <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir los {{ count($pendingIds) }} por revisar de esta lista" data-testid="select-page" x-bind:checked="allPageChosen()" x-on:change="choosePage($el.checked)">
                                        @endif
                                    </th>
                                    <th>Grupo</th>
                                    <th class="min-w-40">Materia</th>
                                    <th>Horario · salón</th>
                                    <th class="text-end">Cupo</th>
                                    <th>Docente</th>
                                    <th class="max-xl:hidden">Para revisar</th>
                                    <th>Revisión</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $line)
                                    @php($group = $line['row']->group)
                                    @php($subject = $line['subject']->subject)
                                    @php($mark = $line['mark'])
                                    @php($pending = $mark === null)
                                    <tr wire:key="row-{{ $group->id }}" data-row="{{ $group->id }}" @if ($pending) data-pending @endif tabindex="-1" aria-label="{{ $subject->code }} · {{ $group->code }}"
                                        x-bind:class="isSelected('{{ $group->id }}') && 'bg-primary/5'"
                                        @class(['border-base-300 outline-primary focus-visible:outline-2 focus-visible:-outline-offset-2', 'shadow-[inset_3px_0_0_var(--color-error)]' => $line['row']->conflicts !== []])>
                                        <td class="w-1">
                                            @if ($pending)
                                                <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir el grupo {{ $group->code }} de {{ $subject->code }}" data-testid="select-{{ $group->code }}" x-bind:checked="isSelected('{{ $group->id }}')" x-on:change="toggle('{{ $group->id }}')">
                                            @endif
                                        </td>
                                        <td>
                                            <button type="button" class="link font-mono text-[15px] font-semibold no-underline" wire:click="$dispatchTo('staffing::components.current-load-drawer', 'open-load-group', { id: '{{ $group->id }}' })" data-row-enter aria-label="Editar el grupo {{ $group->code }} de {{ $subject->code }}" data-testid="open-group">{{ $group->code }}</button>
                                            <div class="whitespace-nowrap font-mono text-xs text-neutral">{{ $group->ownerCareer?->code }} · Sem. {{ $group->semester }}@if ($group->campus) · {{ $group->campus->code }}@endif</div>
                                        </td>
                                        <td class="max-w-56 xl:max-w-64">
                                            <div class="font-semibold">{{ $subject->name }}</div>
                                            <div class="flex flex-wrap items-center gap-x-1 font-mono text-xs text-neutral">
                                                <span>{{ $subject->code }} · {{ $subject->required_space?->label() ?? 'Espacio sin marcar' }}</span>
                                                @if ($spaceAllowed[$subject->id] ?? false)
                                                    <x-core::row-menu icon="o-pencil-square" label="Cambiar espacio de {{ $subject->code }}" class="[&>button]:btn-xs">
                                                        @foreach (\App\Modules\Academic\Enums\RequiredSpace::cases() as $space)
                                                            <x-core::row-menu-item :label="$space->label()" wire:click="setSpace('{{ $subject->id }}', '{{ $space->value }}')" />
                                                        @endforeach
                                                    </x-core::row-menu>
                                                @endif
                                            </div>
                                            @if ($line['observation'])
                                                <x-core::status-badge tone="warning" icon="o-flag" :label="$line['observation']->career?->code.': '.$line['observation']->kind->label()" class="mt-1" data-testid="observation-badge" />
                                            @endif
                                            {{-- Debajo de xl la columna «Para revisar» se va bajo la materia para que «Revisión» quede a la vista. --}}
                                            <div class="mt-1.5 flex flex-wrap gap-1.5 xl:hidden">
                                                @forelse ($line['checks'] as $check)
                                                    <span @class(['whitespace-nowrap rounded border px-1.5 py-0.5 text-xs', 'border-error bg-error/10 text-error' => $check['tone'] === 'error', 'border-dashed border-warning' => $check['tone'] === 'warning'])>{{ $check['tone'] === 'error' ? '✕' : '⚠' }} {{ $check['label'] }}</span>
                                                @empty
                                                    <span class="whitespace-nowrap text-xs text-success">✓ Todo en orden</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td>
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($line['row']->chips as $chip)
                                                    <span class="whitespace-nowrap rounded bg-base-200 px-1.5 py-0.5 font-mono text-xs font-medium">{{ $chip['label'] }}@if ($chip['virtual']) · Virtual @elseif ($chip['room']) · {{ $chip['room'] }}@endif</span>
                                                    @if ($chip['room'] === null && ! $chip['virtual'])
                                                        <span class="whitespace-nowrap rounded border border-dashed border-warning px-1.5 py-0.5 text-xs">Sin salón</span>
                                                    @endif
                                                @endforeach
                                                @if ($line['row']->unscheduled)
                                                    <span class="whitespace-nowrap rounded border border-dashed border-warning px-1.5 py-0.5 text-xs">Sin horario</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <input type="number" min="1" inputmode="numeric" wire:model="capacities.{{ $group->id }}" wire:change="saveCapacity('{{ $group->id }}')" @disabled(! ($manageAllowed[$group->id] ?? false)) aria-label="Cupo del grupo {{ $group->code }} de {{ $subject->code }}"
                                                class="input input-sm w-14 px-2 text-end font-mono @error('capacities.'.$group->id) input-error @enderror" data-testid="capacity-{{ $group->code }}" @error('capacities.'.$group->id) aria-invalid="true" @enderror>
                                            @error('capacities.'.$group->id)
                                                <p class="mt-1 text-xs text-error" role="alert">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="max-w-32 text-sm xl:max-w-40">
                                            @if ($line['row']->hasTeacher())
                                                <span class="font-medium">{{ $group->teacher?->name }}</span>
                                            @else
                                                <span class="text-neutral" data-testid="no-teacher">Sin docente</span>
                                                <button type="button" class="btn btn-ghost btn-xs" wire:click="$dispatchTo('staffing::components.current-load-drawer', 'open-load-group', { id: '{{ $group->id }}', tab: 'docente' })" aria-label="Asignar docente al grupo {{ $group->code }} de {{ $subject->code }}">Asignar</button>
                                            @endif
                                        </td>
                                        <td class="max-w-48 max-xl:hidden">
                                            <div class="flex flex-wrap gap-1.5">
                                                @forelse ($line['checks'] as $check)
                                                    <span @class(['whitespace-nowrap rounded border px-1.5 py-0.5 text-xs', 'border-error bg-error/10 text-error' => $check['tone'] === 'error', 'border-dashed border-warning' => $check['tone'] === 'warning'])>{{ $check['tone'] === 'error' ? '✕' : '⚠' }} {{ $check['label'] }}</span>
                                                @empty
                                                    <span class="whitespace-nowrap text-xs text-success">✓ Todo en orden</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap">
                                            @if ($pending)
                                                <button type="button" class="btn btn-outline btn-sm" wire:click="setReviewed('{{ $group->id }}', true)" x-on:click="forget('{{ $group->id }}')" wire:loading.attr="disabled" wire:target="setReviewed('{{ $group->id }}', true)" aria-label="Marcar el grupo {{ $group->code }} de {{ $subject->code }} como revisado" data-testid="mark-{{ $group->code }}">
                                                    <x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />Marcar revisado
                                                </button>
                                            @else
                                                <span class="inline-flex flex-col items-start gap-0.5">
                                                    <x-core::status-badge tone="success" label="Revisado" />
                                                    <span class="text-[12.5px] text-neutral tabular-nums" title="{{ $mark->reviewer?->name }}">{{ \Illuminate\Support\Str::before((string) $mark->reviewer?->name, ' ') }} · {{ $stamp($mark->reviewed_at) }}</span>
                                                    <button type="button" class="link text-xs" wire:click="setReviewed('{{ $group->id }}', false)" aria-label="Quitar la marca del grupo {{ $group->code }} de {{ $subject->code }}">Quitar la marca</button>
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <ul class="divide-y divide-base-300 lg:hidden" data-testid="validation-cards">
                        @foreach ($rows as $line)
                            @php($group = $line['row']->group)
                            @php($subject = $line['subject']->subject)
                            @php($mark = $line['mark'])
                            @php($pending = $mark === null)
                            <li wire:key="card-{{ $group->id }}" x-bind:class="isSelected('{{ $group->id }}') && 'bg-primary/5'" class="grid grid-cols-[2.25rem_minmax(0,1fr)] gap-x-1 px-3 py-3">
                                <div class="pt-0.5">
                                    @if ($pending)
                                        <label class="-m-2 flex h-11 w-11 cursor-pointer items-start justify-center pt-2">
                                            <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir el grupo {{ $group->code }} de {{ $subject->code }}" x-bind:checked="isSelected('{{ $group->id }}')" x-on:change="toggle('{{ $group->id }}')">
                                        </label>
                                    @endif
                                </div>
                                <div class="min-w-0 space-y-1.5">
                                    <div class="flex items-start justify-between gap-2.5">
                                        <div>
                                            <span class="font-mono text-[15px] font-semibold">{{ $group->code }}</span>
                                            <span class="font-mono text-xs text-neutral">{{ $group->ownerCareer?->code }} · Sem. {{ $group->semester }}</span>
                                        </div>
                                        @if ($pending)
                                            <x-core::status-badge tone="draft" icon="o-clock" label="Por revisar" />
                                        @else
                                            <x-core::status-badge tone="success" label="Revisado" />
                                        @endif
                                    </div>
                                    <div class="font-semibold leading-snug">{{ $subject->name }}</div>
                                    <div class="flex flex-wrap items-center gap-x-1 font-mono text-xs text-neutral">
                                        <span>{{ $subject->code }} · {{ $subject->required_space?->label() ?? 'Espacio sin marcar' }}</span>
                                        @if ($spaceAllowed[$subject->id] ?? false)
                                            <x-core::row-menu icon="o-pencil-square" label="Cambiar espacio de {{ $subject->code }}" class="[&>button]:btn-xs">
                                                @foreach (\App\Modules\Academic\Enums\RequiredSpace::cases() as $space)
                                                    <x-core::row-menu-item :label="$space->label()" wire:click="setSpace('{{ $subject->id }}', '{{ $space->value }}')" />
                                                @endforeach
                                            </x-core::row-menu>
                                        @endif
                                    </div>
                                    @if ($line['observation'])
                                        <x-core::status-badge tone="warning" icon="o-flag" :label="$line['observation']->career?->code.': '.$line['observation']->kind->label()" />
                                    @endif
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($line['row']->chips as $chip)
                                            <span class="whitespace-nowrap rounded bg-base-200 px-1.5 py-0.5 font-mono text-xs font-medium">{{ $chip['label'] }}@if ($chip['virtual']) · Virtual @elseif ($chip['room']) · {{ $chip['room'] }}@endif</span>
                                            @if ($chip['room'] === null && ! $chip['virtual'])
                                                <span class="whitespace-nowrap rounded border border-dashed border-warning px-1.5 py-0.5 text-xs">Sin salón</span>
                                            @endif
                                        @endforeach
                                        @if ($line['row']->unscheduled)
                                            <span class="whitespace-nowrap rounded border border-dashed border-warning px-1.5 py-0.5 text-xs">Sin horario</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-neutral">
                                        <input type="number" min="1" inputmode="numeric" wire:model="capacities.{{ $group->id }}" wire:change="saveCapacity('{{ $group->id }}')" @disabled(! ($manageAllowed[$group->id] ?? false)) aria-label="Cupo del grupo {{ $group->code }} de {{ $subject->code }}"
                                            class="input input-sm w-16 px-2 text-end font-mono max-md:h-11 @error('capacities.'.$group->id) input-error @enderror" data-testid="card-capacity-{{ $group->code }}" @error('capacities.'.$group->id) aria-invalid="true" @enderror>
                                        <span>lugares · {{ $line['row']->hasTeacher() ? $group->teacher?->name : 'Sin docente' }}</span>
                                    </div>
                                    @error('capacities.'.$group->id)
                                        <p class="text-xs text-error" role="alert">{{ $message }}</p>
                                    @enderror
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse ($line['checks'] as $check)
                                            <span @class(['whitespace-nowrap rounded border px-1.5 py-0.5 text-xs', 'border-error bg-error/10 text-error' => $check['tone'] === 'error', 'border-dashed border-warning' => $check['tone'] === 'warning'])>{{ $check['tone'] === 'error' ? '✕' : '⚠' }} {{ $check['label'] }}</span>
                                        @empty
                                            <span class="whitespace-nowrap text-xs text-success">✓ Todo en orden</span>
                                        @endforelse
                                    </div>
                                    @unless ($pending)
                                        <p class="text-[12.5px] text-neutral">Revisado por {{ \Illuminate\Support\Str::before((string) $mark->reviewer?->name, ' ') }} · {{ $stamp($mark->reviewed_at) }}</p>
                                    @endunless
                                    <div class="-ms-1 flex flex-wrap items-center gap-1 pt-1">
                                        @if ($pending)
                                            <button type="button" class="btn btn-outline btn-sm max-md:h-11" wire:click="setReviewed('{{ $group->id }}', true)" x-on:click="forget('{{ $group->id }}')" aria-label="Marcar el grupo {{ $group->code }} de {{ $subject->code }} como revisado">
                                                <x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />Marcar revisado
                                            </button>
                                        @else
                                            <button type="button" class="btn btn-ghost btn-sm max-md:h-11" wire:click="setReviewed('{{ $group->id }}', false)" aria-label="Quitar la marca del grupo {{ $group->code }} de {{ $subject->code }}">Quitar la marca</button>
                                        @endif
                                        <button type="button" class="btn btn-ghost btn-sm max-md:h-11" wire:click="$dispatchTo('staffing::components.current-load-drawer', 'open-load-group', { id: '{{ $group->id }}' })" aria-label="Editar el grupo {{ $group->code }} de {{ $subject->code }}">Editar</button>
                                    </div>
                                </div>
                            </li>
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
            </section>

            <p class="text-sm text-neutral" data-testid="validation-footnote">Toca la clave del grupo para editar horario, salones y docente en su cajón; el cupo y el espacio se cambian en la fila. Corregir en el cajón deja el grupo revisado.</p>
        </div>

        <x-modal wire:model="showValidate" title="Validar la carga" box-class="max-w-lg" separator data-testid="validate-modal">
            <div class="space-y-3 text-sm">
                <p>Quedan {{ $pendingGroups }} {{ $pendingGroups === 1 ? 'grupo sin revisar' : 'grupos sin revisar' }}. La validación queda anotada con ese número.</p>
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
