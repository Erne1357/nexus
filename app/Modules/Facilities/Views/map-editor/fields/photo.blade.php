{{-- La foto del elemento, igual en cada pestaña que la lleva: la guardada o la recién elegida, el campo para cambiarla y «Quitar foto». `$photoAlt` lo da la pestaña. --}}
<div class="space-y-2">
    @if ($preview)
        <img src="{{ $preview }}" alt="{{ $photoAlt }}" class="max-h-40 rounded-box" />
    @endif
    <x-file label="Foto" wire:model="photo" accept="image/jpeg,image/png,image/webp" hint="jpg, png o webp de hasta 10 MB." />
    @if ($photoPath)
        <x-button label="Quitar foto" icon="o-trash" class="btn-ghost btn-sm" wire:click="removePhoto" spinner="removePhoto" />
    @endif
</div>
