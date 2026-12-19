{{--
    El interruptor «Activa/Inactiva» de una especialidad en la página del plan de la revisión (RE8; catalog-validation::review-plan.band-toggle):
    `toggleSpecialty` la activa o la desactiva. Solo para quien edita la retícula (`$canEditGrid`); los demás ven, si está
    inactiva, la etiqueta «inactiva». `$band` trae `id`, `name` e `is_active`.
--}}
@if ($canEditGrid)
    <button type="button" wire:click="toggleSpecialty('{{ $band['id'] }}')" role="switch" aria-checked="{{ $band['is_active'] ? 'true' : 'false' }}" data-toggle-specialty="{{ $band['id'] }}"
        title="{{ $band['is_active'] ? 'Desactivar la especialidad' : 'Activar la especialidad' }}"
        class="me-1.5 ms-1 inline-flex h-6 shrink-0 items-center gap-1.5 rounded-field border border-base-300 px-1.5 text-xs hover:border-neutral">
        <span @class(['size-2 rounded-full', 'bg-success' => $band['is_active'], 'bg-neutral/50' => ! $band['is_active']]) aria-hidden="true"></span>
        {{ $band['is_active'] ? 'Activa' : 'Inactiva' }}
        <span class="sr-only">{{ $band['name'] }}</span>
    </button>
@else
    @unless ($band['is_active'])
        <span class="me-2 ms-1 text-xs text-neutral">inactiva</span>
    @endunless
@endif
