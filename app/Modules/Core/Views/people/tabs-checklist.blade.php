{{--
    Las casillas de las pestañas del personal de área (CO-14): una por pestaña de la unidad, con su icono, su nombre y lo
    que hace; la que quien edita no puede dar ni quitar queda deshabilitada con su motivo, y «Personal» siempre (nunca se
    reparte, CO-02). Espera $options (UnitTabRules::options()), $model (la propiedad de Livewire con las claves marcadas)
    y $checked (esas claves).
--}}
<ul class="divide-y divide-base-300 overflow-hidden rounded-box border border-base-300" data-testid="tabs-checklist">
    @foreach ($options as $option)
        @php($tab = $option['tab'])
        @php($isChecked = in_array($tab->key, $checked, true))
        <li wire:key="tab-{{ $tab->key }}">
            <label @class(['flex items-start gap-3 px-4 py-3', 'cursor-pointer hover:bg-base-200' => $option['reason'] === null, 'bg-base-200/60' => $isChecked && $option['reason'] === null, 'cursor-not-allowed text-neutral' => $option['reason'] !== null]) data-testid="tab-option-{{ $tab->key }}">
                <input type="checkbox" class="checkbox checkbox-primary mt-0.5" value="{{ $tab->key }}" wire:model="{{ $model }}" @disabled($option['reason'] !== null) />
                <x-icon :name="$tab->icon" class="mt-0.5 h-5 w-5 shrink-0 text-neutral" aria-hidden="true" />
                <span class="min-w-0">
                    <span class="block font-semibold">{{ $tab->label }}</span>
                    <span class="block text-sm text-neutral">{{ $option['reason'] ?? $tab->description }}</span>
                </span>
            </label>
        </li>
    @endforeach
    <li>
        <div class="flex cursor-not-allowed items-start gap-3 bg-base-200/60 px-4 py-3 text-neutral" data-testid="tab-option-personal">
            <input type="checkbox" class="checkbox mt-0.5" disabled aria-label="Personal" />
            <x-icon name="o-lock-closed" class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
            <span class="min-w-0">
                <span class="block font-semibold">Personal</span>
                <span class="block text-sm">Solo la jefa de la unidad nombra y da pestañas.</span>
            </span>
        </div>
    </li>
</ul>
