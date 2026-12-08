{{--
    «Editar pestañas» de un nombramiento de personal de área (CO-14) en un x-drawer a la derecha (ADR-0023), para la
    trait EditsAssignmentTabs: el nombre y el usuario, las casillas y «Guardar». Espera $tabsDrawer (tabsDrawer()).
--}}
<x-drawer wire:model.live="showTabs" right close-on-escape class="w-full max-w-xl p-0!" role="dialog" aria-modal="true" aria-labelledby="tabs-title" data-testid="tabs-drawer">
    @if ($tabsDrawer !== null)
        @php($tabsPerson = $tabsDrawer['assignment']->user)
        <form wire:submit="saveTabs" class="flex h-dvh flex-col">
            <header class="flex items-start gap-3 border-b border-base-300 px-5 pt-5 pb-4">
                <div>
                    <h2 id="tabs-title" class="text-xl font-bold">Editar pestañas</h2>
                    <p class="text-sm text-neutral">{{ $tabsPerson->name }} · <span class="font-mono tabular-nums">{{ $tabsPerson->username }}</span></p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm btn-square ms-auto max-md:size-11" wire:click="closeTabs" aria-label="Cerrar"><x-icon name="o-x-mark" class="h-5 w-5" aria-hidden="true" /></button>
            </header>

            <div class="flex-1 space-y-3 overflow-y-auto px-5 py-4">
                @include('core::people.tabs-checklist', ['options' => $tabsDrawer['options'], 'model' => 'editTabs', 'checked' => $editTabs])

                @error('editTabs')
                    <p class="text-sm text-error" data-testid="tabs-error">{{ $message }}</p>
                @enderror
            </div>

            <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-base-300 px-5 py-3">
                <p class="me-auto text-sm text-neutral">Sin pestañas, la persona sigue nombrada pero no ve nada de la unidad.</p>
                <x-button label="Cancelar" wire:click="closeTabs" class="max-md:h-11" />
                <x-button label="Guardar" type="submit" icon="o-check" class="btn-primary max-md:h-11" spinner="saveTabs" data-testid="tabs-save" />
            </footer>
        </form>
    @endif
</x-drawer>
