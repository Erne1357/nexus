{{-- El formulario del drawer: los tres archivos del SII y «Revisar archivos». --}}
@use('App\Modules\Imports\Sii\StudentUploadFile')
<div class="flex h-dvh flex-col">
    <x-core::drawer-header id="students-panel-title" title="Subir archivos" subtitle="Alumnos y kárdex del SII" />

    <form id="students-form" wire:submit="review" class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
        @foreach (StudentUploadFile::cases() as $file)
            <x-file :label="$file->label()" :name="$file->value" wire:model="{{ $file->value }}" accept=".csv,.txt,.zip" data-testid="{{ $file->value }}-file" />
        @endforeach
        @error('upload')
            <p class="text-sm text-error" role="alert">{{ $message }}</p>
        @enderror
    </form>

    <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3">
        <x-button label="Cancelar" class="btn-ghost max-md:h-11 max-md:flex-1" @click="close()" />
        <x-button label="Revisar archivos" type="submit" form="students-form" class="btn-primary max-md:h-11 max-md:flex-1" spinner="review" wire:loading.attr="disabled" wire:target="students,history,selection,review" data-testid="review-files" />
    </footer>
</div>
