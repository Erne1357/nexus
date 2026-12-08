{{--
    Lo que le falta a un grupo (LV-03; DESIGN.md, «Lenguaje de la carga»): «Sin docente», «Sin salón» o «Sin horario»,
    siempre igual en toda la carga: ficha punteada `warning` con el triángulo. El color nunca va solo: lleva el icono y el
    texto. Los atributos (un `data-testid`) pasan a la ficha.
--}}@props(['label'])
<span {{ $attributes->class('inline-flex min-h-6 shrink-0 items-center gap-1 whitespace-nowrap rounded border border-dashed border-warning bg-warning/10 px-2 py-px text-[12.5px] font-semibold leading-tight text-warning') }} data-missing><x-icon name="o-exclamation-triangle" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $label }}</span>
