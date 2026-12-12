{{--
    Los botones que pliegan y despliegan las especialidades de la retícula (catalog-validation::pages.review-plan). `$bands`
    son especialidades con `id`, `name`, `is_active` y `subjects`, y `$open` dice si están desplegadas: las abiertas van como
    una tira de botones «Plegar» sobre la retícula y las plegadas, como renglones bajo ella (collapsed-bands). Con `$canEditGrid`
    cada especialidad lleva su interruptor «Activa/Inactiva» (RE8, `toggleSpecialty`): una inactiva no recibe materias nuevas
    y las que tiene se quedan. Sin especialidades que mostrar no pinta nada.
--}}
@if ($bands !== [])
    @if ($open)
        <div class="flex flex-wrap items-center gap-1.5" data-testid="open-bands">
            <span class="mr-1 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Especialidades abiertas</span>
            @foreach ($bands as $band)
                <span wire:key="open-band-{{ $band['id'] }}" class="inline-flex h-7 items-center rounded-field border border-base-300 bg-base-100 text-[12.5px] hover:border-neutral">
                    <button type="button" wire:click="toggleBand('{{ $band['id'] }}')" data-open-band="{{ $band['id'] }}" aria-expanded="true" class="inline-flex h-full items-center gap-1.5 ps-2 pe-2">
                        <x-icon name="o-chevron-down" class="h-3.5 w-3.5" aria-hidden="true" />{{ $band['name'] }}
                        <span class="font-mono text-neutral">{{ $band['subjects'] }}</span>
                        <span class="sr-only">Plegar</span>
                    </button>
                    @include('catalog-validation::review-plan.specialty-switch', ['band' => $band])
                </span>
            @endforeach
        </div>
    @else
        @foreach ($bands as $band)
            <div wire:key="collapsed-band-{{ $band['id'] }}" class="flex w-full flex-wrap items-center border-t border-dashed border-neutral/40 hover:bg-base-200 max-sm:pb-1.5">
                <button type="button" wire:click="toggleBand('{{ $band['id'] }}')" data-collapsed-band="{{ $band['id'] }}" aria-expanded="false"
                    class="flex min-w-[14rem] flex-1 items-baseline gap-x-2 px-3 py-2 text-left">
                    <x-icon name="o-chevron-right" class="h-3.5 w-3.5 shrink-0 self-center" aria-hidden="true" />
                    <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Especialidad</span>
                    <span class="min-w-0 flex-1 font-semibold">{{ $band['name'] }}@unless ($band['is_active'] || $canEditGrid) <span class="font-normal text-neutral">· inactiva</span>@endunless</span>
                    <span class="shrink-0 text-neutral"><span class="font-mono">{{ $band['subjects'] }}</span> {{ $band['subjects'] === 1 ? 'materia' : 'materias' }}</span>
                </button>
                @include('catalog-validation::review-plan.specialty-switch', ['band' => $band])
            </div>
        @endforeach
    @endif
@endif
