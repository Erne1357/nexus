{{--
    La materia de un renglón de «Validar la carga» de la coordinadora (1.93, 1.120, 1.121 y 1.227; maqueta `coord-a`): el
    nombre es `x-core::subject-link` (al catálogo si quien mira lo puede abrir, LV-02), la clave en Mono, el espacio que pide
    (o el faltante «Sin marcar»), el departamento que la imparte, «N grupos · M lugares» y las chapas: «La imparte <depto>
    (no <depto de la materia>)» solo cuando difiere (GD-01) y «Tu observación: …». `$row` es un CareerLoadSubject; `$board`, el CareerLoad. VC-08: la chapa «Cambió» si algún grupo cambió o es nuevo desde la validación.
--}}
<div class="font-semibold leading-snug"><x-core::subject-link :id="$row->subject->id" :name="$row->subject->name" /></div>
<div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[13px] text-neutral">
    <span class="font-mono text-xs">{{ $row->subject->code }}</span>
    @if ($row->subject->required_space)
        <span class="inline-flex items-center gap-1"><x-icon :name="match ($row->subject->required_space) {
            \App\Modules\Academic\Enums\RequiredSpace::Aula => 'o-building-office',
            \App\Modules\Academic\Enums\RequiredSpace::SalaComputo => 'o-computer-desktop',
            \App\Modules\Academic\Enums\RequiredSpace::Laboratorio => 'o-beaker',
        }" class="h-4 w-4" aria-hidden="true" />{{ $row->subject->required_space->label() }}</span>
    @else
        <x-core::missing-chip label="Sin marcar" />
    @endif
    <span>{{ $row->department->name }}</span>
    <span>{{ count($row->groups) }} {{ count($row->groups) === 1 ? 'grupo' : 'grupos' }} · <b class="font-mono tabular-nums text-base-content">{{ $row->seats }}</b> lugares</span>
</div>
@php($teachingElsewhere = (string) $row->department->getKey() !== (string) $row->subject->department_id)
@php($subjectChanged = $board->subjectChanged($row))
@if ($teachingElsewhere || $row->observation || $subjectChanged)
    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
        @if ($teachingElsewhere)
            <x-core::status-badge tone="info" icon="o-building-office-2" :label="'La imparte '.$row->department->name.' (no '.($row->subject->department?->name ?? 'su departamento').')'" data-testid="teaching-tag" />
        @endif
        @if ($subjectChanged)
            <x-core::status-badge tone="warning" icon="o-arrow-path" label="Cambió" data-testid="subject-changed" />
        @endif
        @if ($row->observation)
            <x-core::status-badge :tone="$row->observation->isPending() ? 'warning' : 'success'" icon="o-flag" :label="'Tu observación: '.($row->observation->isPending() ? 'pendiente' : 'atendida')" data-testid="observation-badge" />
        @endif
    </div>
@endif
