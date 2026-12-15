{{--
    Explica por qué una regla con candado no puede pasar a un estado (RC-03). Sin diálogos del navegador (ADR-0023).
--}}
@php
    $isPhysical = $lock?->isPhysical() ?? true;
@endphp
<x-modal wire:model="showLockModal" :title="$lockState === 'off' ? 'No se puede apagar '.$lockRule : 'No se puede bajar '.$lockRule.' a '.(\App\Modules\Core\Enums\RuleState::tryFrom($lockState)?->label() ?? '')" class="backdrop-blur" data-testid="lock-modal">
    @if ($lock === null)
        <p class="text-sm">Esa regla no admite ese estado.</p>
    @elseif ($isPhysical)
        <p class="text-sm">Es un choque físico: un docente, un salón o un grupo no pueden estar en dos lugares a la vez. Siempre bloquea.</p>
    @else
        <p class="text-sm">La respalda un artículo oficial ({{ \Illuminate\Support\Str::after($lock->guidelineArticle, '#') }}) y no se puede apagar. Puedes elegir entre Bloquea y Avisa.</p>
    @endif
    <x-slot:actions>
        @if ($lock !== null && ! $isPhysical)
            @if ($canGuidelines)
                <x-button label="Ver el artículo" class="btn-outline" wire:click="goToArticle('{{ $lock->guidelineArticle }}')" x-on:click="$wire.showDrawer = window.innerWidth < 1024" data-testid="lock-article" />
            @else
                <x-button label="Ver el artículo" class="btn-outline" disabled title="Solo la administración ve los lineamientos." />
            @endif
        @endif
        <x-button label="Entendido" class="btn-primary" wire:click="$set('showLockModal', false)" data-testid="lock-ok" />
    </x-slot:actions>
</x-modal>
