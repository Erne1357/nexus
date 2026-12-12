{{--
    La bandeja «Por colocar» de la página de un plan en la revisión (maqueta A): una ficha por materia que espera semestre,
    con su nombre, la clave del SII y, si la hay, la de Nexus, horas de teoría, de práctica y créditos, su departamento y el
    semestre que sugirió la migración. Con el tinte de advertencia de «Por validar». Desde 1024 px va a la izquierda de la
    retícula, con su lista desplazable; debajo, arriba de ella.

    Con permiso de corregir (el jefe de Servicios Escolares, con la revisión sin validar) cada ficha es un botón que abre el
    x-modal «Agregar a la retícula» (D19: el semestre, de 1 a los que se ofrecen), y lleva «No es de este plan», que abre
    otro x-modal para confirmar (CV24). Sin permiso, solo se lee.
--}}
<div>
    @if ($pendings === [])
        {{-- Sin pendientes la bandeja es una línea: la retícula de 9 semestres cabe a lo ancho en un escritorio (1.170). --}}
        <aside aria-labelledby="review-plan-tray-title" data-testid="review-plan-tray"
            class="inline-flex min-w-0 max-w-full items-center gap-2.5 self-start rounded-box border border-warning/40 bg-warning/8 px-3.5 py-1.5">
            <h2 id="review-plan-tray-title" class="flex items-center gap-2 font-semibold text-warning">
                Por colocar
                <span class="font-mono text-sm" data-testid="tray-count">0</span>
            </h2>
            <p class="flex items-center gap-1.5 text-sm font-semibold" data-testid="tray-empty">
                <x-icon name="o-check-circle" class="h-4 w-4 text-success" aria-hidden="true" />Nada por colocar
            </p>
        </aside>
    @else
    <aside aria-labelledby="review-plan-tray-title" data-testid="review-plan-tray"
        class="flex min-w-0 flex-col rounded-box border border-warning/40 bg-warning/8 lg:sticky lg:top-[calc(var(--shell-top)+1rem)] lg:max-h-[calc(100dvh-var(--shell-top)-2rem)] lg:w-60 lg:shrink-0">
        <h2 id="review-plan-tray-title" class="flex items-center justify-between gap-2 px-3.5 pt-3 pb-2 font-semibold text-warning">
            Por colocar
            <span class="font-mono text-sm" data-testid="tray-count">{{ count($pendings) }}</span>
        </h2>

            <ul class="flex min-h-0 gap-1.5 overflow-x-auto px-2.5 pb-2.5 lg:flex-col lg:overflow-x-visible lg:overflow-y-auto" data-testid="tray-chips">
                @foreach ($pendings as $pending)
                    <li wire:key="pending-{{ $pending['id'] }}" data-pending="{{ $pending['secondary'] ?? $pending['primary'] }}"
                        @class([
                            'flex w-52 shrink-0 flex-col rounded-field border border-dashed border-warning/60 bg-base-100 text-left lg:w-auto',
                            'border-solid border-primary ring-2 ring-primary/30' => $picked !== null && $picked['id'] === $pending['id'],
                        ])>
                        @php
                            $summary = $pending['name'].', '.$pending['primary'];
                        @endphp
                        @if ($canEdit)
                            <button type="button" wire:click="pick('{{ $pending['id'] }}')" aria-haspopup="dialog" aria-label="Colocar {{ $summary }}" data-testid="tray-pick"
                                class="flex cursor-pointer flex-col gap-0.5 rounded-field px-2.5 pt-2 pb-1 text-left hover:bg-warning/10 max-md:min-h-11">
                                @include('catalog-validation::review-plan-tray.chip', ['pending' => $pending])
                            </button>
                            <button type="button" wire:click="askDiscard('{{ $pending['id'] }}')" aria-haspopup="dialog" data-testid="tray-discard"
                                class="mx-2.5 mb-2 cursor-pointer self-start text-xs text-neutral underline decoration-dotted underline-offset-2 hover:text-error max-md:min-h-9">No es de este plan<span class="sr-only">: {{ $summary }}</span></button>
                        @else
                            <div class="flex flex-col gap-0.5 px-2.5 py-2">
                                @include('catalog-validation::review-plan-tray.chip', ['pending' => $pending])
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
    </aside>
    @endif

    @if ($canEdit)
        <x-modal wire:model="showPlace" title="Agregar a la retícula" box-class="max-w-md" separator data-testid="place-modal">
            @if ($picked !== null)
                <form wire:submit="place" id="place-form" class="space-y-4 text-sm">
                    @error('pending')
                        <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft text-sm" :title="$message" data-testid="place-error" />
                    @enderror
                    <div>
                        <p class="text-lg font-bold leading-tight">{{ $picked['name'] }}</p>
                        <p class="font-mono text-neutral">{{ $picked['primary'] }}@if ($picked['secondary'] !== null) · {{ $picked['secondary'] }}@endif · {{ $picked['theory_hours'] }}-{{ $picked['practice_hours'] }}-{{ $picked['credits'] }}</p>
                    </div>
                    <x-select label="Semestre" wire:model="semester" :options="$semesterOptions" placeholder="Elige el semestre" placeholder-value="" data-testid="place-semester"
                        :hint="$picked['suggested_semester'] !== null ? 'Sugerido: '.$picked['suggested_semester'].($picked['suggested_semester'] > $offeredSemesters ? ' (aún no se ofrece en esta retícula)' : '') : null" />
                </form>
            @endif

            <x-slot:actions>
                <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
                    <x-button label="Cancelar" class="max-sm:h-11" wire:click="cancelPlace" />
                    <x-button label="Agregar a la retícula" icon="o-plus" type="submit" form="place-form" class="btn-primary max-sm:h-11" spinner="place" data-testid="confirm-place" />
                </div>
            </x-slot:actions>
        </x-modal>

        <x-modal wire:model="showDiscard" title="No es de este plan" box-class="max-w-md" separator data-testid="discard-modal">
            @if ($picked !== null)
                <div class="space-y-3 text-sm">
                    @error('pending')
                        <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft text-sm" :title="$message" data-testid="discard-error" />
                    @enderror
                    <p><strong>{{ $picked['name'] }}</strong> <span class="font-mono text-neutral">{{ $picked['primary'] }}</span></p>
                    <p>Se quita de «Por colocar» de {{ $planCode }}; la materia sigue en el catálogo.</p>
                    <p class="text-neutral">Queda en la bitácora con quién la descartó.</p>
                </div>
            @endif

            <x-slot:actions>
                <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
                    <x-button label="Cancelar" class="max-sm:h-11" wire:click="cancelDiscard" />
                    <x-button label="No es de este plan" icon="o-x-mark" class="btn-error max-sm:h-11" wire:click="discard" spinner="discard" data-testid="confirm-discard" />
                </div>
            </x-slot:actions>
        </x-modal>
    @endif
</div>
