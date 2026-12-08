<div data-testid="closing-strip">
    @if ($strip !== null)
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-box border border-base-300 bg-base-100 px-4 py-3">
            @if ($strip['summary'] !== null)
                <x-core::status-badge :tone="$strip['summary']['ready'] ? 'success' : 'warning'" :label="$strip['summary']['text']" data-testid="closing-strip-summary" />
            @endif
            @if ($strip['note'] !== null)
                <p class="min-w-0 text-[13px] text-neutral" data-testid="closing-strip-note">{{ $strip['note'] }}</p>
            @endif
            <nav class="flex flex-wrap items-center gap-2 md:ms-auto" aria-label="Pantallas de la carga">
                @foreach ($strip['links'] as $link)
                    <x-button :label="$link['label']" :icon="$link['icon']" :link="route($link['route'], $link['query'] ?? [])" class="btn-outline btn-sm max-md:h-11" data-testid="closing-strip-link" />
                @endforeach
            </nav>
        </div>
    @endif
</div>
