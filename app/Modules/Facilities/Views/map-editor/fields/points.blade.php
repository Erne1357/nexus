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
    @if (! empty($measures))
        <p class="text-sm {{ ($measures['cellWarning'] ?? false) ? 'text-warning' : 'text-neutral' }}" data-testid="map-draw-measures">
            @isset($measures['length']) Largo: {{ $measures['length'] }} m @endisset
            @isset($measures['area']) Área: {{ $measures['area'] }} m² @endisset
            @isset($measures['cellWidth']) Cada cajón: {{ $measures['cellWidth'] }} m @if ($measures['cellWarning'] ?? false) (fuera de {{ \App\Modules\Facilities\Rules\MapElementRules::MIN_STALL_WIDTH }} a {{ \App\Modules\Facilities\Rules\MapElementRules::MAX_STALL_WIDTH }} m) @endif @endisset
        </p>
    @endif
    @if ($draw ?? false)
        <div class="flex flex-wrap gap-2">
            <x-button label="Terminar" icon="o-check" class="btn-ghost btn-sm" x-on:click="$dispatch('map-draw-command', { name: 'finish' })" data-testid="map-draw-finish" />
            <x-button label="Deshacer punto" icon="o-arrow-uturn-left" class="btn-ghost btn-sm" x-on:click="$dispatch('map-draw-command', { name: 'undo' })" data-testid="map-draw-undo" />
            <x-button label="Redibujar" icon="o-arrow-path" class="btn-ghost btn-sm" x-on:click="$dispatch('map-draw-command', { name: 'restart' })" data-testid="map-draw-restart" />
        </div>
    @endif
    @if ($canAddPoint)
        <x-button label="Agregar coordenada" icon="o-plus" class="btn-ghost btn-sm" wire:click="addPoint" />
    @endif
</fieldset>
