{{--
    «Historial de cambios»: la bitácora de todas las reglas, lo más reciente primero (RC-06).
--}}
<x-drawer wire:model.live="showHistory" right close-on-escape title="Historial de cambios" class="w-full max-w-xl" role="dialog" aria-modal="true" data-testid="history-drawer">
    @if ($historyAll === [])
        <p class="text-sm text-neutral">Todavía no se ha cambiado ninguna regla.</p>
    @else
        <ul class="space-y-3 text-sm">
            @foreach ($historyAll as $entry)
                <li>
                    <button type="button" class="font-mono font-semibold underline" wire:click="pickRule('{{ $entry['rule'] }}')" x-on:click="$wire.showHistory = false">{{ $entry['rule'] }}</button>
                    <span class="font-medium">{{ $entry['what'] }}</span>
                    <span class="block text-[12.5px] text-neutral">{{ $entry['who'] }} · {{ $entry['when']->timezone('America/Ciudad_Juarez')->translatedFormat('j \d\e M Y, H:i') }}</span>
                    @if ($entry['reason'])<span class="block text-[12.5px]">«{{ $entry['reason'] }}»</span>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-drawer>
