{{--
    Listado de alumnos con la anatomía de una pantalla de catálogo (DESIGN.md, "Layout"): encabezado con
    búsqueda y filtros, sin acción principal porque los alumnos llegan de la importación; tabla en una
    superficie blanca con filete, el número de control en Mono y el estatus con su insignia; al pie, el rango
    y la paginación. Debajo de 768 px, renglones apilados (control, nombre y estatus; luego el detalle).

    Al abrir la ficha de un alumno guarda la posición del scroll; al volver a la lista (el enlace «Alumnos» de la ficha
    o el menú, que también recuerda la página) regresa a ese punto. «Atrás» del navegador ya lo hace solo (wire:navigate).
    El scroll va en un setTimeout porque Livewire sube a la cima en una microtarea que corre después de livewire:navigated.
--}}
<div
    x-data
    x-init="const y = sessionStorage.getItem('nexus.alumnos.scroll');
        if (y !== null) {
            sessionStorage.removeItem('nexus.alumnos.scroll');
            document.addEventListener('livewire:navigated', () => setTimeout(() => $el.isConnected && window.scrollTo(0, Number(y))), { once: true });
        }"
    x-on:click="$event.target.closest('[data-keeps-scroll]') && $event.button === 0 && ! ($event.ctrlKey || $event.metaKey || $event.shiftKey) && sessionStorage.setItem('nexus.alumnos.scroll', window.scrollY)"
>
    <x-header title="Alumnos" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-6!" use-h1 separator progress-indicator>
        <x-slot:subtitle class="max-w-prose text-sm text-neutral!">
            Los alumnos que llegan del SII, con su avance en la retícula. Solo lectura: se actualizan con cada importación de alumnos y de kárdex.
        </x-slot:subtitle>

        <x-slot:actions class="w-full flex-wrap md:w-auto">
                <div class="w-full md:w-64">
                    <x-input wire:model.live.debounce.300ms="search" placeholder="Número de control o nombre" aria-label="Buscar alumnos" icon="o-magnifying-glass" clearable />
                </div>
                <div class="w-full md:w-44">
                    <x-core::campus-filter :options="$campusOptions" :selected="$shownCampus?->code" all compact class="w-full" />
                </div>
                <div class="w-full md:w-48">
                    <x-select wire:model.live="career" aria-label="Carrera" :options="$options['careers']" placeholder="Todas las carreras" />
                </div>
                <div class="w-full md:w-40">
                    <x-select wire:model.live="plan" aria-label="Plan" :options="$options['plans']" placeholder="Todos los planes" />
                </div>
                <div class="w-full md:w-44">
                    <x-select wire:model.live="semester" aria-label="Semestre" :options="$options['semesters']" placeholder="Cualquier semestre" />
                </div>
                <div class="w-full md:w-44">
                    <x-select wire:model.live="status" aria-label="Estatus" :options="$statuses" placeholder="Todos los estatus" />
                </div>
            </x-slot:actions>
    </x-header>

    <div>
        <div class="overflow-hidden rounded-box border border-base-300 bg-base-100">
            <x-table
                :headers="$headers"
                :rows="$students"
                :row-decoration="$rowDecoration"
                class="max-md:hidden [&_th]:text-[11.5px] [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-[0.09em] [&_th]:text-secondary-muted [&_thead]:bg-secondary/40"
            >
                @scope('cell_control_number', $student)
                    <span @class(['font-mono text-[15px] tabular-nums', 'font-semibold' => $student->is_active])>{{ $student->control_number }}</span>
                @endscope

                @scope('cell_campus', $student)
                    <span class="font-mono" title="{{ $student->campus->name }}" data-testid="student-campus">{{ $student->campus->code }}</span>
                @endscope

                @scope('cell_career', $student)
                    <span class="block max-w-36 truncate" title="{{ $student->career->name }}">
                        <span class="font-mono">{{ $student->career->code }}</span><span class="text-neutral max-[1200px]:hidden"> · {{ $student->career->name }}</span>
                    </span>
                @endscope

                @scope('cell_plan', $student)
                    <span class="whitespace-nowrap font-mono">{{ $student->studyPlan->code }}</span>
                @endscope

                @scope('cell_current_semester', $student)
                    <span class="font-mono tabular-nums">{{ $student->current_semester ?? '—' }}</span>
                @endscope

                @scope('cell_credits', $student)
                    <span class="whitespace-nowrap font-mono tabular-nums">{{ $student->progress?->credits_approved ?? '—' }}@if ($student->studyPlan->total_credits) / {{ $student->studyPlan->total_credits }}@endif</span>
                @endscope

                @scope('cell_status', $student)
                    @include('students::status-badge', ['status' => $student->status])
                @endscope

                @scope('actions', $student)
                    <a href="{{ route('students.show', $student) }}" wire:navigate data-keeps-scroll class="btn btn-ghost btn-sm whitespace-nowrap" aria-label="Ver la ficha de {{ $student->control_number }}" data-testid="show-{{ $student->control_number }}">
                        <x-icon name="o-eye" class="w-4 h-4" /><span class="whitespace-nowrap max-[1200px]:hidden">Ver ficha</span>
                    </a>
                @endscope

                <x-slot:empty>
                    <x-icon name="o-academic-cap" :label="$filtered ? 'Ningún alumno coincide con la búsqueda.' : 'Todavía no hay alumnos: llegan con la importación de alumnos del SII.'" />
                </x-slot:empty>
            </x-table>

            <ul class="divide-y divide-base-300 md:hidden" data-testid="student-cards">
                @forelse ($students as $student)
                    <li wire:key="student-card-{{ $student->id }}" @class(['space-y-1 px-4 py-3', 'text-neutral' => ! $student->is_active])>
                        <div class="flex items-center gap-2.5">
                            <span @class(['font-mono text-[15px] tabular-nums', 'font-semibold' => $student->is_active])>{{ $student->control_number }}</span>
                            <span @class(['min-w-0 flex-1', 'font-semibold' => $student->is_active])>{{ $student->name }}</span>
                            @include('students::status-badge', ['status' => $student->status])
                        </div>
                        <div class="text-sm text-neutral">
                            <span class="font-mono">{{ $student->career->code }}</span> · semestre <span class="font-mono">{{ $student->current_semester ?? '—' }}</span>
                            @if ($student->progress) · <span class="font-mono">{{ $student->progress->credits_approved }}</span> créditos @endif
                        </div>
                        <a href="{{ route('students.show', $student) }}" wire:navigate data-keeps-scroll class="btn btn-ghost btn-sm -ml-3">
                            <x-icon name="o-eye" class="w-4 h-4" />Ver ficha
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-neutral">{{ $filtered ? 'Ningún alumno coincide con la búsqueda.' : 'Todavía no hay alumnos: llegan con la importación de alumnos del SII.' }}</li>
                @endforelse
            </ul>

            @if ($students->isNotEmpty() || $students->hasPages())
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-base-300 px-4 py-2.5 text-sm text-neutral">
                    @if ($students->isNotEmpty())
                        <p>Alumnos <span class="font-mono">{{ $students->first()->control_number }}</span>@if ($students->count() > 1) a <span class="font-mono">{{ $students->last()->control_number }}</span> · <span class="font-mono">{{ $students->firstItem() }}–{{ $students->lastItem() }}</span>@else · <span class="font-mono">{{ $students->firstItem() }}</span>@endif de <span class="font-mono">{{ $students->total() }}</span></p>
                    @endif
                    {{ $students->onEachSide(1)->links(data: ['scrollTo' => false]) }}
                </div>
            @endif
        </div>
    </div>
</div>
