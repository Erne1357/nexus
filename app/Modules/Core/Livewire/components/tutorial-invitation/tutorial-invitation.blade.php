{{--
    El aviso del primer ingreso (TU-06; maqueta «invitacion-modal», elegida el 7 de diciembre de 2026): un modal centrado
    en computadora y una hoja abajo en celular, con la liebre, «Conoce Nexus con un recorrido», el turno real del docente
    si lo tiene (TU-07, en el azul de la banda), los tutoriales de su perfil (cada uno con sus pasos) y, al pie, «Ahora
    no» y «Empezar la presentación». Cerrarlo cuenta como «Ahora no».
--}}
<div>
    <x-modal wire:model.live="show" box-class="max-w-[540px] p-0" class="modal-bottom sm:modal-middle" data-testid="tutorial-invitation">
        @if ($tutorials !== [])
            @php($primary = collect($tutorials)->firstWhere('primary', true) ?? $tutorials[0])
            <div class="grid gap-4 p-5 sm:p-6" role="document" aria-labelledby="tutorial-invitation-title">
                <div class="flex items-center gap-3.5">
                    <span class="grid size-13 flex-none place-items-center rounded-lg bg-accent" aria-hidden="true">
                        <span style="--hare: url('{{ Vite::asset('resources/images/liebre-512.png') }}')" class="block size-10 bg-accent-content mask-(--hare) mask-contain mask-center mask-no-repeat"></span>
                    </span>
                    <h2 id="tutorial-invitation-title" class="text-xl font-bold leading-tight">Conoce Nexus con un recorrido</h2>
                </div>
                <p class="text-[15px] text-neutral">Te mostramos las pantallas reales, paso a paso. Nada de lo que hagas en un recorrido se guarda.</p>

                @if ($turn)
                    <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2.5 rounded-box bg-band px-3.5 py-3 text-band-content" data-testid="tutorial-invitation-turn">
                        <x-icon name="o-calendar-days" class="row-span-2 mt-0.5 h-5 w-5 text-band-muted" aria-hidden="true" />
                        <p class="font-bold">Tu turno en la orden de selección: {{ $turn['value'] }}</p>
                        <p class="text-[13px] text-band-content/85">Recorre antes «{{ $turn['tutorial'] }}» para llegar sin dudas.</p>
                    </div>
                @endif

                <ul class="grid gap-2.5">
                    @foreach ($tutorials as $tutorial)
                        <li wire:key="invitation-{{ $tutorial['key'] }}">
                            <button type="button" wire:click="start('{{ $tutorial['key'] }}')" data-testid="tutorial-invitation-{{ $tutorial['key'] }}"
                                @class(['grid w-full grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 rounded-box border bg-base-100 px-3.5 py-3 text-start hover:bg-base-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary', 'border-2 border-primary' => $tutorial['primary'], 'border-base-300' => ! $tutorial['primary']])>
                                <span class="grid size-10 place-items-center rounded-lg bg-secondary text-secondary-content" aria-hidden="true"><x-icon :name="$tutorial['icon']" class="h-5 w-5" /></span>
                                <span class="min-w-0">
                                    <span class="block font-bold">{{ $tutorial['title'] }} <span class="ms-1 font-mono text-[12.5px] font-semibold whitespace-nowrap text-neutral">{{ $tutorial['steps'] }} pasos</span></span>
                                    <span class="block text-sm text-neutral">{{ $tutorial['summary'] }}</span>
                                </span>
                                <x-icon name="o-arrow-right" class="h-5 w-5 text-neutral" aria-hidden="true" />
                            </button>
                        </li>
                    @endforeach
                </ul>

                <p class="flex items-center gap-2 text-[13px] text-neutral"><x-icon name="o-question-mark-circle" class="h-4 w-4 flex-none" aria-hidden="true" />Los encuentras después en el botón «¿Cómo funciona?» de cada pantalla.</p>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end">
                    <x-button label="Ahora no" class="btn-ghost max-sm:h-11" wire:click="dismiss" spinner="dismiss" data-testid="tutorial-invitation-dismiss" />
                    <x-button :label="$primary['primary'] ? 'Empezar la presentación' : 'Empezar'" icon="o-play" class="btn-primary max-sm:h-11" wire:click="start('{{ $primary['key'] }}')" data-testid="tutorial-invitation-start" />
                </div>
            </div>
        @endif
    </x-modal>
</div>
