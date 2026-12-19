@props(['current' => null, 'preview' => null, 'currentAlt' => 'Foto actual'])

{{-- La foto actual junto a la nueva, cada una en su marco 3:4 (el servidor recorta igual: centrada a lo ancho y pegada arriba). Sin foto actual, la nueva ocupa todo el ancho. --}}
@if ($current !== null || $preview !== null)
    <div class="grid gap-4 {{ $current !== null && $preview !== null ? 'grid-cols-2' : 'grid-cols-1' }}" data-testid="photo-compare">
        @if ($current !== null)
            <figure class="space-y-1.5" data-testid="photo-current">
                <figcaption class="text-sm font-medium">Actual</figcaption>
                <img src="{{ $current }}" alt="{{ $currentAlt }}" class="aspect-3/4 w-full rounded-box border border-base-300 bg-base-200 object-cover object-top" />
            </figure>
        @endif
        @if ($preview !== null)
            <figure class="space-y-1.5" data-testid="photo-preview">
                <figcaption class="text-sm font-medium">Nueva</figcaption>
                <img src="{{ $preview }}" alt="Foto nueva, recortada a 3:4" class="aspect-3/4 w-full rounded-box border border-base-300 bg-base-200 object-cover object-top" />
            </figure>
        @endif
    </div>
@endif
