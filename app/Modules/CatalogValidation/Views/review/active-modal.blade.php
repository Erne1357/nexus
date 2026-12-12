{{--
    El modal «Activar/Desactivar» de una carrera (CV20, ADR-0023): `$activating` lo arma review.php (activating()) con el
    título, las líneas, el botón y su tono; sin alumnos activos o con ellos, la consecuencia es la misma: solo cierra el
    nuevo ingreso. Quien lo abre es la fila («Acciones») o la sección «Estado» del drawer.
--}}
<x-modal wire:model="showActive" :title="$activating['title'] ?? 'Activar o desactivar'" box-class="max-w-lg" separator data-testid="active-modal">
    @if ($activating !== null)
        <div class="space-y-3 text-sm">
            @foreach ($activating['lines'] as $line)
                <p>{{ $line }}</p>
            @endforeach
            <p class="text-neutral">Queda en la bitácora de la carrera y de la revisión.</p>
        </div>
    @endif

    <x-slot:actions>
        <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
            <x-button label="Cancelar" class="max-sm:h-11" wire:click="cancelActive" />
            <x-button :label="$activating['button'] ?? 'Confirmar'" :class="'max-sm:h-11 btn-'.($activating['tone'] ?? 'primary')" wire:click="confirmActive" spinner="confirmActive" data-testid="confirm-active" />
        </div>
    </x-slot:actions>
</x-modal>
