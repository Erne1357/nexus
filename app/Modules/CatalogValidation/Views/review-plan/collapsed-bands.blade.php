{{--
    Las especialidades plegadas del plan, bajo la retícula (maqueta A): un renglón por especialidad con su nombre y cuántas
    materias tiene; tocarlo la despliega. «Desplegar todas» las abre juntas. Sin ninguna plegada no pinta nada.
--}}
@if ($collapsed !== [])
    <div class="rounded-box border border-base-300 bg-base-100" data-testid="collapsed-bands">
        <div class="flex items-center justify-between gap-3 px-3 py-2">
            <p class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Especialidades plegadas <span class="font-mono tracking-normal text-base-content">{{ count($collapsed) }}</span></p>
            <x-button label="Desplegar todas" icon="o-chevron-double-down" class="btn-ghost btn-sm" wire:click="expandAll" data-testid="expand-all" />
        </div>
        @include('catalog-validation::review-plan.band-toggle', ['bands' => $collapsed, 'open' => false])
    </div>
@endif
