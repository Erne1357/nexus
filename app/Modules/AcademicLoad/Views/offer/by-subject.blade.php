{{-- «Por materia»: la materia como encabezado fijo y un renglón por grupo con días, hora, salón y docente. --}}
<template x-if="view === 'materia'">
    <div class="max-md:-mx-4" data-testid="offer-by-subject">
        <template x-for="row in shown" :key="row.subject.c">
            <section class="mb-3.5 border-y border-base-300 bg-base-100 max-md:mb-0 md:overflow-clip md:rounded-box md:border-x" :style="color(row.subject)">
                <h2 class="sticky top-[67px] z-[2] flex items-center gap-2 bg-secondary px-4 py-2 text-base leading-tight font-bold text-secondary-content max-md:top-[59px]">
                    <span class="h-3 w-3 flex-none rounded-[3px] bg-(--c)" aria-hidden="true"></span>
                    <span class="min-w-0 [overflow-wrap:anywhere]" x-text="row.subject.n"></span>
                    <span class="ms-auto flex-none text-[13px] font-normal max-md:max-w-[40%] max-md:text-end" x-text="details(row.subject)"></span>
                </h2>
                <template x-for="group in row.groups" :key="group.k">
                    <button type="button" class="grid min-h-[50px] w-full grid-cols-[42px_minmax(0,1fr)_24px] items-center gap-x-1.5 border-t border-base-300 px-4 py-1.5 text-start transition-colors motion-reduce:transition-none md:grid-cols-[52px_minmax(0,1fr)_24px]"
                        :class="has(row.subject, group) ? 'bg-[color-mix(in_oklab,var(--c)_14%,var(--color-base-100))]' : 'hover:bg-base-200'"
                        :aria-pressed="has(row.subject, group)" @click="toggle(row.subject, group)" :data-group="`${row.subject.c} ${group.k}`">
                        <b class="font-mono text-[17px] font-semibold" x-text="group.k"></b>
                        <span class="desktop:grid desktop:grid-cols-[minmax(260px,1fr)_minmax(160px,1fr)] desktop:items-center desktop:gap-4">
                            <span class="block">
                                <template x-for="line in lines(group)" :key="line.days + line.time + line.room">
                                    <span class="flex flex-wrap gap-x-2.5 leading-tight">
                                        <span class="min-w-11 font-medium" x-text="line.days"></span>
                                        <span class="font-mono text-[15px] font-semibold tabular-nums" x-text="line.time"></span>
                                        <span x-text="line.room"></span>
                                    </span>
                                </template>
                            </span>
                            <span class="block truncate text-sm text-neutral">
                                <span class="me-2 font-medium text-warning" x-show="clashes(row.subject, group).length" x-text="`Se empalma con ${clashes(row.subject, group)[0] ?? ''}`"></span><span x-text="teacher(group)"></span>
                            </span>
                        </span>
                        <span aria-hidden="true">
                            <x-icon name="o-check" class="h-5 w-5" x-show="has(row.subject, group)" />
                            <x-icon name="o-plus" class="h-5 w-5 text-neutral" x-show="! has(row.subject, group)" />
                        </span>
                    </button>
                </template>
            </section>
        </template>
    </div>
</template>
