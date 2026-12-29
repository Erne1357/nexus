{{--
    Los posibles horarios, en la columna de escritorio y en la hoja: el aviso y las opciones se quedan fijos arriba y solo se
    desplaza la semana con sus materias, así que la caja mide lo mismo en todas las opciones (OF-12).
--}}
<div class="flex-none px-4 pt-2.5">
    <p class="mb-2.5 flex gap-2 rounded-field bg-secondary px-3 py-2.5 text-sm leading-snug text-secondary-content">
        <x-icon name="o-information-circle" class="h-5 w-5 flex-none" aria-hidden="true" />
        <span><b>No es una inscripción y no aparta lugar.</b> Se guarda solo en este dispositivo.</span>
    </p>
    <div role="group" aria-label="Posibles horarios" class="mb-3 grid grid-cols-3 gap-1.5">
        <template x-for="(picks, index) in options" :key="index">
            <button type="button" class="btn h-12 flex-col gap-0 px-1 leading-tight" :class="option === index ? 'btn-primary' : 'bg-base-100'" :aria-pressed="option === index" @click="choose(index)" :data-option="index + 1">
                <span x-text="`Opción ${index + 1}`"></span><span class="text-[13px] font-normal" x-text="sizeOf(index)"></span>
            </button>
        </template>
    </div>
</div>
<div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-5 [scrollbar-gutter:stable] desktop:min-h-96" data-testid="offer-week">
    <template x-if="week === null">
        <div>
            <p class="py-3 text-sm text-neutral">Este horario está vacío. Toque un grupo de la oferta para agregarlo.</p>
            <button type="button" class="btn btn-primary h-11" x-show="copyable >= 0" @click="copy(copyable)" x-text="`Copiar la opción ${copyable + 1}`"></button>
        </div>
    </template>
    <template x-if="week !== null">
        <div>
            <div class="grid gap-0.5 text-[12.5px] leading-tight" :style="`grid-template-columns:44px repeat(${week.days.length},minmax(0,1fr))`">
                <span></span>
                <template x-for="day in week.days" :key="day.day"><span class="px-1 font-mono" x-text="day.name"></span></template>
                <template x-for="row in week.rows" :key="row.key">
                    <div class="contents">
                        <span class="grid content-center font-mono whitespace-nowrap tabular-nums" :class="row.low ? 'min-h-[22px] text-neutral' : 'min-h-[30px]'" x-text="row.label"></span>
                        <template x-for="cell in row.cells" :key="cell.day">
                            <span class="grid content-center overflow-hidden rounded-sm px-1" :style="cell.color ?? ''" :title="cell.title" x-text="cell.text"
                                :class="{
                                    'bg-[color-mix(in_oklab,var(--c)_82%,var(--color-base-content))] font-medium text-base-100': cell.kind === 'class',
                                    'bg-warning font-bold text-warning-content': cell.kind === 'clash',
                                    'border border-dashed border-neutral px-0! text-center text-neutral': cell.kind === 'gap',
                                }"></span>
                        </template>
                    </div>
                </template>
            </div>
            <p class="mt-2.5 text-sm text-neutral">
                <b class="block text-[15px] text-base-content" x-text="week.gapTotal"></b>
                <template x-for="gap in week.gapDays" :key="gap"><span class="me-2.5" x-text="gap"></span></template>
            </p>
        </div>
    </template>
    <ul class="mt-3">
        <template x-for="pick in picked" :key="pick.subject.c">
            <li class="grid min-h-[50px] grid-cols-[12px_minmax(0,1fr)_44px] items-center gap-2 border-b border-base-300 py-1 leading-tight" :style="color(pick.subject)">
                <span class="h-3 w-3 rounded-[3px] bg-(--c)" aria-hidden="true"></span>
                <span>
                    <span x-text="`${pick.subject.n}, grupo ${pick.group.k}`"></span>
                    <span class="block text-sm text-neutral" x-text="schedule(pick.group)"></span>
                    <span class="block text-sm text-neutral" x-text="teacher(pick.group)"></span>
                    <span class="block text-sm font-medium text-warning" x-show="clashes(pick.subject, pick.group).length" x-text="`Se empalma con ${clashes(pick.subject, pick.group).join(', ')}`"></span>
                    <span class="flex flex-wrap items-center gap-x-3 text-sm font-medium text-warning" x-show="pick.changed">Cambió su horario o su salón <button type="button" class="btn btn-ghost btn-sm max-desktop:h-11" @click="accept(pick)">Entendido</button></span>
                </span>
                <button type="button" class="btn btn-ghost h-11 w-11 p-0" :aria-label="`Quitar ${pick.subject.n}`" @click="remove(pick.subject.c)"><x-icon name="o-x-mark" class="h-5 w-5" /></button>
            </li>
        </template>
        <template x-for="lost in missing" :key="lost.code">
            <li class="grid min-h-[50px] grid-cols-[minmax(0,1fr)_44px] items-center gap-2 border-b border-base-300 py-1 leading-tight">
                <span><span x-text="`${lost.name}, grupo ${lost.k}`"></span><span class="block text-sm font-medium text-warning">Este grupo ya no está en la oferta</span></span>
                <button type="button" class="btn btn-ghost h-11 w-11 p-0" :aria-label="`Quitar ${lost.name}`" @click="remove(lost.code)"><x-icon name="o-x-mark" class="h-5 w-5" /></button>
            </li>
        </template>
    </ul>
    <p class="mt-3 text-sm text-neutral" x-show="picked.length" x-text="`${picked.length} ${picked.length === 1 ? 'materia' : 'materias'}, ${credits} ${credits === 1 ? 'crédito' : 'créditos'}`"></p>
</div>
