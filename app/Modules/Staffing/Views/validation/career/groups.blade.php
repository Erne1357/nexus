{{--
    Los grupos de una materia en «Validar la carga» de la coordinadora (1.121, 1.227; LV-01 a LV-03), en sublíneas bajo la
    materia: letra, horario con su salón, docente y lugares. Docente y salón son de solo lectura (D2, confirmado el 17 de
    diciembre de 2026): si algo falta, la coordinadora deja una observación desde «Acciones». LV-01: el grupo con docente va en
    la superficie «asignado». Con container queries: en ancho amplio es una retícula de cuatro columnas; en angosto, un
    renglón que baja. VC-08: un grupo que cambió o es nuevo desde la validación lleva su detalle en su propio renglón bajo la sublínea (la chapa «Cambió» va en la materia). `$row` es un CareerLoadSubject; `$board`, el CareerLoad.
--}}
<div class="@container mt-2 grid gap-1" data-testid="subject-groups">
    @foreach ($row->groups as $line)
        @php($group = $line['group'])
        @php($assigned = $group->teacher_id !== null)
        <div @class(['rounded py-1 pr-2', 'bg-base-200 pl-2' => ! $assigned, 'pl-3.5 '.\App\Modules\Core\Support\AssignedSurface::SURFACE => $assigned]) data-group="{{ $group->id }}" @if ($assigned) data-assigned @endif>
        <div class="grid items-center gap-x-3 gap-y-1 grid-cols-[1.5rem_minmax(0,1fr)_auto] @xl:grid-cols-[1.5rem_minmax(11rem,1.2fr)_minmax(0,1fr)_4.5rem]">
            <span @class(['whitespace-nowrap font-mono text-[15px] font-bold leading-tight', \App\Modules\Core\Support\AssignedSurface::KEY => $assigned]) data-group-key><span class="sr-only">Grupo </span>{{ $group->code }}</span>
            <span class="flex min-w-0 flex-wrap items-center gap-1.5" data-testid="group-sessions">
                @forelse ($line['chips'] as $chip)
                    <x-core::session-chip :label="$chip['label']" :room-id="$chip['roomId']" :room="$chip['room']" :virtual="$chip['virtual']" />
                @empty
                    <x-core::missing-chip label="Sin horario" />
                @endforelse
            </span>
            <span class="text-end font-mono text-[13px] tabular-nums @xl:order-last"><b>{{ $group->capacity }}</b><span class="text-neutral"> lug.</span></span>
            <span class="col-start-2 col-end-4 min-w-0 @xl:col-auto" data-testid="group-teacher"><x-core::teacher-link :id="$group->teacher_id" :name="$group->teacher?->name" /></span>
        </div>
        @if ($changes = $board->changeOf((string) $group->getKey()))
            <p class="mt-1 flex items-start gap-1.5 ps-9 text-[12.5px] text-base-content/85" data-testid="group-changed"><x-icon name="o-arrow-path" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span><span class="sr-only">Cambió: </span>{{ implode(' · ', $changes) }}</span></p>
        @endif
        </div>
    @endforeach
</div>
