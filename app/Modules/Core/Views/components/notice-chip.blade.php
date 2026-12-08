{{--
    Un aviso de un grupo que no impide cerrar la carga (DESIGN.md, «Lenguaje de la carga»; por ahora «Salones distintos»,
    HC-23): ficha punteada `info` con `o-information-circle`, del mismo tamaño que `x-core::missing-chip` y
    `x-core::conflict-chip`, para que lo que falta (`warning`), lo que choca (`error`) y lo que solo se avisa (`info`) se
    lean como una misma familia. El color nunca va solo: lleva el icono y el texto. `message` va en `title`.
    <x-core::notice-chip label="Salones distintos" message="Sus sesiones usan más de un salón" data-testid="mixed-rooms" />
--}}@props(['label', 'message' => null])
<span {{ $attributes->class('inline-flex min-h-6 shrink-0 items-center gap-1 whitespace-nowrap rounded border border-dashed border-info bg-info/10 px-2 py-px text-[12.5px] font-semibold leading-tight text-info') }} @if ($message) title="{{ $message }}" @endif data-notice><x-icon name="o-information-circle" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $label }}</span>
