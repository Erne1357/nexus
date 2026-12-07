{{--
    El paso en curso del recorrido (TU-04), igual en la guía acoplada y en la hoja del celular: «Paso 4 de 23» con su
    barra, el capítulo (solo en la guía acoplada), el título, el texto, la acción que espera (con «Hazlo por mí») y, si el paso lo pide, lo real del
    usuario (TU-07: «Tu turno real · no es ejemplo», en el azul de la banda para que nunca se lea como ejemplo) o la línea
    de cuando aún no lo tiene. Todo lo pinta Alpine (`nexusTutorial`). Espera $compact (la hoja: letra un poco menor).
--}}
<div class="flex items-center gap-3">
    <p class="text-[13px] font-semibold whitespace-nowrap text-neutral">Paso <b class="font-mono text-base-content" x-text="index + 1"></b> de <b class="font-mono text-base-content" x-text="steps.length"></b></p>
    <span class="flex min-w-0 flex-1 gap-0.5" aria-hidden="true">
        <template x-for="(item, i) in steps" :key="i">
            <i class="h-1 flex-1 rounded-full" :class="i < index ? 'bg-primary/45' : (i === index ? 'bg-primary' : 'bg-base-300')"></i>
        </template>
    </span>
</div>
<div class="grid gap-2">
    @unless ($compact)
        <p x-show="step.chapter" class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral" x-text="step.chapter"></p>
    @endunless
    <h2 @class(['font-bold leading-tight text-base-content', 'text-[17px]' => $compact, 'text-xl' => ! $compact]) x-text="step.title"></h2>
    <p @class(['leading-normal text-base-content', 'text-[15px]' => ! $compact, 'text-[14.5px]' => $compact]) x-text="body"></p>
</div>
<template x-if="step.await">
    <div>
        <div x-show="pending" class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-field bg-info/10 px-2.5 py-2 text-[14px] font-bold text-info" data-testid="tutorial-await">
            <x-icon name="o-cursor-arrow-rays" class="h-5 w-5 flex-none" aria-hidden="true" />
            <span class="min-w-0 flex-1" x-text="actionLabel"></span>
            <button type="button" class="btn btn-ghost btn-xs h-8 font-semibold text-info underline underline-offset-2 max-lg:h-9" x-on:click="doIt()">Hazlo por mí</button>
        </div>
        <p x-show="! pending" class="flex items-center gap-2 rounded-field bg-success/10 px-2.5 py-2 text-[14px] font-bold text-success">
            <x-icon name="o-check-circle" class="h-5 w-5 flex-none" aria-hidden="true" />Listo. Sigue cuando quieras.
        </p>
    </div>
</template>
<template x-if="step.real && real">
    <div>
        <template x-if="real.card">
            <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2.5 gap-y-0.5 rounded-box bg-band px-3 py-2.5 text-band-content" data-testid="tutorial-real-turn">
                <x-icon name="o-calendar-days" class="row-span-3 mt-0.5 h-5 w-5 text-band-muted" aria-hidden="true" />
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-band-muted" x-text="real.card.label"></span>
                <span class="font-bold leading-snug" x-text="real.card.value"></span>
                <span class="text-[13px] text-band-content/85">
                    <span x-text="real.card.detail"></span>
                    <template x-if="real.card.url">
                        <a :href="real.card.url" class="font-semibold text-band-content underline decoration-band-content/45 underline-offset-2" x-text="real.card.link"></a>
                    </template>
                </span>
            </div>
        </template>
        <template x-if="! real.card">
            <p class="flex items-center gap-2 rounded-box border border-dashed border-base-300 px-3 py-2.5 text-sm text-neutral" data-testid="tutorial-real-pending">
                <x-icon name="o-calendar-days" class="h-5 w-5 flex-none" aria-hidden="true" /><span x-text="real.pending"></span>
            </p>
        </template>
    </div>
</template>
<div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-center gap-2">
    <button type="button" class="btn whitespace-nowrap max-lg:h-11" x-on:click="previous()" x-bind:disabled="index === 0">
        <x-icon name="o-chevron-left" class="h-4 w-4" aria-hidden="true" />Anterior
    </button>
    <button type="button" x-show="! last" class="btn btn-primary whitespace-nowrap max-lg:h-11" x-on:click="next()" x-bind:disabled="pending" data-testid="tutorial-next">
        Siguiente<x-icon name="o-chevron-right" class="h-4 w-4" aria-hidden="true" />
    </button>
    <button type="button" x-show="last" class="btn btn-primary whitespace-nowrap max-lg:h-11" x-on:click="finish()" x-bind:disabled="pending" data-testid="tutorial-finish">Terminar el tutorial</button>
</div>
