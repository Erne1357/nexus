{{--
    El cajón del grupo (D4, «Cajón del grupo», variante A: maqueta `.impeccable/mocks/decision/horarios-tanda1-2026-12/a-cajon.html`;
    hasta 448 px y nunca más ancho que la ventana): su materia y «CLAVE · grupo»; arriba su horario, que se edita y se
    guarda de una vez, y debajo el docente de solo lectura («Lo asignan el jefe o la JPD en Asignación docente», D8), el
    departamento que imparte, la capacidad, «Campus» (M8, MS9, solo si quien lo abre puede cambiarlo, con confirmación,
    ADR-0023) y «Cupos por carrera» (scheduling::components.group-quotas, con «Guardar cupos» en su propio pie fijo).

    El horario va primero y con su pie fijo («Descartar» y «Guardar», o «Guardar y pedir préstamo»), que se queda abajo
    mientras se ve el horario: a 1280×720 se ven el horario, el salón y «Guardar» sin buscarlos.
    - «Horario»: junto al título, las horas del horario sin guardar contra las de la materia y «Otro horario», que
      agrega un renglón. Un renglón por horario con los chips de días (L M Mi J V, y Sá si el perfil lo trae; nombre
      completo y `aria-pressed`), inicio y fin en Mono, tipo (Teoría, Práctica, Virtual), el bote que lo quita y debajo
      lo que dice el renglón («Lunes a jueves de 10:00 a 11:00 · Teoría», con su salón si cada horario conserva el suyo).
    - «Cambiar un día» (plegado; desplegado en el día del bloque que abrió el cajón): un chip por día con sesión y las
      sesiones de ese día con «Cambiar solo el viernes», que pasa al cajón de la sesión (`data-drawer-switch`).
    - «Salón para todas las sesiones»: radios con los salones de RoomSuggestionQuery::forSlots() para el horario sin
      guardar, los tres mejores a la vista y «Ver N más»; los que están ocupados algún día van deshabilitados con «Ocupado
      el jueves» y quién; el de otro departamento lleva «Préstamo» y, elegido, la nota «Se pide préstamo a <dueño> para
      <días>; el dueño decide día por día». Si el grupo tiene varios salones, «Cada horario con su salón» los deja. El
      buscador encuentra otro por clave. Quien acomoda pero no asigna salón (el coordinador) lo ve de solo lectura con
      quién lo asigna.
    Quien no acomoda el grupo ve todo deshabilitado, con el motivo una vez arriba. El error del validador (HC-01, HC-02,
    con el día) queda sobre el pie.
--}}
<div>
    <x-drawer wire:model.live="show" right close-on-escape class="w-full max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="group-drawer-title" data-testid="group-drawer">
        @if ($panel)
            <div class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="group-drawer-title" class="text-xl leading-tight font-bold"><x-core::subject-link :id="$panel['subjectId']" :name="$panel['subject']" /></h2>
                        <x-core::group-ref class="mt-0.5" :subject-code="$panel['subjectCode']" :group-code="$panel['groupCode']" :career="$panel['career']" :career-name="$panel['careerName']" :semester="$panel['semester']" :assigned="$panel['teacher'] !== null" />
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar" />
                </header>

                @php($readonly = ! $schedule['canEdit'])
                <div class="flex flex-col" data-testid="group-schedule">
                    <x-scheduling::group-schedule-fields :schedule="$schedule" :panel="$panel" :rows="$rows" :room-id="$roomId" :room-search="$roomSearch" :saved="$saved" :focus-day="$focusDay" />
                    <footer class="sticky bottom-0 z-[1] flex flex-wrap items-center justify-end gap-x-2 gap-y-2 border-t border-base-300 bg-base-100 px-5 py-3.5" data-testid="group-schedule-footer">
                        <x-button label="Descartar" class="btn-ghost" wire:click="discard" :disabled="$readonly || ! $schedule['dirty']" data-testid="group-schedule-discard" />
                        <x-button :label="$schedule['loanNote'] ? 'Guardar y pedir préstamo' : 'Guardar'" icon="o-check" class="btn-primary" wire:click="save" spinner="save" :disabled="$readonly || ! $schedule['dirty']" data-testid="group-schedule-save" />
                    </footer>
                </div>

                <div class="flex flex-1 flex-col gap-5 px-5 pt-5">
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3">
                        <div>
                            <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">Imparte</dt>
                            <dd>{{ $panel['department'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">Capacidad</dt>
                            <dd class="font-mono">{{ $panel['capacity'] }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">Docente</dt>
                            {{-- LV-01: con docente, la caja lleva la superficie «asignado»; sin él, el gris de siempre con el faltante (LV-03). --}}
                            <dd @class(['mt-1 flex items-start gap-2 rounded-field border py-2 pe-3', 'border-base-300 bg-base-200 ps-3' => $panel['teacher'] === null, 'ps-4 '.\App\Modules\Core\Support\AssignedSurface::SURFACE.' '.\App\Modules\Core\Support\AssignedSurface::BORDER => $panel['teacher'] !== null]) data-testid="group-drawer-teacher" @if ($panel['teacher'] !== null) data-assigned @endif>
                                <x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="grid justify-items-start gap-1">
                                    <x-core::teacher-link :id="$panel['teacherId']" :name="$panel['teacher']" />
                                    <small class="text-neutral">Lo asignan el jefe o la JPD en Asignación docente</small>
                                </span>
                            </dd>
                        </div>
                    </dl>

                    @if ($campusOptions !== [])
                        <section class="grid gap-2" aria-labelledby="group-campus-title" data-testid="group-campus">
                            <h3 id="group-campus-title" class="text-base font-semibold">Campus</h3>
                            <p class="text-sm text-neutral">Es de {{ $currentCampus->name }}. Para cambiarlo, la carga debe estar abierta y sus sesiones sin salón.</p>
                            <div class="flex flex-wrap items-end gap-2">
                                <x-select wire:model="targetCampus" :options="$campusOptions" placeholder="Elige el campus" placeholder-value="" aria-label="Campus nuevo" class="min-w-40 flex-1" data-testid="group-campus-select" :disabled="$moveBlocked" />
                                @if ($moveBlocked)
                                    <button type="button" class="btn btn-outline max-sm:h-11" disabled aria-describedby="group-campus-blocked" data-testid="group-campus-move-disabled">Cambiar de campus</button>
                                @else
                                    <x-button class="btn-outline max-sm:h-11" wire:click="moveToCampus" spinner="moveToCampus"
                                        x-confirm="El grupo deja {{ $currentCampus->name }} con sus sesiones; el salón se asigna en el campus nuevo."
                                        data-confirm-title="¿Cambiar {{ $panel['code'] }} de campus?" data-confirm-button="Cambiar" data-confirm-tone="warning"
                                        data-testid="group-campus-move">Cambiar de campus</x-button>
                                @endif
                            </div>
                            @if ($moveReasons !== [])
                                <p id="group-campus-blocked" class="flex items-start gap-1.5 text-sm text-neutral" data-testid="group-campus-blocked"><x-icon name="o-lock-closed" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{{ implode(' ', $moveReasons) }}</p>
                            @endif
                            @error('campus')<p class="text-sm text-error" role="alert">{{ $message }}</p>@enderror
                        </section>
                    @endif

                    <livewire:scheduling::components.group-quotas :group-id="$panel['id']" :key="'quotas-'.$panel['id']" />
                </div>
            </div>
        @endif
    </x-drawer>
</div>
