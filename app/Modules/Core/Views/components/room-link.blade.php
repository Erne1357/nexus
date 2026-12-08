{{--
    El salón (LV-02; DESIGN.md, «Lenguaje de la carga»): su clave en Mono con subrayado punteado, enlace al mapa del
    campus con el salón abierto (lo registra Scheduling en EntityLinks: solo si el salón está en el mapa); si no, la misma
    clave como texto. Una sesión virtual dice «Virtual» con su icono; sin salón, el faltante (`empty`, por omisión «Sin
    salón»; `:empty="false"` no pinta nada).
    <x-core::room-link :id="$session->room_id" :code="$session->room?->code" />
--}}@props(['id' => null, 'code' => null, 'url' => null, 'link' => true, 'virtual' => false, 'empty' => 'Sin salón'])
@if ($virtual)
<span {{ $attributes->class('inline-flex items-center gap-1 font-semibold') }}><x-icon name="o-computer-desktop" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />Virtual</span>
@elseif ($code !== null && $code !== '')
<x-core::entity-link type="room" :id="$id" :label="$code" :url="$url" :link="$link" mono {{ $attributes }} />
@elseif ($empty !== false && $empty !== null)
<x-core::missing-chip :label="$empty" {{ $attributes }} />
@endif
