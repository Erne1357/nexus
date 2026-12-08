{{--
    El tipo de espacio de la materia con su menú para cambiarlo (SEL-17, VC-05) en «Validar la carga» del departamento,
    igual en la tabla y en la tarjeta. Sin marcar es el faltante (LV-03). `$subject` es la materia y `$spaceAllowed` lo que
    la persona puede cambiar.
--}}
<div class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-neutral">
    @if ($subject->required_space === null)
        <x-core::missing-chip label="Espacio sin marcar" />
    @else
        <span>{{ $subject->required_space->label() }}</span>
    @endif
    @if ($spaceAllowed[$subject->id] ?? false)
        <x-core::row-menu icon="o-pencil-square" label="Cambiar espacio de {{ $subject->code }}" class="[&>button]:btn-xs">
            @foreach (\App\Modules\Academic\Enums\RequiredSpace::cases() as $space)
                <x-core::row-menu-item :label="$space->label()" wire:click="setSpace('{{ $subject->id }}', '{{ $space->value }}')" />
            @endforeach
        </x-core::row-menu>
    @endif
</div>
