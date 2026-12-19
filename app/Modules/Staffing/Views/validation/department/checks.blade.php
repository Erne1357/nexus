{{--
    «Para revisar» de un grupo en «Validar la carga» del departamento, igual en la tabla y en la tarjeta: lo que falta es
    `x-core::missing-chip` (LV-03), el choque `x-core::conflict-chip` con su mensaje en `title`, y sin nada «Todo en
    orden». `$line['checks']` sale de DepartmentLoadReview. Con `$errorsOnly` (la tarjeta, donde el cuerpo ya dice lo que
    falta: «Sin docente», «Sin salón», «Sin horario» y el espacio sin marcar) solo van los choques y, si no hay ningún
    pendiente, «Todo en orden».
--}}
@php($errorsOnly ??= false)
@php($shown = $errorsOnly ? array_values(array_filter($line['checks'], fn (array $check): bool => $check['tone'] === 'error')) : $line['checks'])
@if ($shown !== [] || $line['checks'] === [])
    <div class="flex flex-wrap items-center gap-1.5" data-testid="group-checks">
        @forelse ($shown as $check)
            @if ($check['tone'] === 'error')
                <x-core::conflict-chip :label="'Choque · '.$check['rule']" :message="$check['message']" />
            @else
                <x-core::missing-chip :label="$check['label']" />
            @endif
        @empty
            <span class="inline-flex min-h-6 items-center gap-1 whitespace-nowrap text-[12.5px] font-semibold text-success"><x-icon name="o-check" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />Todo en orden</span>
        @endforelse
    </div>
@endif
