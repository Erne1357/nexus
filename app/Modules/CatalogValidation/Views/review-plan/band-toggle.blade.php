{{--
    Los botones que pliegan y despliegan las especialidades de la retícula (catalog-validation::pages.review-plan). `$bands`
    son especialidades con `id`, `name`, `is_active` y `subjects`, y `$open` dice si están desplegadas: las abiertas van como
    una tira de botones «Plegar» sobre la retícula y las plegadas, como renglones bajo ella (collapsed-bands). Sin
    especialidades que mostrar no pinta nada.
--}}
@if ($bands !== [])
    @if ($open)
        <div class="flex flex-wrap items-center gap-1.5" data-testid="open-bands">
            <span class="mr-1 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Especialidades abiertas</span>
            @foreach ($bands as $band)
                <button type="button" wire:key="open-band-{{ $band['id'] }}" wire:click="toggleBand('{{ $band['id'] }}')" data-open-band="{{ $band['id'] }}" aria-expanded="true"
                    class="inline-flex h-7 items-center gap-1.5 rounded-field border border-base-300 bg-base-100 px-2 text-[12.5px] hover:border-neutral">
                    <x-icon name="o-chevron-down" class="h-3.5 w-3.5" aria-hidden="true" />{{ $band['name'] }}
                    <span class="font-mono text-neutral">{{ $band['subjects'] }}</span>
                    <span class="sr-only">Plegar</span>
                </button>
            @endforeach
        </div>
    @else
        @foreach ($bands as $band)
            <button type="button" wire:key="collapsed-band-{{ $band['id'] }}" wire:click="toggleBand('{{ $band['id'] }}')" data-collapsed-band="{{ $band['id'] }}" aria-expanded="false"
                class="flex w-full items-baseline gap-x-2 border-t border-dashed border-neutral/40 px-3 py-2 text-left hover:bg-base-200">
                <x-icon name="o-chevron-right" class="h-3.5 w-3.5 shrink-0 self-center" aria-hidden="true" />
                <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Especialidad</span>
                <span class="min-w-0 flex-1 font-semibold">{{ $band['name'] }}@unless ($band['is_active']) <span class="font-normal text-neutral">· inactiva</span>@endunless</span>
                <span class="shrink-0 text-neutral"><span class="font-mono">{{ $band['subjects'] }}</span> {{ $band['subjects'] === 1 ? 'materia' : 'materias' }}</span>
            </button>
        @endforeach
    @endif
@endif
