{{--
    Campos de la pestaña Áreas: el tipo (se elige en un alta; después es de solo lectura), el nombre (no para un área verde)
    y, en una cancha, el deporte, que es obligatorio (sin él el mapa dibujaría una cancha de fútbol con pista), o en un área
    común su altura sobre el suelo (opcional: vacía queda a ras de suelo); las esquinas
    van en points. El terreno del campus solo tiene sus esquinas.
--}}
@unless ($isTerrain)
    <div class="grid gap-3 sm:grid-cols-2">
        @if ($creating)
            <x-select label="Tipo" wire:model.live="form.kind" :options="$kindOptions" data-testid="map-form-kind" />
        @else
            <x-input label="Tipo" :value="$kindLabel" readonly data-testid="map-form-kind" />
        @endif
        @if ($withName)
            <x-input label="Nombre" wire:model="form.name" data-testid="map-form-name" />
        @endif
        @if ($withSport)
            <x-select label="Deporte" wire:model="form.sport" :options="$sportOptions" placeholder="Elige uno" placeholder-value="" data-testid="map-form-sport" />
        @endif
        @if ($withHeight)
            <x-input label="Altura sobre el suelo (m)" wire:model="form.height" inputmode="decimal" hint="Vacío: a ras de suelo" data-testid="map-form-height" />
        @endif
    </div>
@endunless
