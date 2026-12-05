{{--
    El modal de «Publicar» del editor del mapa (MP-05, MP-12): cuántos cambios lleva el borrador y, si `publishMap` se negó,
    las faltas que lo impiden (`$publishErrors`, una por línea). Con faltas se queda abierto. Usa `$unpublished`.
--}}
<x-modal wire:model="showPublish" title="Publicar el mapa" box-class="max-w-lg" separator data-testid="map-publish-modal">
    <p class="text-sm">
        Se publicará el borrador: desde ese momento el Inicio de todos muestra esta versión.
        <span class="font-medium tabular-nums">Cambios sin publicar: {{ $unpublished }}</span>
    </p>

    @if ($publishErrors !== [])
        <x-alert icon="o-exclamation-triangle" class="alert-error mt-4" data-testid="map-publish-errors">
            <div>
                <p class="font-medium">No se puede publicar mientras el borrador rompa estas reglas:</p>
                <ul class="mt-1 list-disc ps-5 text-sm">
                    @foreach ($publishErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </x-alert>
    @endif

    <x-slot:actions>
        <x-button label="Cancelar" @click="$wire.showPublish = false" />
        <x-button label="Publicar" icon="o-check" class="btn-primary" wire:click="publishMap" spinner="publishMap" data-testid="map-publish-confirm" />
    </x-slot:actions>
</x-modal>
