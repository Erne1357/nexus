{{--
    Una fila de la tabla compacta de «Validar la carga» del departamento (tarea 1.94, 1.121 y 1.225; maqueta `jpd-a`), con las
    mismas piezas que la tarjeta (`row-card`), en dos líneas: clave y letra con la carrera y el semestre (el campus solo si el
    departamento tiene grupos en más de uno), y la materia con su tipo de espacio como icono; horario con salón y docente
    (en una línea si el contenedor es ancho, apilados si no); cupo de solo lectura (se cambia en el cajón); y «Revisión»: lo
    que falta o el choque, una sola vez (LV-02), junto a la única acción de la fila. Sin faltantes no se pinta nada. LV-01: con
    docente, el relleno lila y el riel de 4 px (en la primera celda, porque el riel en `tr` no se pinta con las celdas
    contiguas); un choque duro pinta el riel en `error`. La clase `tr[data-row]` y `data-row-enter` son del Alpine
    `catalogReviewList` (J, K, Espacio, R y Enter). `$line` es una fila de DepartmentLoadReview::rows(); `$stamp` y
    `$multiCampus` vienen de la página.
--}}
@php($group = $line['row']->group)
@php($subject = $line['subject']->subject)
@php($mark = $line['mark'])
@php($pending = $mark === null)
@php($assigned = $line['row']->hasTeacher())
@php($missing = array_values(array_filter($line['checks'], fn (array $check): bool => $check['tone'] === 'warning' && $check['label'] !== 'Espacio sin marcar')))
@php($clashes = array_values(array_filter($line['checks'], fn (array $check): bool => $check['tone'] === 'error')))
<tr wire:key="row-{{ $group->id }}" data-row="{{ $group->id }}" data-group="{{ $group->id }}" @if ($pending) data-pending @endif @if ($assigned) data-assigned @endif tabindex="-1" aria-label="{{ $subject->code }} · {{ $group->code }}"
    x-bind:class="isSelected('{{ $group->id }}') && 'bg-primary/10!'"
    @class(['border-base-300 outline-primary focus-visible:outline-2 focus-visible:-outline-offset-2', \App\Modules\Core\Support\AssignedSurface::FILL => $assigned])>
    <td @class(['w-1', \App\Modules\Core\Support\AssignedSurface::RAIL => $assigned && $line['row']->conflicts === [], 'shadow-[inset_4px_0_0_var(--color-error)]' => $line['row']->conflicts !== []])>
        @if ($pending)
            <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir el grupo {{ $group->code }} de {{ $subject->code }}" data-testid="select-{{ $group->code }}" x-bind:checked="isSelected('{{ $group->id }}')" x-on:change="toggle('{{ $group->id }}')">
        @endif
    </td>
    <td>
        <x-core::group-ref :subject-code="$subject->code" :group-code="$group->code" :career="$group->ownerCareer?->code" :career-name="$group->ownerCareer?->name"
            :semester="$group->semester" :campus="$multiCampus ? $group->campus : null" :assigned="$assigned"
            :click="'$dispatchTo(\'staffing::components.current-load-drawer\', \'open-load-group\', { id: \''.$group->id.'\', reviewing: true })'"
            :key-attributes="['data-row-enter' => true, 'aria-label' => 'Editar el grupo '.$group->code.' de '.$subject->code, 'data-testid' => 'open-group']" />
        <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 font-semibold leading-snug">
            <x-core::subject-link :id="$subject->id" :name="$subject->name" />
            @include('staffing::validation.department.space', ['inline' => true])
            @if ($line['observation'])
                <x-core::status-badge tone="warning" icon="o-flag" :label="$line['observation']->career?->code.': '.$line['observation']->kind->label()" data-testid="observation-badge" />
            @endif
        </div>
        @include('staffing::validation.department.changed')
    </td>
    <td class="@container">
        <div class="flex flex-col gap-1 text-sm @min-[280px]:flex-row @min-[280px]:flex-wrap @min-[280px]:items-center @min-[280px]:gap-x-4">
            @include('staffing::validation.department.sessions', ['quiet' => true])
            <span class="min-w-0">@include('staffing::validation.department.teacher', ['quiet' => true])</span>
        </div>
    </td>
    <td class="whitespace-nowrap text-end">
        <span class="inline-flex items-center gap-1 font-mono text-sm font-semibold tabular-nums text-neutral" data-testid="capacity-{{ $group->code }}" title="Cupo"><x-icon name="o-users" class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Cupo </span>{{ $group->capacity }}</span>
    </td>
    <td>
        <div class="flex flex-wrap items-center justify-end gap-x-2 gap-y-1.5">
            @if ($missing !== [] || $clashes !== [])
                <div class="flex flex-wrap items-center gap-1.5" data-testid="group-checks">
                    @foreach ($missing as $check)
                        <x-core::missing-chip :label="$check['label']" :data-testid="$check['label'] === 'Sin docente' ? 'no-teacher' : null" />
                    @endforeach
                    @foreach ($clashes as $check)
                        <x-core::conflict-chip :label="'Choque · '.$check['rule']" :message="$check['message']" />
                    @endforeach
                </div>
            @endif
            @include('staffing::validation.department.review-mark', ['compact' => false])
        </div>
    </td>
</tr>
