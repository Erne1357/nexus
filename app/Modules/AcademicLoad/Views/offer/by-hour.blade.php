{{-- «Por hora»: un renglón por hora de inicio y una columna por materia. Con muchas materias se desplaza de lado en su caja. --}}
<template x-if="view === 'hora' && shown.length > 0">
    <div class="relative overflow-x-auto pb-2 max-md:-mx-4 max-md:px-3" tabindex="0" role="region" aria-label="Grupos por hora" data-testid="offer-by-hour">
        <table class="w-full table-fixed border-separate border-spacing-[3px]" :style="`min-width:${46 + shown.length * 56}px`">
            <thead>
                <tr>
                    <th scope="col" class="sticky left-0 z-[1] w-[46px] bg-base-200 text-start align-bottom text-[12.5px] font-medium">Hora</th>
                    <template x-for="row in shown" :key="row.subject.c">
                        <th scope="col" class="px-0.5 pb-0.5 text-start align-bottom text-[12.5px] leading-[1.12] font-medium [overflow-wrap:anywhere] hyphens-auto min-[1400px]:text-sm" :style="color(row.subject)" :title="row.subject.n">
                            <span class="max-desktop:sr-only" x-text="row.subject.n"></span>
                            <span class="desktop:hidden" aria-hidden="true" x-text="short(row.subject)"></span>
                            <span class="mt-1 block h-1 rounded-full bg-(--c)" aria-hidden="true"></span>
                        </th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <template x-for="line in grid(shown)" :key="line.hour">
                    <tr>
                        <th scope="row" class="sticky left-0 z-[1] bg-base-200 text-start font-mono text-[13px] font-semibold tabular-nums" x-text="line.label"></th>
                        <template x-for="cell in line.cells" :key="cell.subject.c">
                            <td class="h-[46px] rounded-field bg-base-300/35 p-0 align-top" :style="color(cell.subject)">
                                <template x-for="group in cell.groups" :key="group.k">
                                    <button type="button" class="mt-[3px] grid min-h-[46px] w-full content-center rounded-field border px-1 py-0.5 text-start leading-[1.15] transition-colors first-of-type:mt-0 motion-reduce:transition-none desktop:px-2.5"
                                        :class="has(cell.subject, group) ? 'border-transparent bg-[color-mix(in_oklab,var(--c)_82%,var(--color-base-content))] text-base-100'
                                            : (clashes(cell.subject, group).length ? 'border-dashed border-base-content/25 bg-base-200 text-neutral' : 'border-[color-mix(in_oklab,var(--c)_45%,var(--color-base-300))] bg-[color-mix(in_oklab,var(--c)_13%,var(--color-base-100))]')"
                                        :aria-pressed="has(cell.subject, group)" :aria-label="`${cell.subject.n}, grupo ${group.k}, ${schedule(group)}${! has(cell.subject, group) && clashes(cell.subject, group).length ? `, se empalma con ${clashes(cell.subject, group).join(', ')}` : ''}`"
                                        @click="toggle(cell.subject, group)" :data-group="`${cell.subject.c} ${group.k}`">
                                        <b class="font-mono text-[15px] font-semibold" x-text="group.k"></b>
                                        <span class="truncate text-[12.5px]" x-text="place(group)"></span>
                                    </button>
                                </template>
                            </td>
                        </template>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</template>
