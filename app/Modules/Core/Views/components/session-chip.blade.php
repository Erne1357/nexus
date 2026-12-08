{{--
    Una sesión del grupo (DESIGN.md, «Lenguaje de la carga»): «Lu–Vi 10–11 · 703» en Mono sobre gris, con el salón como
    `x-core::room-link` (enlace al mapa si se puede), «Virtual» con su icono o, en una modalidad con salones, el faltante
    «Sin salón». `conflict` (el texto del choque, «Choque de salón» o «Choque · HC-05», con el mensaje en
    `conflict-title`) agrega a la derecha `x-core::conflict-chip`. `rooms` en false (una modalidad sin salones) no
    dice nada del salón.

    <x-core::session-chip label="Lu–Vi 10–11" :room-id="$chip['roomId']" :room="$chip['room']" :virtual="$chip['virtual']" />
--}}
@props(['label', 'roomId' => null, 'room' => null, 'virtual' => false, 'rooms' => true, 'conflict' => null, 'conflictTitle' => null, 'link' => true])

<span {{ $attributes->class('inline-flex flex-wrap items-center gap-1.5') }}>
    <span class="inline-flex min-h-6 items-center gap-1.5 whitespace-nowrap rounded bg-base-content/6 px-2 py-px font-mono text-[12.5px] font-semibold">{{ $label }}@if ($virtual || ($room !== null && $room !== ''))<span class="font-normal text-neutral" aria-hidden="true"> · </span><x-core::room-link :id="$roomId" :code="$room" :virtual="$virtual" :link="$link" :empty="false" />@endif</span>
    @if (! $virtual && ($room === null || $room === '') && $rooms)
        <x-core::missing-chip label="Sin salón" />
    @endif
    @if ($conflict !== null)
        <x-core::conflict-chip :label="$conflict" :message="$conflictTitle" />
    @endif
</span>
