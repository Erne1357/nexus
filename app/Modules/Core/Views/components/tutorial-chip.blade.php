{{--
    «¿Cómo funciona?» junto al título de una pantalla con tutorial (TU-08; maqueta «chip junto al título», elegida el 7
    de diciembre de 2026): abre la misma pantalla en modo tutorial. Una liga normal (no wire:navigate) para que el
    recorrido arranque con la página completa. Espera `href` (Tutorial::url()).
--}}
@props(['href'])

<a href="{{ $href }}" {{ $attributes->class('btn btn-sm h-[30px] min-h-0 gap-1.5 border-base-300 bg-base-100 px-2.5 text-[13.5px] font-bold text-base-content hover:bg-base-200 max-md:h-9') }} data-testid="tutorial-chip">
    <x-icon name="o-question-mark-circle" class="h-4.5 w-4.5" aria-hidden="true" />¿Cómo funciona?
</a>
