{{--
    El formulario del editor del mapa (MP-06): arriba, qué se edita (la etiqueta del elemento o, en un alta, «Nuevo
    edificio» o «Nuevo espacio»); los campos de la pestaña (Views/map-editor/fields/<vista>), la foto, las coordenadas
    tecleadas y, al pie, Guardar y, en una edición, Ocultar del mapa o Mostrar en el mapa. Si la pestaña lo da
    (`$saveNote`), arriba de Guardar va una línea con lo que el guardado hará además de guardar.
--}}
<form wire:submit="saveElement" class="space-y-4 rounded-box border border-base-300 bg-base-100 p-4" data-testid="map-element-form">
    <h2 class="text-lg font-semibold">{{ $heading }}</h2>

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
    </div>
</form>
