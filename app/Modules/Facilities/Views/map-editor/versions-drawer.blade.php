{{--
    Las versiones publicadas del mapa (se guardan 20), de la más nueva a la más vieja: fecha y hora, quién publicó y «En
    uso» o el botón para volver a ella (ActivateMapPublication). `$publications` y `$versionsNotice`.
--}}
<x-drawer wire:model="showVersions" title="Versiones del mapa" right class="w-full max-w-md" data-testid="map-versions-drawer">
    @if ($versionsNotice !== null)
        <x-alert icon="o-information-circle" class="alert-warning mb-3" data-testid="map-versions-notice">{{ $versionsNotice }}</x-alert>
    @endif

    <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100">
        @forelse ($publications as $publication)
            <li class="flex items-center justify-between gap-3 px-3 py-2" wire:key="publication-{{ $publication->id }}">
                <div class="min-w-0">
                    <p class="tabular-nums">{{ $publication->created_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H:i') }}</p>
                    <p class="truncate text-sm text-neutral">{{ $publication->publisher?->name ?? 'Un usuario ya dado de baja' }}</p>
                </div>
                @if ($publication->is_live)
                    <x-core::status-badge tone="success-solid" label="En uso" />
                @else
                    <x-button label="Volver a esta versión" class="btn-outline btn-sm" wire:click="activatePublication('{{ $publication->id }}')" spinner="activatePublication" />
                @endif
            </li>
        @empty
            <li class="px-3 py-6 text-center text-sm text-neutral">Todavía no se publica ninguna versión.</li>
        @endforelse
    </ul>
</x-drawer>
