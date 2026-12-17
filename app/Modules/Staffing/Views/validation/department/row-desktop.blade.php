{{--
    Una fila de la tabla compacta de «Validar la carga» del departamento (tarea 1.94, 1.121 y 1.225; maqueta `jpd-a`), con
    las mismas piezas que la tarjeta (`row-card`): clave y letra con la carrera y el semestre, materia con su tipo de
    espacio, horario y salón, cupo (solo lectura: se cambia en el cajón), docente y, al final, el estado único del grupo
    (LV-02) con la única acción de la fila. LV-01: con docente, el relleno lila y el riel de 4 px (en la primera celda, porque
    el riel en `tr` no se pinta con las celdas contiguas); un choque duro pinta el riel en `error`. La clase `tr[data-row]` y
    `data-row-enter` son del Alpine `catalogReviewList` (J, K, Espacio, R y Enter). `$line` es una fila de
    DepartmentLoadReview::rows(); `$stamp` viene de la página.
--}}
@php($group = $line['row']->group)
@php($subject = $line['subject']->subject)
@php($mark = $line['mark'])
@php($pending = $mark === null)
@php($assigned = $line['row']->hasTeacher())
<tr wire:key="row-{{ $group->id }}" data-row="{{ $group->id }}" data-group="{{ $group->id }}" @if ($pending) data-pending @endif @if ($assigned) data-assigned @endif tabindex="-1" aria-label="{{ $subject->code }} · {{ $group->code }}"
    x-bind:class="isSelected('{{ $group->id }}') && 'bg-primary/10!'"
    @class(['border-base-300 outline-primary focus-visible:outline-2 focus-visible:-outline-offset-2', \App\Modules\Core\Support\AssignedSurface::FILL => $assigned])>
    <td @class(['w-1', \App\Modules\Core\Support\AssignedSurface::RAIL => $assigned && $line['row']->conflicts === [], 'shadow-[inset_4px_0_0_var(--color-error)]' => $line['row']->conflicts !== []])>
        @if ($pending)
            <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir el grupo {{ $group->code }} de {{ $subject->code }}" data-testid="select-{{ $group->code }}" x-bind:checked="isSelected('{{ $group->id }}')" x-on:change="toggle('{{ $group->id }}')">
        @endif
    </td>
    <td class="max-w-64 min-[1440px]:max-w-80">
        <x-core::group-ref :subject-code="$subject->code" :group-code="$group->code" :career="$group->ownerCareer?->code" :career-name="$group->ownerCareer?->name"
            :semester="$group->semester" :campus="$group->campus" :assigned="$assigned"
            :click="'$dispatchTo(\'staffing::components.current-load-drawer\', \'open-load-group\', { id: \''.$group->id.'\' })'"
            :key-attributes="['data-row-enter' => true, 'aria-label' => 'Editar el grupo '.$group->code.' de '.$subject->code, 'data-testid' => 'open-group']" />
        <div class="mt-0.5 font-semibold leading-snug"><x-core::subject-link :id="$subject->id" :name="$subject->name" /></div>
        @include('staffing::validation.department.space')
        @if ($line['observation'])
            <x-core::status-badge tone="warning" icon="o-flag" :label="$line['observation']->career?->code.': '.$line['observation']->kind->label()" class="mt-1" data-testid="observation-badge" />
        @endif
    </td>
    <td class="max-w-48 space-y-1.5 text-sm">
        @include('staffing::validation.department.sessions')
        @include('staffing::validation.department.teacher')
    </td>
    <td class="whitespace-nowrap text-end">
        <span class="inline-flex items-center gap-1 font-mono text-sm font-semibold tabular-nums text-neutral" data-testid="capacity-{{ $group->code }}" title="Cupo"><x-icon name="o-users" class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Cupo </span>{{ $group->capacity }}</span>
    </td>
    <td class="whitespace-nowrap">
        <div class="flex flex-col items-start gap-1.5">
            @include('staffing::validation.department.checks', ['errorsOnly' => true])
            @include('staffing::validation.department.review-mark', ['compact' => false])
        </div>
    </td>
</tr>
