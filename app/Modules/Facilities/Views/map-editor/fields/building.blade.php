{{-- Campos de la pestaña de edificios: catálogo (clave, nombre) y atributos del mapa; la foto va aquí, las esquinas en points. --}}
<div class="grid gap-3 sm:grid-cols-2">
    <x-input label="Clave" wire:model="form.code" data-testid="map-form-code" />
    <x-input label="Nombre" wire:model="form.name" data-testid="map-form-name" />
    <x-select label="Categoría" wire:model="form.category" :options="$categories" placeholder="Elige una" placeholder-value="" />
    <x-select label="Pisos" wire:model="form.floors" :options="$floorOptions" placeholder="Elige" placeholder-value="" />
    <x-input label="Altura (m)" wire:model="form.height" inputmode="decimal" />
    <x-input label="Teléfono" wire:model="form.phone" />
</div>
<x-textarea label="Descripción" wire:model="form.description" rows="2" />
<x-input label="Palabras de búsqueda" wire:model="form.synonyms" hint="Otros nombres con los que se busca este edificio." />
<x-choices label="Departamentos" wire:model="form.departments" :options="$departmentOptions" no-result-text="Sin resultados" />

<div class="space-y-2">
    @if ($preview)
        <img src="{{ $preview }}" alt="Foto del edificio" class="max-h-40 rounded-box" />
    @endif
    <x-file label="Foto" wire:model="photo" accept="image/jpeg,image/png,image/webp" hint="jpg, png o webp de hasta 10 MB." />
    @if ($photoPath)
        <x-button label="Quitar foto" icon="o-trash" class="btn-ghost btn-sm" wire:click="removePhoto" spinner="removePhoto" />
    @endif
</div>
