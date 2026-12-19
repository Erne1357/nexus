{{--
    La etiqueta de una carrera (DESIGN.md, «Lenguaje de la carga»): su clave en Mono 600 en una caja de 20 px, con el
    nombre en `title` y para lectores de pantalla. La misma en toda la carga (antes había tres: la insignia neutra de
    Asignación, el texto «Sem. · carrera» y la de Paralelos). `accepted` es solo de Paralelos: con `true` lleva la palomita
    y el tinte `success` (su parte del departamento ya se aceptó), con `false` el filete de pendiente; sin él (null), el
    fondo neutro de la etiqueta. Sin clave no pinta nada.
    <x-core::career-tag :code="$career->code" :name="$career->name" />
--}}@props(['code' => null, 'name' => null, 'accepted' => null])
@if ($code !== null && $code !== '')
    @if ($accepted === null)
        <abbr {{ $attributes->class('inline-flex h-5 shrink-0 items-center rounded bg-neutral/15 px-1.5 font-mono text-[11.5px] font-semibold leading-none tracking-[0.02em] text-base-content no-underline') }} @if ($name) title="{{ $name }}" @endif>{{ $code }}@if ($name)<span class="sr-only"> ({{ $name }})</span>@endif</abbr>
    @else
        <abbr title="{{ $name }}{{ $accepted ? ' · parte aceptada' : ' · parte pendiente' }}"
            {{ $attributes->class([
                'inline-flex h-5 shrink-0 items-center gap-0.5 rounded border px-1.5 font-mono text-[11.5px] font-semibold leading-none tracking-[0.02em] no-underline',
                'border-success/45 bg-success/10 text-success' => $accepted,
                'border-base-content/25 bg-base-100 text-base-content' => ! $accepted,
            ]) }}>@if ($accepted)<x-icon name="o-check" class="h-3 w-3" aria-hidden="true" />@endif{{ $code }}<span class="sr-only"> ({{ $accepted ? 'parte aceptada' : 'parte pendiente' }})</span></abbr>
    @endif
@endif
