{{--
    Todos los pasos del recorrido por capítulo (TU-04): los hechos con palomita, el actual resaltado; tocar uno lleva a
    él. Lo pinta Alpine (`nexusTutorial`).
--}}
<nav aria-label="Pasos del tutorial" class="grid gap-3" data-testid="tutorial-steps">
    <template x-for="group in chapters" :key="group.chapter">
        <div>
            <p class="px-2 pb-1 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral" x-text="group.chapter || 'Todos los pasos'"></p>
            <ol class="grid gap-px">
                <template x-for="item in group.steps" :key="item.n">
                    <li>
                        <button type="button" x-on:click="go(item.n - 1)" :aria-current="item.n - 1 === index ? 'step' : null"
                            class="grid min-h-9 w-full grid-cols-[1.5rem_minmax(0,1fr)] items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm hover:bg-base-200 max-lg:min-h-11"
                            :class="item.n - 1 === index ? 'bg-secondary font-bold text-base-content' : (item.n - 1 < index ? 'text-base-content' : 'text-neutral')">
                            <span class="text-center font-mono text-[12.5px] font-semibold">
                                <template x-if="item.n - 1 < index"><x-icon name="o-check" class="mx-auto h-4 w-4 text-success" aria-hidden="true" /></template>
                                <template x-if="item.n - 1 >= index"><span x-text="item.n"></span></template>
                            </span>
                            <span x-text="item.title"></span>
                        </button>
                    </li>
                </template>
            </ol>
        </div>
    </template>
</nav>
