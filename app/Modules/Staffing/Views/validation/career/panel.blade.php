{{--
    El panel «Tu validación» de «Validar la carga» de la coordinadora (1.227; maqueta `coord-a`), a la derecha desde 1024 px y
    arriba en el teléfono, como el de la JPD (`staffing::validation.department.panel`): el estado de la validación (la
    insignia «Validada · nombre · fecha» se parte en renglones en pantalla angosta), «41 materias · 52 grupos · 1 235 lugares»
    con espacio fino sin corte, «Tus observaciones» con «+ Falta una materia» y, fijo al pie, el botón de validar. Lo recibe de
    la página: `$board`, `$pending`, `$validatedBy` y `$changedSubjects`. VC-08 (1.228): si la carga cambió desde la validación, la insignia dice «Validada el <fecha> · cambió desde entonces», «Lo que cambió» enlaza a las materias que cambiaron y el botón es «Validar de nuevo» primario.
--}}
@php($validation = $board->validation)
@php($changed = $validation !== null && $board->changedSinceValidation())
@php($stamp = $validation?->validated_at->timezone('America/Ciudad_Juarez')->locale('es')->isoFormat('D MMM, HH:mm'))
@php($number = fn (int $value): string => number_format($value, 0, '', "\u{202F}"))
<aside class="flex min-h-0 flex-col rounded-box border border-base-300 bg-base-100 max-lg:order-first lg:sticky lg:top-4 lg:max-h-[calc(100dvh-6rem)]" aria-label="Tu validación" data-testid="validation-panel">
    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
        <div class="space-y-1.5">
            <h2 class="text-base font-bold">Tu validación</h2>
            @if ($validation)
                <p @class(['flex items-start gap-1.5 rounded-field px-2.5 py-1.5 text-sm', 'bg-success/10 text-success' => ! $changed, 'bg-warning/15 text-base-content' => $changed]) data-testid="validation-status" @if ($changed) data-changed @endif>
                    <x-icon :name="$changed ? 'o-arrow-path' : 'o-check-circle'" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0"><b class="font-semibold">Validada</b> el {{ $stamp }}@if ($changed) · <b class="font-semibold">cambió desde entonces</b>@endif<span class="block text-base-content/80">por {{ $validatedBy?->name ?? 'Sin nombre' }}</span></span>
                </p>
            @else
                <x-core::status-badge tone="neutral" label="Sin validar" data-testid="validation-status" />
            @endif
        </div>

        <p class="text-sm leading-relaxed" data-testid="validation-facts">
            <b class="font-mono tabular-nums">{{ $number(count($board->subjects)) }}</b> materias ·
            <b class="font-mono tabular-nums">{{ $number($board->groups()) }}</b> grupos ·
            <b class="font-mono tabular-nums">{{ $number($board->seats()) }}</b> lugares
        </p>

        @if ($changed)
            <section class="space-y-1" aria-label="Lo que cambió" data-testid="panel-changed">
                <h3 class="text-sm font-bold">Lo que cambió</h3>
                <ul class="-mx-2">
                    <li>
                        <button type="button" wire:click="$set('segmento', 'cambiaron')" data-testid="panel-changed-subjects" aria-label="Materias que cambiaron: {{ $changedSubjects }}. Mostrar en la lista" class="flex min-h-9 w-full items-center gap-2.5 rounded-field px-2 py-1.5 text-start text-sm hover:bg-base-200 focus-visible:outline-2 focus-visible:outline-primary max-md:min-h-11">
                            <x-icon name="o-arrow-path" class="h-5 w-5 shrink-0 text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]" aria-hidden="true" />
                            <span class="min-w-0 flex-1">Materias que cambiaron</span>
                            <span class="font-mono font-bold tabular-nums">{{ $changedSubjects }}</span>
                        </button>
                    </li>
                </ul>
                @if ($board->validationChanges['canceled_text'] !== [] || $board->validationChanges['removed_text'] !== [])
                    <ul class="space-y-0.5 text-sm text-neutral" data-testid="panel-canceled">
                        @foreach ([...$board->validationChanges['canceled_text'], ...$board->validationChanges['removed_text']] as $text)
                            <li class="flex items-start gap-1.5"><x-icon name="o-x-circle" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{{ $text }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="space-y-2" aria-label="Tus observaciones" data-testid="my-observations">
            <h3 class="flex flex-wrap items-center gap-2 text-sm font-bold">Tus observaciones <x-core::status-badge tone="neutral" icon="" :label="(string) count($board->observations)" class="font-mono" /></h3>
            <button type="button" class="btn btn-sm w-full max-md:h-11" wire:click="openMissingSubject" data-testid="missing-subject"><x-icon name="o-plus" class="h-4 w-4" aria-hidden="true" />Falta una materia</button>
            @if ($board->observations === [])
                <p class="text-sm text-neutral">Aún no observas nada.</p>
            @else
                <ul class="space-y-2">
                    @foreach ($board->observations as $observation)
                        <li class="space-y-1 rounded-field border border-base-300 p-2.5 text-sm" wire:key="obs-{{ $observation->id }}" data-observation="{{ $observation->id }}">
                            <div><b>{{ $observation->subject?->name }}</b> <span class="font-mono text-xs text-neutral">{{ $observation->subject?->code }}</span></div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <x-core::status-badge :tone="$observation->isPending() ? 'warning' : 'success'" :label="$observation->kind->label().($observation->quantity ? ' · '.$observation->quantity : '')" />
                            </div>
                            @if ($observation->note)
                                <p>{{ $observation->note }}</p>
                            @endif
                            @if ($observation->resolved_at)
                                <p class="text-xs text-neutral">Atendida por {{ $observation->resolver?->name ?? 'el departamento' }} · {{ $observation->resolved_at->timezone('America/Ciudad_Juarez')->format('d/m/Y') }}@if ($observation->resolution_note) · {{ $observation->resolution_note }}@endif</p>
                            @elseif ($observation->isPending())
                                <div class="-ms-2 flex gap-1">
                                    <button type="button" class="btn btn-ghost btn-xs max-md:h-11" wire:click="editObservation('{{ $observation->id }}')">Editar</button>
                                    <button type="button" class="btn btn-ghost btn-xs max-md:h-11" wire:click="withdraw('{{ $observation->id }}')">Retirar</button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="shrink-0 space-y-2 border-t border-base-300 p-4" data-testid="validate-card">
        @if ($changed)
            <x-button label="Validar de nuevo" icon="o-check" class="btn-primary w-full max-md:h-11" wire:click="confirmValidate" spinner="confirmValidate" data-testid="validate" />
            <p class="text-sm text-neutral" data-testid="validate-note">La validación del {{ $validation->validated_at->timezone('America/Ciudad_Juarez')->locale('es')->isoFormat('D MMM') }} sigue vigente; vuelve a validar si estás de acuerdo con lo que cambió.</p>
        @else
            <x-button :label="$validation ? 'Validar de nuevo' : 'Validar la carga'" icon="o-check" :class="$validation ? 'btn-outline w-full max-md:h-11' : 'btn-primary w-full max-md:h-11'" wire:click="confirmValidate" spinner="confirmValidate" data-testid="validate" />
            <p class="text-sm text-neutral">Validas lo que ves hoy, con {{ $pending }} {{ $pending === 1 ? 'observación pendiente' : 'observaciones pendientes' }}. Si después cambia, puedes volver a validar.</p>
        @endif
    </div>
</aside>
