{{--
    Un choque duro de un grupo o de una sesión (DESIGN.md, «Lenguaje de la carga»): ficha `error` con filete y
    `o-x-circle`, el texto corto («Choque de salón», «Choque · HC-05») y el mensaje completo en `title`. El color nunca va
    solo: lleva el icono y el texto.
--}}@props(['label', 'message' => null])
<span {{ $attributes->class('inline-flex min-h-6 shrink-0 items-center gap-1 whitespace-nowrap rounded border border-error bg-error/10 px-2 py-px text-[12.5px] font-semibold leading-tight text-error') }} @if ($message) title="{{ $message }}" @endif data-conflict><x-icon name="o-x-circle" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $label }}</span>
