{{--
    Filtro segmentado de las pantallas de Staffing, con el mismo marcado que «Todos · Sin docente · Con docente» de la
    asignación (assign/state-filter): un `join` de botones de 40 px (44 en celular), cada uno con su cifra en Mono y
    `aria-pressed`, el elegido en primary. Si no cabe, se desplaza de lado dentro de su caja, nunca la página.
    Espera $label (nombre del grupo), $property (la propiedad que fija), $options (valor => texto), $current, $counts
    (valor => cifra) y $testid (prefijo: `<testid>-<valor>`, o `<testid>-todas` para el valor vacío). Con $stack, en celular
    los botones van sueltos en dos columnas a todo lo ancho (el primero, si son nones, a lo ancho), para que se vean
    todos sin desplazar.
--}}
<div class="relative min-w-0 max-w-full overflow-x-auto overscroll-x-contain">
    <div role="group" aria-label="{{ $label }}" @class(['join' => ! ($stack ?? false), 'md:join max-md:grid max-md:w-full max-md:grid-cols-2 max-md:gap-1' => $stack ?? false]) data-testid="{{ $testid }}">
        @foreach ($options as $value => $optionLabel)
            <button type="button" wire:click="$set('{{ $property }}', '{{ $value }}')" aria-pressed="{{ $current === (string) $value ? 'true' : 'false' }}" data-testid="{{ $testid }}-{{ $value === '' ? 'todas' : $value }}"
                @class(['btn join-item flex-none flex-nowrap gap-1.5 whitespace-nowrap px-3 max-md:h-11', 'btn-primary' => $current === (string) $value, 'max-md:col-span-2' => ($stack ?? false) && $loop->first && count($options) % 2 === 1])>{{ $optionLabel }} <span class="font-mono text-sm tabular-nums opacity-85">{{ $counts[$value] }}</span></button>
        @endforeach
    </div>
</div>
