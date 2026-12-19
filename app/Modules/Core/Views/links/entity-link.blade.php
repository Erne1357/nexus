{{--
    El enlace de entidad (EntityLink, LV-02; DESIGN.md, «Lenguaje de la carga»). Con `$href`, `<a wire:navigate>`; sin
    él, `<span>` con el mismo estilo, sin subrayado ni cambio al pasar el cursor. `data-entity` dice el tipo (para las
    pruebas y para quien lea el HTML).
--}}@php
    $tag = $href === null ? 'span' : 'a';
    $glyph = $icon ?? ($variant === 'chip' ? 'o-user' : null);
    $classes = [
        'font-mono' => $mono,
        'inline-flex items-center gap-1' => $variant === 'underline' && $glyph !== null,
        // Salón y materia: negritas; el subrayado punteado solo cuando es enlace.
        'font-semibold' => $variant === 'underline',
        'underline decoration-dotted decoration-current/55 decoration-[1.5px] underline-offset-[3px] hover:decoration-solid hover:decoration-current focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary' => $variant === 'underline' && $href !== null,
        // Docente: la ficha lila con filete e icono de persona, igual con o sin enlace.
        'inline-flex min-h-6 max-w-full items-center gap-1.5 whitespace-nowrap rounded-full border border-assigned-border/45 bg-base-100 py-px pr-2.5 pl-1.5 text-[13.5px] font-semibold text-assigned-content' => $variant === 'chip',
        'hover:border-assigned-border hover:bg-assigned focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary' => $variant === 'chip' && $href !== null,
    ];
@endphp
@if ($variant === 'chip')
<{{ $tag }} @if ($href !== null) href="{{ $href }}" wire:navigate @endif {{ $attributes->class($classes)->merge(['data-entity' => $type]) }}><x-icon :name="$glyph" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span class="min-w-0 truncate">{{ $label }}</span></{{ $tag }}>
@else
<{{ $tag }} @if ($href !== null) href="{{ $href }}" wire:navigate @endif {{ $attributes->class($classes)->merge(['data-entity' => $type]) }}>@if ($glyph !== null)<x-icon :name="$glyph" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />@endif{{ $label }}</{{ $tag }}>
@endif
