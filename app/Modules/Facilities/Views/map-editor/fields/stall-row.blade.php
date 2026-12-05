{{-- Campos de la pestaña Estacionamientos: el estacionamiento (solo lectura), el número de cajones con lo que mide cada uno, el tipo, el lado y el fondo; el inicio y el fin van en points. --}}
<div class="grid gap-3 sm:grid-cols-2">
    <x-input label="Estacionamiento" :value="$parkingName" readonly class="sm:col-span-2" data-testid="map-form-parking" />
    <div>
        <x-input label="Número de cajones" wire:model.live.debounce.400ms="form.count" inputmode="numeric" hint="De 1 a 200." data-testid="map-form-count" />
        @if ($cellWidth !== null)
            <p class="mt-1 text-sm text-neutral" data-testid="map-form-cell-width">Cada cajón: {{ $cellWidth }} m</p>
        @endif
    </div>
    <x-select label="Tipo" wire:model.live="form.stall" :options="$stallOptions" data-testid="map-form-stall" />
    <x-select label="Lado" wire:model="form.side" :options="$sideOptions" hint="Visto del inicio (la primera coordenada) al fin (la segunda)." data-testid="map-form-side" />
    <x-input label="Fondo (m)" wire:model="form.depth" inputmode="decimal" :hint="'De '.\App\Modules\Facilities\Rules\MapElementRules::MIN_STALL_DEPTH.' a '.\App\Modules\Facilities\Rules\MapElementRules::MAX_STALL_DEPTH.' m.'" data-testid="map-form-depth" />
</div>
