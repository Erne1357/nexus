{{--
    Campos de la pestaña Espacios: dónde va (edificio, que ya no cambia después del alta, y piso), su tipo y, según el tipo,
    una de dos formas: con salón del catálogo (salón o laboratorio: clave, nombre opcional, tipo de salón, capacidad y
    dueño) o solo el nombre. El tipo se manda al elegirlo, para que el formulario cambie de forma. La foto va en photo y
    las esquinas en points.
--}}
<div class="grid gap-3 sm:grid-cols-2">
    @if ($creating)
        <x-select label="Edificio" wire:model="form.building_id" :options="$buildingOptions" placeholder="Elige uno" placeholder-value="" data-testid="map-form-building" />
    @else
        <x-input label="Edificio" :value="$buildingName" readonly data-testid="map-form-building" />
    @endif
    <x-select label="Piso" wire:model="form.floor" :options="$floorOptions" placeholder="Elige" placeholder-value="" data-testid="map-form-floor" />
    <x-select label="Tipo" wire:model.live="form.kind" :options="$kindOptions" placeholder="Elige uno" placeholder-value="" data-testid="map-form-kind" />
    @if ($withRoom)
        <x-input label="Clave del salón" wire:model="form.room_code" data-testid="map-form-room-code" />
        <x-input label="Nombre" wire:model="form.name" hint="Opcional." data-testid="map-form-name" />
        <x-select label="Tipo de salón" wire:model="form.room_type" :options="$roomTypeOptions" placeholder="Elige uno" placeholder-value="" data-testid="map-form-room-type" />
        <x-input label="Capacidad" wire:model="form.capacity" inputmode="numeric" data-testid="map-form-capacity" />
        <x-select label="Departamento dueño" wire:model="form.department_id" :options="$ownerOptions" placeholder="Sin dueño" placeholder-value="" />
    @else
        <x-input label="Nombre" wire:model="form.name" data-testid="map-form-name" />
    @endif
    @if ($withSport)
        <x-select label="Deporte" wire:model="form.sport" :options="$sportOptions" placeholder="Sin deporte" placeholder-value="" data-testid="map-form-sport" />
    @endif
</div>
<x-textarea label="Descripción" wire:model="form.description" rows="2" />
<x-input label="Palabras de búsqueda" wire:model="form.synonyms" hint="Otros nombres con los que se busca este espacio." />
