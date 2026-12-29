{{-- La insignia de una subida (`$upload`): su estado, o «Con errores» si está por aplicar y no se puede. --}}
@if ($upload->status === \App\Modules\AcademicLoad\Enums\OfferUploadStatus::Reviewed && $upload->has_errors)
    <x-core::status-badge tone="error" label="Con errores" />
@else
    <x-core::status-badge :tone="$upload->status->tone()" :label="$upload->status->label()" />
@endif
