{{--
    El formulario del editor del mapa (MP-06): arriba, qué se edita (la etiqueta del elemento o, en un alta, «Nuevo
    edificio» o «Nuevo espacio»); los campos de la pestaña (Views/map-editor/fields/<vista>), la foto, las coordenadas
    tecleadas y, al pie, Guardar y, en una edición, Ocultar del mapa o Mostrar en el mapa. Si la pestaña lo da
    (`$saveNote`), arriba de Guardar va una línea con lo que el guardado hará además de guardar.

    Lo que el admin dibuja en el visor (resources/js/ubicatec/draw.js) llega como `map-points-drawn`, con la lista entera de
    puntos en metros, y `drawn()` la vuelve los renglones de las coordenadas.
--}}
<form wire:submit="saveElement" class="space-y-4 rounded-box border border-base-300 bg-base-100 p-4" data-testid="map-element-form"
    x-on:map-points-drawn.window="$wire.drawn($event.detail.points, $event.detail.closed, $event.detail.seq)">
    <h2 class="text-lg font-semibold">{{ $heading }}</h2>

    @if ($spacesOf !== null)
        <div class="join" role="group" aria-label="Secciones del edificio" data-testid="map-building-sections">
            <button type="button" class="btn btn-sm btn-primary join-item" aria-pressed="true">Datos</button>
            <button type="button" class="btn btn-sm join-item" aria-pressed="false" wire:click="$dispatch('open-building-spaces', { elementId: '{{ $spacesOf }}' })" data-testid="map-building-spaces">Espacios</button>
        </div>
    @endif

    @include("facilities::map-editor.fields.{$view}")

    @if ($hasPhoto)
        @include('facilities::map-editor.fields.photo')
    @endif

    @include('facilities::map-editor.fields.points')

    @if ($saveNote ?? null)
        <p class="text-sm text-neutral" data-testid="map-form-save-note">{{ $saveNote }}</p>
    @endif

    <div class="flex flex-wrap items-center gap-2 pt-2">
        <x-button label="Guardar" type="submit" class="btn-primary" spinner="saveElement" data-testid="map-form-save" />
        @unless ($creating || ! $hideable)
            @if ($isActive)
                <x-button label="Ocultar del mapa" icon="o-eye-slash" class="btn-ghost" wire:click="hideElement" spinner="hideElement" />
            @else
                <x-button label="Mostrar en el mapa" icon="o-eye" class="btn-ghost" wire:click="showElement" spinner="showElement" />
            @endif
        @endunless
        @if ($deletable)
            <x-button label="Eliminar" icon="o-trash" class="btn-ghost text-error" wire:click="$set('showDelete', true)" data-testid="map-element-delete" />
        @endif
    </div>

    @if ($deletable)
        <x-modal wire:model="showDelete" title="Eliminar" box-class="max-w-md" separator data-testid="map-element-delete-modal">
            <p class="text-sm">¿Eliminar {{ $heading }}? Se quita del mapa. El Inicio no cambia hasta publicar.</p>
            @if ($rowCount > 0)
                <p class="mt-2 text-sm font-medium">{{ $rowCount === 1 ? 'Se elimina también 1 fila de cajones.' : "Se eliminan también sus {$rowCount} filas de cajones." }}</p>
            @endif
            <x-slot:actions>
                <x-button label="Cancelar" wire:click="$set('showDelete', false)" />
                <x-button label="Eliminar" class="btn-error" wire:click="deleteElement" spinner="deleteElement" data-testid="map-element-delete-confirm" />
            </x-slot:actions>
        </x-modal>
    @endif
</form>
