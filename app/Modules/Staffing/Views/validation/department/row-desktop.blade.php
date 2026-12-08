{{--
    Una fila de la tabla de «Validar la carga» del departamento (tarea 1.94 y 1.121; maqueta 2-depto-b «Tabla de
    revisión»), con las mismas piezas que la tarjeta (`row-card`): la clave del grupo, la materia, sus sesiones, el cupo, el
    docente, «Para revisar» y la marca de revisión. LV-01: con docente, el relleno lila y el riel de 4 px (en la primera
    celda, porque el riel en `tr` no se pinta con las celdas contiguas); un choque duro pinta el riel en `error`. La
    clase `tr[data-row]` y `data-row-enter` son del Alpine `catalogReviewList` (J, K, Espacio, R y Enter).
    `$line` es una fila de DepartmentLoadReview::rows(); `$spaceAllowed`, `$manageAllowed` y `$stamp` vienen de la página.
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
    <td class="min-w-40">
        <x-core::group-ref :subject-code="$subject->code" :group-code="$group->code" :career="$group->ownerCareer?->code" :career-name="$group->ownerCareer?->name"
            :semester="$group->semester" :campus="$group->campus" :assigned="$assigned"
            :click="'$dispatchTo(\'staffing::components.current-load-drawer\', \'open-load-group\', { id: \''.$group->id.'\' })'"
            :key-attributes="['data-row-enter' => true, 'aria-label' => 'Editar el grupo '.$group->code.' de '.$subject->code, 'data-testid' => 'open-group']" />
    </td>
    <td class="max-w-56 xl:max-w-64">
        <div class="font-semibold"><x-core::subject-link :id="$subject->id" :name="$subject->name" /></div>
        @include('staffing::validation.department.space')
        @if ($line['observation'])
            <x-core::status-badge tone="warning" icon="o-flag" :label="$line['observation']->career?->code.': '.$line['observation']->kind->label()" class="mt-1" data-testid="observation-badge" />
        @endif
        {{-- Debajo de 1500 px la columna «Para revisar» se va bajo la materia para que «Revisión» quede a la vista; ahí solo
             lleva los choques, porque la fila ya dice lo que falta (docente, salón, horario y espacio). --}}
        <div class="mt-1.5 min-[1500px]:hidden">@include('staffing::validation.department.checks', ['errorsOnly' => true])</div>
    </td>
    <td>@include('staffing::validation.department.sessions')</td>
    <td class="text-end">
        <input type="number" min="1" inputmode="numeric" wire:model="capacities.{{ $group->id }}" wire:change="saveCapacity('{{ $group->id }}')" @disabled(! ($manageAllowed[$group->id] ?? false)) aria-label="Cupo del grupo {{ $group->code }} de {{ $subject->code }}"
            class="input input-sm w-14 px-2 text-end font-mono @error('capacities.'.$group->id) input-error @enderror" data-testid="capacity-{{ $group->code }}" @error('capacities.'.$group->id) aria-invalid="true" @enderror>
        @error('capacities.'.$group->id)
            <p class="mt-1 text-xs text-error" role="alert">{{ $message }}</p>
        @enderror
    </td>
    <td class="max-w-40 text-sm xl:max-w-48">@include('staffing::validation.department.teacher')</td>
    <td class="max-w-48 max-[1500px]:hidden">@include('staffing::validation.department.checks')</td>
    <td class="whitespace-nowrap">@include('staffing::validation.department.review-mark', ['compact' => false])</td>
</tr>
