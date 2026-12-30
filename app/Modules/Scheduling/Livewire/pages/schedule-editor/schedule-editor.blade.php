{{--
    Editor de horarios (tarea 3.5; maqueta A «Semana con bandeja», `.impeccable/mocks/horarios/a.html`; DESIGN.md,
    "Editor de horarios"):
    - Con `?solicitud=`, la franja «Por colocar» (scheduling::editor.pending, tarea 8.7) debajo del encabezado.
    - Encabezado: «Editor de horarios» con el periodo, y el resumen (la modalidad con una sola y el campus con uno solo, la
      retícula, los grupos, las horas colocadas y las insignias de choques y avisos, que llevan al panel).
    - Selectores (maqueta U2, opción A): Modalidad (con más de una), Carrera, Retícula (la vigente con «Vigente», las viejas con «Plan anterior» y sus grupos sin acomodar),
      Semestre, Docente o Salón según la vista,
      Campus (un campus a la vez, con su cuenta) y «Ver por». Un aviso por retícula vieja con grupos sin acomodar.
    - Desde 1200 px, a la izquierda y pegada arriba, la bandeja de grupos por materia y «Choques del semestre», que se
      pliegan a una tira (scheduling::editor.tray-strip; `openTray`/`closeTray`, D5) para darle ancho a la semana: con
      el área del editor de 72rem o más van en su columna y quien edita las pliega; más angosta empiezan plegadas y se
      abren encima de la semana. Antes de 1200 px, arriba y abajo de la semana, plegables. A la derecha, la barra del grupo elegido (o del docente o salón) y la
      semana (scheduling::editor.week); bajo 768 px, la lista de horas de un día (scheduling::editor.day-list).
    - «Ver por» = Semestre · Materia · Docente · Salón. «Materia» (D2; scheduling::editor.subjects) cambia la bandeja por
      la lista de materias del departamento con sus grupos de cualquier carrera; al elegir un grupo, la semana es el
      semestre de su carrera dueña (con los demás grupos atenuados) y la línea de contexto lo dice. Quien no tiene carreras
      propias abre ahí.
    - Los cajones de la sesión y del grupo, componentes aparte (scheduling::components.session-drawer y .group-drawer)
      que se abren con `$dispatchTo` sin volver a pintar la página.
    El teclado de la semana y de la bandeja, «Ir a la semana» (el primer enlace de la página, visible con el foco), el
    día del celular, «Ver» de un choque y el foco al cerrar un cajón son del componente Alpine `scheduleEditor`
    (resources/js/app.js). Esc quita la selección si no hay cajón ni menú abiertos.
--}}
<div class="space-y-4" x-data="scheduleEditor($wire.entangle('day'))"
    x-on:editor-placed.window="$nextTick(() => keep($event.detail.id))"
    x-on:keydown.escape.window="escape()"
    x-on:scroll.window.passive="placeTip()"
    x-on:resize.window="placeTip()"
    x-on:click.capture="remember($event)"
    x-on:open="drawerOpened()"
    x-on:close="drawerClosed()">
    @unless ($message)
        <a href="#editor-week" x-on:click.prevent="toWeek()" data-testid="skip-to-week"
            class="btn btn-primary btn-sm pointer-events-none fixed top-[calc(var(--shell-top)+0.75rem)] left-1/2 z-20 -translate-x-1/2 -translate-y-[calc(100%+var(--shell-top))] opacity-0 shadow-float focus-visible:pointer-events-auto focus-visible:translate-y-0 focus-visible:opacity-100">Ir a la semana</a>
    @endunless
    <div>
        <h1 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[1.625rem] leading-tight font-bold md:text-3xl">
            Editor de horarios
            @if ($term)
                <x-core::status-badge tone="primary" :label="$term->name" />
            @endif
        </h1>
        @unless (isset($plan) || $view === 'materia')
            {{-- Sin retícula que mostrar, los selectores no llegan al campus (y sin carrera no se pintan): el alcance va
                 aquí para poder cambiarlo. --}}
            <div class="mt-2 flex flex-wrap items-end gap-x-4 gap-y-3" data-testid="editor-scope">
                @unless ($career || $careers !== [])
                    <x-core::modality-scope :options="$modalityOptions" :selected="$shownModality->code" class="max-md:w-full md:w-56" />
                @endunless
                <x-core::campus-filter :options="$campusOptions" :selected="$campusCode" />
            </div>
        @endunless
        @if ($view === 'materia' && $term)
            <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-neutral" data-testid="editor-facts">
                @if ($modalityOptions->count() <= 1)
                    <span class="font-medium text-base-content" data-testid="editor-modality">{{ $shownModality->name }}</span>
                @endif
                @if ($campusOptions->count() <= 1)
                    <span class="font-medium text-base-content">{{ $shownCampus->name }}</span>
                @endif
                <span>Materias <span class="font-mono text-base-content">{{ count($materias) }}</span></span>
                <span>Grupos <span class="font-mono text-base-content">{{ $materiaGroupCount }}</span></span>
                @if ($materiaUnscheduled > 0)
                    <x-core::status-badge tone="warning" icon="o-exclamation-triangle" :label="$materiaUnscheduled.' sin horario'" />
                @endif
                @isset($hardCount)
                    <a href="#choques" x-on:click="if (! document.getElementById('choques')?.offsetParent) { openTray() }" class="rounded-selector focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" data-testid="hard-count">
                        <x-core::status-badge :tone="$hardCount > 0 ? 'error' : 'success'" :label="$hardCount === 1 ? '1 choque' : $hardCount.' choques'" />
                    </a>
                @endisset
            </div>
        @endif
        @if (isset($plan) && $view !== 'materia')
            <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-neutral" data-testid="editor-facts">
                @if ($modalityOptions->count() <= 1)
                    <span class="font-medium text-base-content" data-testid="editor-modality">{{ $shownModality->name }}</span>
                @endif
                @if ($campusOptions->count() <= 1)
                    <span class="font-medium text-base-content">{{ $shownCampus->name }}</span>
                @endif
                <span>Retícula <span class="font-mono text-base-content">{{ $plan->code }}</span></span>
                <span>Grupos <span class="font-mono text-base-content">{{ count($groups) }}</span></span>
                <span>Horas colocadas <span class="text-base-content"><span class="font-mono">{{ $placedHours }}</span> de <span class="font-mono">{{ $requiredHours }}</span></span></span>
                <a href="#choques" x-on:click="if (! document.getElementById('choques')?.offsetParent) { openTray() }" class="rounded-selector focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" data-testid="hard-count">
                    <x-core::status-badge :tone="$hardCount > 0 ? 'error' : 'success'" :label="$hardCount === 1 ? '1 choque' : $hardCount.' choques'" />
                </a>
                @if ($softCount > 0)
                    <a href="#choques" x-on:click="if (! document.getElementById('choques')?.offsetParent) { openTray() }" class="rounded-selector focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        <x-core::status-badge tone="warning" icon="o-exclamation-triangle" :label="$softCount === 1 ? '1 aviso' : $softCount.' avisos'" />
                    </a>
                @endif
            </div>
        @endif
    </div>

    @if ($placements)
        @include('scheduling::editor.pending', ['placements' => $placements])
    @endif

    @if ($career || $careers !== [] || $view === 'materia')
        @include('scheduling::editor.controls')
    @endif

    @if ($message && $view !== 'materia')
        <div class="flex flex-col items-center gap-2 rounded-box border border-dashed border-base-300 bg-base-100 px-5 py-10 text-center" data-testid="editor-empty">
            <x-icon name="o-calendar" class="h-6 w-6 text-neutral" aria-hidden="true" />
            <p class="max-w-prose text-neutral">{{ $message }}</p>
        </div>
    @elseif ($view === 'materia' && $term)
        <div class="@container/editor" data-editor-area>
        <div class="grid items-start gap-4 desktop:grid-cols-[18.25rem_minmax(0,1fr)]">
            <div class="contents desktop:sticky desktop:top-[calc(var(--shell-top)+1rem)] desktop:col-start-1 desktop:row-start-1 desktop:flex desktop:max-h-[calc(100dvh-var(--shell-top)-2rem)] desktop:flex-col desktop:gap-3" data-testid="tray-column">
                @include('scheduling::editor.subjects')
                @if ($selected ?? null)
                    @include('scheduling::editor.conflicts')
                @endif
            </div>
            <div class="order-2 grid min-w-0 content-start gap-2.5 desktop:col-start-2 desktop:row-start-1">
                @if ($selected ?? null)
                    @include('scheduling::editor.bar')
                    <p class="grid gap-0.5 text-sm text-neutral" data-testid="subject-context">
                        <span><b class="font-medium text-base-content">{{ $career->code }} · Semestre <span class="font-mono">{{ $semester }}</span></b> · {{ $career->name }}, retícula <span class="font-mono">{{ $plan->code }}</span>, la carrera dueña del grupo.</span>
                        <span>Sus otros grupos van atenuados: así ves con qué choca su alumno tipo <span class="font-mono">· HC-03</span></span>
                    </p>
                    @include('scheduling::editor.week')
                    @include('scheduling::editor.day-list')
                @else
                    <div class="flex flex-col items-center gap-2 rounded-box border border-dashed border-base-300 bg-base-100 px-5 py-10 text-center" data-testid="subject-prompt">
                        <x-icon name="o-calendar" class="h-6 w-6 text-neutral" aria-hidden="true" />
                        <p class="max-w-prose text-neutral">{{ $subjectId === '' ? 'Abre una materia y elige uno de sus grupos para ver su semana.' : 'Elige un grupo para ver su semana.' }}</p>
                    </div>
                @endif
            </div>
        </div>
        </div>
    @else
        @foreach ($pending as $row)
            <div role="alert" class="alert alert-warning alert-soft flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-testid="priority-notice">
                <x-icon name="o-exclamation-triangle" class="h-5 w-5 shrink-0" aria-hidden="true" />
                <span><b class="font-medium text-base-content">Retícula <span class="font-mono">{{ $row['code'] }}</span>: {{ $row['unscheduled'] }} {{ $row['unscheduled'] === 1 ? 'grupo' : 'grupos' }} sin acomodar</b> · se acomodan primero</span>
                <x-button label="Ir" icon-right="o-arrow-right" class="btn-ghost btn-sm ms-auto underline" wire:click="choosePlan('{{ $row['id'] }}')" spinner="choosePlan" />
            </div>
        @endforeach

        <div class="@container/editor" data-editor-area>
        <div class="group/editor grid items-start gap-4 desktop:grid-cols-[2.5rem_minmax(0,1fr)] desktop:@min-[72rem]/editor:grid-cols-[18.25rem_minmax(0,1fr)] desktop:@min-[72rem]/editor:data-[tray=folded]:grid-cols-[2.5rem_minmax(0,1fr)]"
            @if ($view === 'semestre') x-bind:data-tray="trayOver ? 'over' : (trayFolded ? 'folded' : null)" @endif>
            @if ($view === 'semestre')
                @include('scheduling::editor.tray-strip')
                <div class="contents desktop:sticky desktop:top-[calc(var(--shell-top)+1rem)] desktop:col-start-1 desktop:row-start-1 desktop:hidden desktop:max-h-[calc(100dvh-var(--shell-top)-2rem)] desktop:flex-col desktop:gap-3 desktop:@min-[72rem]/editor:flex desktop:@min-[72rem]/editor:group-data-[tray=folded]/editor:hidden desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:z-20 desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:flex desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:w-[19rem] desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:rounded-box desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:bg-base-200 desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:p-1.5 desktop:@max-[72rem]/editor:group-data-[tray=over]/editor:shadow-float"
                    x-on:click.outside="if (trayOver && ! $event.target.closest('[data-tray-unfold]')) { trayOver = false }" data-testid="tray-column">
                    @include('scheduling::editor.tray')
                    @include('scheduling::editor.conflicts')
                </div>
            @endif

            <div @class(['order-2 grid min-w-0 content-start gap-2.5', 'desktop:col-span-2' => $view !== 'semestre', 'desktop:col-start-2 desktop:row-start-1' => $view === 'semestre'])>
                @include('scheduling::editor.bar')
                @include('scheduling::editor.week')
                @include('scheduling::editor.day-list')
            </div>
        </div>
        </div>
    @endif

    @if ($term)
        <livewire:scheduling::components.session-drawer :term-id="$termId" :campus-id="$campusId" />
        <livewire:scheduling::components.group-drawer :term-id="$termId" :campus-id="$campusId" />
    @endif
</div>
