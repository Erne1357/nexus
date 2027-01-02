{{--
    Propuesta de carrera (tarea 2.7; una por carrera y modalidad, M6, maqueta U1 opción A «Columnas por campus»):
    encabezado con la carrera, la modalidad, el periodo, dónde se ofrece, quiénes la coordinan (cada uno con su campus),
    quién la envió y cuándo, y el estado; el aviso de alcance a quien solo corrige su campus (M7); una alerta por cada
    departamento que regresó su parte; la vista, el filtro de grupos («Todas · Con grupos · Sin grupos») y los totales;
    el resumen de departamentos (elegir uno marca sus materias, en las dos vistas); y la vista que eligió el usuario,
    la retícula por semestre (maqueta C «Las dos», academic-load::proposal.grid) o la tabla con captura en línea
    (maqueta B). Una materia de la retícula se corrige en un panel a la derecha. El envío pide confirmación
    con los totales y avisa, sin bloquear, de los catálogos sin validar. Todo lo que se pinta viene de
    CareerProposalQuery::overview.

    Con volumen (mismas medidas que "Retícula del alumno" y "Retícula del plan (editor)" de DESIGN.md): los departamentos son un riel a la izquierda solo desde 1700 px;
    debajo, una franja de chips sobre la vista, para que los nueve semestres quepan desde 1366 px. Al cerrar el panel
    o un diálogo, el foco vuelve al mosaico o al botón que lo abrió (`data-opener`). Los totales de la retícula van
    en el renglón de la vista y la alerta de cada departamento regresado es de un renglón, para que la retícula
    empiece alta en 1366 x 768. Dos eventos de la página se atienden aquí: `proposal-focus` («Ver» en la alerta)
    desplaza la vista a la materia, le da el foco y la marca un momento; `cell-saved` marca con una palomita la celda
    de la tabla que se guardó.

    Con la proyección de Nexus (tarea 5.6, opción C «Revisión de la proyección», elegida por el usuario el 17 de noviembre de
    2026): una línea más en el encabezado con de cuándo es, cuántos periodos mira y el tamaño de los grupos (o que no hay, y
    nada más cambia); el aviso de recálculo en un renglón si la proyección cambió en filas que el usuario corrigió, con
    «Revisar proyección»; y las pestañas «Propuesta» (la vista y los filtros de siempre) y «Revisar proyección (N)»
    (academic-load::proposal.review), con N lo que tiene por revisar.

    Con los paquetes de primer semestre (tarea 5.6b): en la pestaña «Propuesta», arriba de la tabla o de la retícula, el
    bloque «Paquetes de primer semestre» (academic-load::proposal.packages) y, a la derecha, el panel de un paquete
    (academic-load::proposal.package-panel), que se abre con «Agregar paquete», «Armar paquete con las materias de 1.º» o
    el botón de cada paquete y devuelve el foco al cerrarse.
--}}
<div class="relative space-y-4 overflow-x-clip"
    x-data="{
        opener: null,
        reduced: matchMedia('(prefers-reduced-motion: reduce)').matches,
        mark(el, attribute, ms) {
            el.setAttribute(attribute, '');
            setTimeout(() => el.removeAttribute(attribute), ms);
        },
        found(id) {
            const el = [...$root.querySelectorAll('[data-item=&quot;' + id + '&quot;]')].find((candidate) => candidate.offsetParent !== null);
            if (! el) { return; }
            el.scrollIntoView({ block: 'center', inline: 'center', behavior: this.reduced ? 'auto' : 'smooth' });
            el.focus({ preventScroll: true });
            this.mark(el, 'data-found', 2500);
        },
        saved(detail) {
            $root.querySelectorAll('[data-cell=&quot;' + detail.id + '.' + detail.field + '&quot;]').forEach((cell) => {
                const status = cell.querySelector('[data-saved-status]');
                if (status) { status.textContent = 'Guardado'; setTimeout(() => status.textContent = '', 2000); }
                this.mark(cell, 'data-saved', 1800);
            });
        },
    }"
    x-on:proposal-focus.window="$nextTick(() => found($event.detail.id))"
    x-on:cell-saved.window="$nextTick(() => saved($event.detail))"
    x-init="['showDrawer', 'showSubmit', 'showPackage'].forEach((property) => $wire.$watch(property, (open) => { if (! open) { $nextTick(() => { if (opener?.isConnected) { opener.focus(); } }); } }))"
    x-on:click.capture="opener = $event.target.closest('[data-opener]') ?? opener">
    @if ($overview === null)
        <div>
            <h1 class="text-2xl font-bold leading-tight md:text-3xl">Propuesta de carrera</h1>
            <x-core::modality-scope :options="$modalityOptions" :selected="$modalityCode" class="mt-2 max-md:w-full md:w-56" />
        </div>
        <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center text-neutral" data-testid="proposal-empty">{{ $message }}</div>
    @else
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div class="min-w-0">
                <h1 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-2xl font-bold leading-tight md:text-3xl">
                    Propuesta de carrera
                    <x-core::status-badge :tone="$proposal->status->tone()" :label="$proposal->status->label()" data-testid="proposal-status" />
                </h1>
                <p class="mt-1.5 flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-neutral" data-testid="proposal-meta">
                    <span class="font-medium text-base-content"><span class="font-mono">{{ $overview->proposal->career->code }}</span> · {{ $overview->proposal->career->name }}</span>
                    <span>{{ $overview->proposal->modality->name }}</span>
                    <span>{{ $overview->proposal->term->name }}</span>
                    @if ($offer)
                        <span data-testid="proposal-offer">{{ $offer }}</span>
                    @endif
                </p>
                @if ($coordinators !== [])
                    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-neutral" data-testid="proposal-coordinators">
                        <x-icon name="o-users" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>{{ count($coordinators) > 1 ? 'Coordinan:' : 'Coordina:' }}</span>
                        @foreach ($coordinators as $coordinator)
                            {{-- «(tú)» y lo que cubre van en el mismo texto que el nombre: al partirse no quedan sueltos. --}}
                            <span class="inline-flex items-start gap-1.5">
                                <x-academic-load::campus-tag :campus="$coordinator['campusKey'] === null ? null : $columns[$coordinator['campusKey']]['campus']" />
                                <span><span class="text-base-content">{{ $coordinator['name'] }}</span>@if ($coordinator['me']) (usted)@endif @if ($coordinator['covers'])· {{ $coordinator['covers'] }}@endif</span>
                            </span>
                            {{-- En el celular cada coordinador ya va en su renglón: el «·» quedaría solo. --}}
                            @if (! $loop->last)<span aria-hidden="true" class="max-sm:hidden">·</span>@endif
                        @endforeach
                    </p>
                @endif
                <p class="mt-1 flex items-start gap-x-2 text-sm text-neutral" data-testid="forecast-line">
                    <x-icon name="o-sparkles" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0">{{ $forecastLine }}</span>
                </p>
                @if ($sent)
                    <p class="mt-1 flex items-start gap-x-2 text-sm text-neutral" data-testid="proposal-sent">
                        <x-icon name="o-paper-airplane" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                        <span class="min-w-0">Enviada por <span class="font-medium text-base-content">{{ $sent['name'] }}</span>@if ($sent['campus']) ({{ $sent['campus'] }})@endif el {{ $sent['at'] }}@if ($sent['returned']) · {{ $sent['returned'] }}@endif</span>
                    </p>
                @endif
            </div>

            <div class="flex flex-wrap items-end gap-3">
                <x-core::modality-scope :options="$modalityOptions" :selected="$modalityCode" class="max-md:w-full md:w-56" />
                @if (count($careers) > 1)
                    <x-select label="Carrera" wire:model.live="careerId" :options="$careers" option-value="id" option-label="name" class="select-sm" data-testid="proposal-career" />
                @endif
                @if ($canSubmit)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        @if ($submitReason)
                            <span id="submit-reason" class="text-sm text-neutral" data-testid="submit-reason">{{ $submitReason }}</span>
                        @endif
                        <x-button :label="$proposal->status === \App\Modules\AcademicLoad\Enums\ProposalStatus::Returned ? 'Reenviar propuesta' : 'Enviar propuesta'" icon="o-paper-airplane" class="btn-primary"
                            wire:click="confirmSubmit" spinner="confirmSubmit" :disabled="! $proposal->status->isEditable()" :aria-describedby="$submitReason ? 'submit-reason' : null" data-opener data-testid="submit-proposal" />
                    </div>
                @endif
            </div>
        </div>

        @if ($scopeNote)
            {{-- En el celular, una línea y «Más» con el detalle (decidido el 17 de noviembre de 2026). --}}
            <x-alert icon="o-lock-closed" class="alert-info alert-soft min-h-0 items-center py-1.5 text-sm" data-testid="proposal-scope">
                <div x-data="{ more: false }" class="min-w-0">
                    <p x-show="! more" class="md:hidden">Usted cambia lo de <span class="font-semibold">{{ $scopeNote['codes'] }}</span>. <button type="button" class="link font-medium" x-on:click="more = true" aria-expanded="false" data-testid="proposal-scope-more">Más</button></p>
                    <p x-bind:class="{ 'max-md:hidden': ! more }" class="max-md:hidden">Coordina <span class="font-mono">{{ $scopeNote['career'] }}</span> en {{ $scopeNote['campuses'] }}: cambia los alumnos esperados, los grupos y los paquetes de <span class="font-semibold">{{ $scopeNote['codes'] }}</span>. {{ $scopeNote['others'] }} Lo ve para comparar. Cualquiera de los coordinadores envía la propuesta y Nexus avisa a los demás.</p>
                </div>
            </x-alert>
        @endif

        @foreach ($columns as $column)
            @if ($column['zeroAlert'])
                {{-- M14: la columna de un campus inactivo que todavía pide grupos; se dejan en 0 con «Dejar en 0» en cada fila. --}}
                <x-alert icon="o-no-symbol" class="alert-warning alert-soft text-sm" data-testid="inactive-column-{{ $column['campus']->code }}">
                    <span>{{ $column['readonly'] }} Para enviar la propuesta, ninguna fila de {{ $column['campus']->code }} puede pedir grupos.</span>
                </x-alert>
            @endif
        @endforeach

        @if ($returnedParts !== [])
            <div class="space-y-1.5" data-testid="returned-parts">
                @foreach ($returnedParts as $part)
                    @php
                        $partCode = $part['department']->code;
                        $total = count($part['items']);
                        $position = $returnedAt === null ? 0 : min($returnedAt, $total - 1);
                        $here = $department === $partCode && $returnedAt !== null && $total > 1;
                        $lead = $part['department']->name.' regresó su parte';
                        $rest = ($part['comment'] ? ": “{$part['comment']}”" : '').' · '.$part['subjects'].' '.($part['subjects'] === 1 ? 'materia' : 'materias');
                    @endphp
                    <x-alert icon="o-arrow-uturn-left" class="alert-error alert-soft min-h-0 items-center gap-x-2 py-1.5 text-sm" wire:key="returned-{{ $partCode }}" data-testid="returned-{{ $partCode }}">
                        <span class="min-w-0 md:truncate" title="{{ $lead.$rest }}"><span class="font-semibold">{{ $lead }}</span>{{ $rest }}</span>
                        <x-slot:actions>
                            <x-button :label="$here ? ($position + 1).' de '.$total.' ›' : 'Ver'" class="btn-xs btn-ghost" wire:click="showDepartment('{{ $partCode }}')"
                                :aria-label="$here ? 'Ir a la siguiente materia regresada de '.$part['department']->name.': '.($position + 1).' de '.$total : 'Ver las materias de '.$part['department']->name" data-testid="see-{{ $partCode }}" />
                        </x-slot:actions>
                    </x-alert>
                @endforeach
            </div>
        @endif

        @if ($recalculated > 0)
            {{-- En el celular, «Revisar proyección» baja debajo del texto en vez de angostarlo. --}}
            <x-alert icon="o-arrow-path" class="alert-info alert-soft min-h-0 items-center gap-x-2 py-1.5 text-sm max-sm:grid-flow-row max-sm:grid-cols-[auto_1fr] max-sm:gap-y-1 max-sm:[&>:last-child]:col-start-2" data-testid="recalc-alert">
                <span>La proyección se recalculó el {{ $projection->computedAtText((string) config('app.timezone')) }}; lo sugerido se actualizó solo; en <span class="font-semibold">{{ $recalculated }} {{ $recalculated === 1 ? 'materia que corrigió' : 'materias que corrigió' }}</span> ahora sugiere otra cosa.</span>
                <x-slot:actions>
                    <x-button label="Revisar proyección" class="btn-xs btn-ghost" wire:click="setView('revisar')" data-testid="recalc-review" />
                </x-slot:actions>
            </x-alert>
        @endif

        @if ($projection->hasForecast())
            <div role="tablist" aria-label="Propuesta y proyección" class="tabs tabs-border flex-nowrap overflow-x-auto" data-testid="forecast-tabs">
                <button type="button" role="tab" id="tab-proposal" aria-controls="proposal-panel" aria-selected="{{ $view !== 'revisar' ? 'true' : 'false' }}" wire:click="showProposal" data-testid="tab-proposal"
                    @class(['tab shrink-0 gap-2', 'tab-active font-bold' => $view !== 'revisar', 'text-neutral!' => $view === 'revisar'])>
                    <x-icon name="o-table-cells" class="h-4 w-4" aria-hidden="true" />Propuesta
                </button>
                <button type="button" role="tab" id="tab-review" aria-controls="proposal-panel" aria-selected="{{ $view === 'revisar' ? 'true' : 'false' }}" wire:click="setView('revisar')" data-testid="tab-review"
                    @class(['tab shrink-0 gap-2', 'tab-active font-bold' => $view === 'revisar', 'text-neutral!' => $view !== 'revisar'])>
                    <x-icon name="o-sparkles" class="h-4 w-4" aria-hidden="true" />Revisar proyección
                    @if ($reviewCounts[''] > 0)
                        <span class="badge badge-info badge-soft badge-sm font-mono" data-testid="review-count">{{ $reviewCounts[''] }}</span>
                    @endif
                </button>
            </div>
        @endif

        <div id="proposal-panel" @if ($projection->hasForecast()) role="tabpanel" aria-labelledby="{{ $view === 'revisar' ? 'tab-review' : 'tab-proposal' }}" @endif class="space-y-4">
            @if ($view === 'revisar')
                @include('academic-load::proposal.review')
            @else
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div role="group" aria-label="Vista" class="join">
                            <button type="button" wire:click="setView('reticula')" aria-pressed="{{ $view === 'reticula' ? 'true' : 'false' }}" data-testid="view-grid"
                                @class(['btn btn-sm join-item', 'btn-primary' => $view === 'reticula'])><x-icon name="o-squares-2x2" class="w-4 h-4" />Retícula</button>
                            <button type="button" wire:click="setView('tabla')" aria-pressed="{{ $view === 'tabla' ? 'true' : 'false' }}" data-testid="view-table"
                                @class(['btn btn-sm join-item', 'btn-primary' => $view === 'tabla'])><x-icon name="o-table-cells" class="w-4 h-4" />Tabla</button>
                        </div>
                        <span class="h-6 border-s border-base-300" aria-hidden="true"></span>
                        <div role="group" aria-label="Materias" class="join" data-testid="groups-filter">
                            @foreach (['' => 'Todas', 'con' => 'Con grupos', 'sin' => 'Sin grupos'] as $filter => $filterLabel)
                                <button type="button" wire:click="filterGroups('{{ $filter }}')" aria-pressed="{{ $groupsFilter === $filter ? 'true' : 'false' }}" data-testid="filter-{{ $filter === '' ? 'todas' : $filter }}"
                                    @class(['btn btn-sm join-item', 'btn-primary' => $groupsFilter === $filter])>{{ $filterLabel }}</button>
                            @endforeach
                        </div>
                    </div>
                    @if ($view !== 'tabla')
                        @include('academic-load::proposal.totals')
                    @endif
                    @if ($view === 'tabla' && $department !== '')
                        <label class="flex cursor-pointer items-center gap-2 text-sm">
                            <input type="checkbox" class="checkbox checkbox-sm" wire:model.live="onlyDepartment" data-testid="only-department" />
                            Mostrar solo {{ $department }}
                        </label>
                    @endif
                </div>

                <div class="min-[1700px]:grid min-[1700px]:grid-cols-[15rem_minmax(0,1fr)] min-[1700px]:items-start min-[1700px]:gap-5 max-[1699px]:space-y-4">
                    @include('academic-load::proposal.departments')

                    <div class="min-w-0 space-y-4">
                        {{-- Arriba de los paquetes, que también quedan bloqueados (decidido el 17 de noviembre de 2026). --}}
                        @if ($view === 'tabla' && $generalLock)
                            <x-alert icon="o-lock-closed" class="alert-warning alert-soft text-sm" :title="$generalLock->message('')" data-testid="table-lock" />
                        @endif
                        @if ($packages?->shown())
                            @include('academic-load::proposal.packages')
                        @endif
                        @if ($view === 'tabla')
                            @include('academic-load::proposal.table')
                        @else
                            @include('academic-load::proposal.grid')
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- Los modales y el panel van en la página y no dentro de otra caja: el panel se desliza con transform. --}}
        @if ($canSubmit)
            <x-modal wire:model="showSubmit" box-class="max-w-lg" aria-labelledby="submit-title" data-testid="submit-modal">
                @if ($showSubmit)
                    @include('academic-load::proposal.submit')
                @endif
            </x-modal>
        @endif

        <x-drawer wire:model.live="showPackage" right close-on-escape class="w-full max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="package-drawer-title" data-testid="package-drawer">
            @if ($showPackage)
                @include('academic-load::proposal.package-panel')
            @endif
        </x-drawer>

        <x-drawer wire:model.live="showDrawer" right close-on-escape class="w-full max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="proposal-drawer-title" data-testid="proposal-drawer">
            @if ($selected !== null)
                @include('academic-load::proposal.item-panel', ['row' => $selected])
            @endif
        </x-drawer>
    @endif
</div>
