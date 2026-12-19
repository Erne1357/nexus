{{--
    «Unidad de adscripción» de la ficha (CO-13): una línea por unidad con su origen y, para el admin, «Quitar» (x-modal,
    ADR-0023) y el selector para agregar otra. De aquí sale a quién nombra la jefa de cada unidad en «Personal».
--}}
<section aria-labelledby="memberships-title" class="rounded-box border border-base-300 bg-base-100 p-4" data-testid="memberships">
    <h2 id="memberships-title" class="mb-1 text-[11.5px] font-medium uppercase tracking-[0.09em] text-secondary-muted">Unidad de adscripción</h2>
    <p class="mb-3 text-sm text-neutral">Dónde trabaja. La jefa de esa unidad puede nombrarla personal de área.</p>

    @if ($memberships->isEmpty())
        <p class="text-sm text-neutral" data-testid="memberships-empty">Sin unidad de adscripción.</p>
    @else
        <ul class="divide-y divide-base-300 text-sm" data-testid="memberships-list">
            @foreach ($memberships as $membership)
                <li wire:key="membership-{{ $membership->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-testid="membership-row">
                    <span class="min-w-0 flex-1 font-medium">{{ $membership->orgUnit->name }}</span>
                    <x-core::status-badge :tone="$membership->source === \App\Modules\Core\Enums\MembershipSource::Sii ? 'info' : 'neutral'" :label="$membership->source->label()" />
                    @if ($mayManage)
                        <x-button label="Quitar" icon="o-x-mark" class="btn-ghost btn-sm max-md:h-11" wire:click="confirmRemove('{{ $membership->id }}')" spinner="confirmRemove('{{ $membership->id }}')" aria-label="Quitar la adscripción a {{ $membership->orgUnit->name }}" />
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($mayManage)
        <form wire:submit="add" class="mt-3 flex flex-wrap items-end gap-2" data-testid="membership-add">
            <div class="min-w-0 flex-1">
                <x-select label="Agregar unidad" name="unitId" wire:model="unitId" :options="$unitOptions" placeholder="Elige" data-testid="membership-unit" />
            </div>
            <x-button label="Agregar" type="submit" icon="o-plus" class="btn-outline max-md:h-11" spinner="add" data-testid="membership-add-submit" />
        </form>

        <x-modal wire:model="showRemove" title="Quitar adscripción" box-class="max-w-lg" separator>
            @if ($removing)
                <p>¿Quitar la adscripción a <b>{{ $removing->orgUnit->name }}</b>? Sus nombramientos no cambian; la jefa de esa unidad ya no podrá nombrarla. Queda en la bitácora.</p>
            @endif

            <x-slot:actions>
                <x-button label="Cancelar" @click="$wire.showRemove = false" class="max-md:h-11" />
                <x-button label="Quitar" icon="o-x-mark" class="btn-error max-md:h-11" wire:click="remove" spinner="remove" data-testid="membership-remove-confirm" />
            </x-slot:actions>
        </x-modal>
    @endif
</section>
