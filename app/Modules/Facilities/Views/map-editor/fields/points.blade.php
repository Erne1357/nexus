{{-- Las coordenadas del elemento, un renglón «latitud, longitud» por punto (se copian de Google Maps). --}}
<fieldset class="space-y-2">
    <legend class="text-sm font-medium">Coordenadas</legend>
    @foreach ($form['points'] as $index => $text)
        <div class="flex items-start gap-2" wire:key="point-{{ $index }}">
            <div class="flex-1">
                <x-input wire:model.live.debounce.400ms="form.points.{{ $index }}" placeholder="31.720694, -106.423461" aria-label="Coordenada {{ $index + 1 }}" class="font-mono" data-testid="map-form-point" />
            </div>
            @if ($canRemovePoint)
                <x-button icon="o-x-mark" class="btn-ghost btn-sm mt-1" wire:click="removePoint({{ $index }})" aria-label="Quitar coordenada {{ $index + 1 }}" />
            @endif
        </div>
    @endforeach
    @foreach ($errors->get('form.points') as $message)
        <p class="text-sm text-error">{{ $message }}</p>
    @endforeach
    @if ($canAddPoint)
        <x-button label="Agregar coordenada" icon="o-plus" class="btn-ghost btn-sm" wire:click="addPoint" />
    @endif
</fieldset>
