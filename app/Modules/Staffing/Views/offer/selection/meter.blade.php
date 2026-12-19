{{--
    La cuenta de horas de la barra del turno (SEL-05): «Tus horas frente a grupo», «N h» y «de B h, con margen de B−2 a
    B+2», la barra con la banda del margen y la marca de las horas frente a grupo (PL-01), y qué le falta o cuánto se pasa
    (en celular, al lado de la barra). En celular el rótulo no se pinta y la línea dice «Llevas 9 h de 20 h, con margen de
    18 a 22». Espera $hours, $base y $compact.
    Con plaza administrativa (PL-03; $administrative con sus horas y $cap con el tope) no hay banda: «Llevas N h, plaza
    administrativa: A h» y debajo «N+A de 42 h»; en el tope, «ya no te caben clases».
--}}
@use('App\Modules\Staffing\Rules\LoadBand')
@php
    $administrative ??= null;
    $career ??= false;
    $low = $base - LoadBand::MARGIN;
    $high = $base + LoadBand::MARGIN;
    $max = max(30, $hours + 2, $high + 2);
    $at = fn (int $value): float => round(min(max($value, 0), $max) / $max * 100, 2);
    $band = LoadBand::classify($hours, $base);
    $text = match ($band) {
        'under' => 'Te faltan de '.($low - $hours).' a '.($high - $hours).' h',
        'over' => $career ? 'Pasas tu banda por '.($hours - $high).' h: requiere oficio de conformidad' : 'Pasas tu margen por '.($hours - $high).' h: honorarios por autorizar',
        default => 'Dentro de tu margen',
    };
@endphp
@if ($administrative !== null)
    @php($withPlaza = $hours + $administrative)
    <div role="group" aria-label="Tus horas con plaza administrativa" @class(['grid gap-1', 'min-w-[13rem]' => ! $compact, 'min-w-[11rem]' => $compact, 'md:border-s md:border-base-300 md:ps-5']) data-testid="selection-meter">
        <p class="flex flex-wrap items-baseline gap-x-1.5 text-sm">
            <span>Llevas <b class="font-mono text-[15px]">{{ $hours }}</b> h,</span>
            <span class="text-neutral">plaza administrativa: <b class="font-mono text-base-content">{{ $administrative }}</b> h</span>
        </p>
        <p class="flex items-center gap-1 text-[12.5px] font-semibold text-success" data-testid="selection-meter-administrative">
            <x-icon name="o-check-circle" class="h-3.5 w-3.5" aria-hidden="true" /><span><span class="font-mono">{{ $withPlaza }}</span> de <span class="font-mono">{{ $cap }}</span> h{{ $withPlaza >= $cap ? ', ya no te caben clases' : '' }}</span>
        </p>
    </div>
@else
<div role="group" aria-label="Tus horas frente a grupo" @class(['grid gap-1.5 md:border-s md:border-base-300 md:ps-5 max-md:min-w-0 max-md:flex-1 max-md:gap-1', 'min-w-[18rem]' => ! $compact, 'min-w-[16rem]' => $compact]) data-testid="selection-meter">
    {{-- En celular el rótulo no se pinta (el grupo lo lleva en aria-label), para que la barra pegada no crezca; la cifra lleva «Llevas». --}}
    <p class="text-[11.5px] font-medium uppercase leading-tight tracking-[0.09em] text-neutral max-md:hidden">Tus horas frente a grupo</p>
    <p class="flex flex-wrap items-baseline gap-x-1.5 text-sm">
        <span><span class="md:hidden">Llevas </span><b class="font-mono text-[15px] leading-tight md:text-2xl">{{ $hours }}</b> h</span>
        <span class="text-neutral">de <b class="font-mono text-base-content">{{ $base }}</b> h, con margen de {{ $low }} a {{ $high }}</span>
    </p>
    <div class="grid gap-1.5 max-md:flex max-md:items-center max-md:gap-3">
        <div class="relative my-1 h-2 w-full max-w-64 rounded-full border border-base-300 bg-base-200 max-md:my-0 max-md:min-w-16 max-md:flex-1" aria-hidden="true">
            <span class="absolute -inset-y-1 rounded-[4px] border border-success/55 bg-success/15" style="left: {{ $at($low) }}%; width: {{ $at($high) - $at($low) }}%"></span>
            <span class="absolute inset-y-0 start-0 rounded-full bg-primary" style="width: {{ $at($hours) }}%"></span>
            <span class="absolute -inset-y-1.5 w-0.5 -translate-x-1/2 bg-success" style="left: {{ $at($base) }}%"></span>
        </div>
        <p @class(['flex items-center gap-1 text-[13px] font-semibold', 'text-success' => $band === 'within', 'text-warning' => $band !== 'within'])>
            <x-icon :name="$band === 'within' ? 'o-check-circle' : 'o-exclamation-triangle'" class="h-3.5 w-3.5 flex-none" aria-hidden="true" />{{ $text }}
        </p>
    </div>
</div>
@endif
