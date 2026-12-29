{{-- El formulario del drawer: los dos archivos del SII y «Revisar archivos». --}}
<div class="flex h-dvh flex-col">
    @include('academic-load::forecast-accuracy.drawer-header', ['id' => 'offer-panel-title', 'title' => 'Subir archivos', 'subtitle' => 'Oferta de '.$chosenTerm?->name])

    <form id="offer-form" wire:submit="review" class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
        <x-file label="Grupos" name="groups" wire:model="groups" accept=".csv,.txt" data-testid="groups-file" />
        <x-file label="Horarios" name="sessions" wire:model="sessions" accept=".csv,.txt" data-testid="sessions-file" />
        @error('upload')
            <p class="text-sm text-error" role="alert">{{ $message }}</p>
        @enderror
    </form>

    <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3">
        <x-button label="Cancelar" class="btn-ghost max-md:h-11 max-md:flex-1" @click="close()" />
        <x-button label="Revisar archivos" type="submit" form="offer-form" class="btn-primary max-md:h-11 max-md:flex-1" spinner="review" wire:loading.attr="disabled" wire:target="groups,sessions,review" data-testid="review-files" />
    </footer>
</div>
