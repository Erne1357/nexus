{{--
    El recorrido de un tutorial (TU-02 a TU-04; estilo B «Guía acoplada» con foco, decisión del usuario del 7 de diciembre
    de 2026). Sin tutorial abierto no pinta nada.

    - El foco: el filete de dos tonos alrededor del elemento del paso (claro por dentro y el primario por fuera, para que
      se distinga sobre la banda, las tarjetas o los iconos), con el número del paso y un velo suave alrededor; dentro de
      un drawer o un modal no lleva velo (ya oscurecen lo demás). Si el paso espera una acción, un anillo late.
    - En computadora (lg): la franja «Modo tutorial · datos de ejemplo · …» bajo la banda y la guía acoplada a la
      derecha con el paso en curso y la lista de pasos.
    - En celular y tableta: una hoja abajo con la franja dentro de su encabezado, compacta («Modo tutorial · ejemplo»);
      se pliega a un renglón y muestra la lista con «Pasos». La página reserva su alto (`--tut-sheet-h`) para que nada
      quede debajo, y la barra pegada del turno deja de pegarse mientras el paso señala otra cosa (`data-tutorial-free`).
--}}
<div>
    @if ($config !== [])
        <div x-data="nexusTutorial(@js($config))" class="contents" data-tutorial-root data-testid="tutorial-guide">
            <div x-ref="focus" x-cloak x-show="hasTarget" aria-hidden="true" data-testid="tutorial-focus"
                class="pointer-events-none fixed rounded-[10px] outline-2 outline-base-100 transition-[left,top,width,height] duration-300 ease-settle motion-reduce:transition-none"
                :class="[inModal ? 'z-[1000]' : 'z-[998]', veil ? 'shadow-[0_0_0_4px_var(--color-primary),0_0_0_100vmax_var(--color-tour-veil)]' : 'shadow-[0_0_0_4px_var(--color-primary)]']">
                {{-- El número del paso, arriba a la izquierda; pegado al borde de arriba de la ventana, abajo. --}}
                <span class="absolute -top-3.5 -left-3.5 grid h-6 min-w-6 place-items-center rounded-full bg-primary px-1.5 font-mono text-[12.5px] font-bold text-primary-content ring-2 ring-base-100 in-data-[edge=top]:top-auto in-data-[edge=top]:-bottom-3.5" x-text="index + 1"></span>
                <span x-show="pending" class="absolute -inset-2 rounded-[14px] border-2 border-primary opacity-0 motion-safe:animate-[nexus-tour-ring_1.6s_var(--ease-settle)_infinite]"></span>
            </div>

            {{-- Computadora: la franja y la guía acoplada. --}}
            <div x-cloak x-show="! sheet" role="status" data-testid="tutorial-strip"
                class="fixed inset-x-0 top-16.75 z-[1001] flex h-10 items-center gap-3 border-b border-base-300 bg-secondary ps-5 pe-2 text-sm text-secondary-content">
                <x-icon name="o-question-mark-circle" class="h-5 w-5 flex-none" aria-hidden="true" />
                <p class="min-w-0 flex-1 truncate"><b>Modo tutorial</b>@if ($config['example']) · datos de ejemplo @endif · {{ $config['title'] }}: {{ $config['who'] }}</p>
                <button type="button" class="btn btn-sm h-8 border-base-300 bg-base-100" x-on:click="exit()" data-testid="tutorial-exit">
                    <x-icon name="o-x-mark" class="h-4 w-4" aria-hidden="true" />Salir del tutorial
                </button>
            </div>

            <aside x-cloak x-show="! sheet" aria-label="Tutorial: {{ $config['title'] }}" data-testid="tutorial-panel"
                class="fixed end-0 top-26.75 bottom-0 z-[1001] flex w-(--tut-panel-w) flex-col border-s border-base-300 bg-base-100">
                <header class="flex items-center gap-2.5 border-b border-base-300 px-4.5 py-3">
                    <span class="grid h-8 w-8 flex-none place-items-center rounded-lg bg-primary text-primary-content" aria-hidden="true"><x-icon name="o-question-mark-circle" class="h-4.5 w-4.5" /></span>
                    <span class="min-w-0 flex-1 leading-tight">
                        <b class="block">{{ $config['title'] }}</b>
                        <small class="text-[12.5px] text-neutral">{{ count($config['steps']) }} pasos{{ $config['example'] ? ' · datos de ejemplo' : '' }}</small>
                    </span>
                </header>
                <div class="grid gap-3 border-b border-base-300 px-4.5 pt-4 pb-4.5" aria-live="polite">
                    @include('core::tutorial.step', ['compact' => false])
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2.5 pt-3 pb-6">
                    @include('core::tutorial.steps-list')
                </div>
            </aside>

            {{-- Celular y tableta: la hoja de abajo. --}}
            <section x-ref="sheet" x-cloak x-show="sheet" aria-label="Tutorial: {{ $config['title'] }}" data-testid="tutorial-sheet"
                class="fixed inset-x-0 bottom-0 z-[1001] mx-auto max-w-2xl rounded-t-2xl border border-b-0 border-base-300 bg-base-100 px-4 pt-1.5 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] shadow-[0_-10px_30px_rgb(9_45_72/0.16)]">
                <div class="flex items-center gap-1.5">
                    <button type="button" class="btn btn-ghost btn-sm -ms-2 h-10 min-w-0 flex-1 justify-start gap-2 px-2 font-normal" x-on:click="collapsed = ! collapsed; listOpen = false" :aria-expanded="(! collapsed).toString()" data-testid="tutorial-collapse">
                        <span class="min-w-0 truncate text-[13px]"><b>Modo tutorial</b>{{ $config['example'] ? ' · ejemplo' : '' }}</span>
                        <x-icon name="o-chevron-down" class="h-4 w-4 flex-none text-neutral transition-transform" x-bind:class="collapsed && 'rotate-180'" aria-hidden="true" />
                        <span class="sr-only" x-text="collapsed ? 'Mostrar el paso' : 'Plegar la guía'"></span>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm h-10 gap-1.5 px-2.5" x-show="! collapsed" x-on:click="listOpen = ! listOpen" :aria-expanded="listOpen.toString()">
                        <x-icon name="o-list-bullet" class="h-4 w-4" aria-hidden="true" />Pasos
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm h-10 gap-1 px-2.5" x-on:click="exit()" data-testid="tutorial-exit-sheet">
                        <x-icon name="o-x-mark" class="h-4 w-4" aria-hidden="true" />Salir
                    </button>
                </div>

                <div x-show="collapsed" class="flex items-center gap-2 pb-0.5">
                    <p class="min-w-0 flex-1 truncate text-sm"><b class="font-mono" x-text="(index + 1) + '/' + steps.length"></b> · <span x-text="step.title"></span></p>
                    <button type="button" x-show="! last" class="btn btn-primary btn-sm h-10" x-on:click="next()" x-bind:disabled="pending">Siguiente<x-icon name="o-chevron-right" class="h-4 w-4" aria-hidden="true" /></button>
                </div>

                <div x-show="! collapsed && listOpen" class="max-h-[55dvh] overflow-y-auto overscroll-contain pb-2">
                    @include('core::tutorial.steps-list')
                </div>

                <div x-show="! collapsed && ! listOpen" class="grid max-h-[52dvh] gap-3 overflow-y-auto overscroll-contain pt-1 pb-0.5" aria-live="polite">
                    @include('core::tutorial.step', ['compact' => true])
                </div>
            </section>
        </div>
    @endif
</div>
