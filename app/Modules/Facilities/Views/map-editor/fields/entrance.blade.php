{{-- Campos de la pestaña Entradas: el edificio (se elige en un alta; después es de solo lectura) y el nombre; la coordenada va en points. --}}
<div class="grid gap-3 sm:grid-cols-2">
    @if ($creating)
        <x-select label="Edificio" wire:model="form.building_id" :options="$buildingOptions" placeholder="Elige uno" placeholder-value="" data-testid="map-form-building" />
    @else
        <x-input label="Edificio" :value="$buildingName" readonly data-testid="map-form-building" />
    @endif
    <x-input label="Nombre" wire:model="form.name" data-testid="map-form-name" />
</div>
