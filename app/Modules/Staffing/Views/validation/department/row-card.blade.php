{{--
    Un grupo de «Validar la carga» del departamento como tarjeta apilada, debajo de 1024 px (tarea 1.94 y 1.121): las mismas
    piezas que la fila de la tabla (`row-desktop`). LV-01: con docente, el relleno lila y el riel de 4 px; un choque duro
    lo pinta en `error`. `$line` es una fila de DepartmentLoadReview::rows(); `$spaceAllowed`, `$manageAllowed` y `$stamp`
    vienen de la página.
--}}
@php($group = $line['row']->group)
@php($subject = $line['subject']->subject)
@php($mark = $line['mark'])
@php($pending = $mark === null)
@php($assigned = $line['row']->hasTeacher())
<li wire:key="card-{{ $group->id }}" data-group="{{ $group->id }}" @if ($assigned) data-assigned @endif x-bind:class="isSelected('{{ $group->id }}') && 'bg-primary/10!'"
    @class([
        'grid grid-cols-[2.25rem_minmax(0,1fr)] gap-x-1 py-3 pr-3',
        'pl-3' => ! $assigned && $line['row']->conflicts === [],
        'pl-4 '.\App\Modules\Core\Support\AssignedSurface::SURFACE => $assigned && $line['row']->conflicts === [],
        'pl-4 shadow-[inset_4px_0_0_var(--color-error)]' => $line['row']->conflicts !== [],
        \App\Modules\Core\Support\AssignedSurface::FILL => $assigned && $line['row']->conflicts !== [],
    ])>
    <div class="pt-0.5">
        @if ($pending)
            <label class="-m-2 flex h-11 w-11 cursor-pointer items-start justify-center pt-2">
                <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir el grupo {{ $group->code }} de {{ $subject->code }}" x-bind:checked="isSelected('{{ $group->id }}')" x-on:change="toggle('{{ $group->id }}')">
            </label>
        @endif
    </div>
    <div class="min-w-0 space-y-1.5">
        <div class="flex items-start justify-between gap-2.5">
            <x-core::group-ref :subject-code="$subject->code" :group-code="$group->code" :subject="$subject->name" :subject-id="$subject->id" :career="$group->ownerCareer?->code" :career-name="$group->ownerCareer?->name"
                :semester="$group->semester" :campus="$group->campus" :assigned="$assigned"
                :click="'$dispatchTo(\'staffing::components.current-load-drawer\', \'open-load-group\', { id: \''.$group->id.'\' })'"
                :key-attributes="['aria-label' => 'Editar el grupo '.$group->code.' de '.$subject->code]" />
            @if ($pending)
                <x-core::status-badge tone="draft" icon="o-clock" label="Por revisar" />
            @else
                <x-core::status-badge tone="success" label="Revisado" />
            @endif
        </div>
        @include('staffing::validation.department.space')
        @if ($line['observation'])
            <x-core::status-badge tone="warning" icon="o-flag" :label="$line['observation']->career?->code.': '.$line['observation']->kind->label()" />
        @endif
        @include('staffing::validation.department.sessions')
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-neutral">
            <input type="number" min="1" inputmode="numeric" wire:model="capacities.{{ $group->id }}" wire:change="saveCapacity('{{ $group->id }}')" @disabled(! ($manageAllowed[$group->id] ?? false)) aria-label="Cupo del grupo {{ $group->code }} de {{ $subject->code }}"
                class="input input-sm w-16 px-2 text-end font-mono max-md:h-11 @error('capacities.'.$group->id) input-error @enderror" data-testid="card-capacity-{{ $group->code }}" @error('capacities.'.$group->id) aria-invalid="true" @enderror>
            <span>lugares</span>
            @include('staffing::validation.department.teacher')
        </div>
        @error('capacities.'.$group->id)
            <p class="text-xs text-error" role="alert">{{ $message }}</p>
        @enderror
        @include('staffing::validation.department.checks', ['errorsOnly' => true])
        @unless ($pending)
            <p class="text-[12.5px] text-neutral">Revisado por {{ \Illuminate\Support\Str::before((string) $mark->reviewer?->name, ' ') }} · {{ $stamp($mark->reviewed_at) }}</p>
        @endunless
        <div class="-ms-1 flex flex-wrap items-center gap-1 pt-1">
            @include('staffing::validation.department.review-mark', ['compact' => true])
            <button type="button" class="btn btn-ghost btn-sm max-md:h-11" wire:click="$dispatchTo('staffing::components.current-load-drawer', 'open-load-group', { id: '{{ $group->id }}' })" aria-label="Editar el grupo {{ $group->code }} de {{ $subject->code }}">Editar</button>
        </div>
    </div>
</li>
