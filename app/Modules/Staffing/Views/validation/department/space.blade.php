{{--
    El tipo de espacio de la materia en «Validar la carga» del departamento (SEL-17, LV-03), de solo lectura: icono y
    nombre, igual en la tabla y en la tarjeta. Sin marcar es el faltante. Cambiarlo es del cajón del grupo (1.226).
    `$subject` es la materia.
--}}
@php($inline ??= false)
<{{ $inline ? 'span' : 'div' }} @class(['items-center gap-x-1.5 gap-y-1 text-xs text-neutral', 'inline-flex' => $inline, 'flex flex-wrap' => ! $inline]) data-testid="subject-space" @if ($inline && $subject->required_space) title="{{ $subject->required_space->label() }}" @endif>
    @if ($subject->required_space === null)
        <x-core::missing-chip label="Espacio sin marcar" />
    @else
        <x-icon :name="match ($subject->required_space) {
            \App\Modules\Academic\Enums\RequiredSpace::Aula => 'o-building-office',
            \App\Modules\Academic\Enums\RequiredSpace::SalaComputo => 'o-computer-desktop',
            \App\Modules\Academic\Enums\RequiredSpace::Laboratorio => 'o-beaker',
        }" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
        <span @class(['sr-only' => $inline])>{{ $subject->required_space->label() }}</span>
    @endif
</{{ $inline ? 'span' : 'div' }}>
