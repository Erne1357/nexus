{{--
    El pie de la regla elegida (RC-06): lo pendiente en palabras y el motivo obligatorio. Pegajoso dentro del panel.
--}}
<div class="sticky bottom-0 z-10 -mx-1 border-t border-base-300 bg-base-100 px-1 py-3" data-testid="rule-footer-{{ $suffix }}">
    @if ($changes === [])
        <p class="text-sm text-neutral">Los cambios aplican solo a cargas no publicadas y a la siguiente corrida del motor.</p>
    @else
        <p class="text-sm font-semibold" data-testid="rule-pending-count">{{ count($changes) }} {{ count($changes) === 1 ? 'cambio sin guardar' : 'cambios sin guardar' }}</p>
        <ul class="mb-2 list-disc ps-5 text-sm">
            @foreach ($changes as $line)<li>{{ $line }}</li>@endforeach
        </ul>
        <label for="rule-reason-{{ $suffix }}" class="mb-1 flex items-center gap-2 text-sm font-medium">Motivo del cambio <x-core::status-badge tone="neutral" icon="" label="Obligatorio" /></label>
        <textarea id="rule-reason-{{ $suffix }}" wire:model.live.debounce.300ms="reason" rows="2" class="textarea w-full" data-testid="rule-reason"></textarea>
        @error('reason')<p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p>@enderror
        <div class="mt-2 flex justify-end gap-2">
            <button type="button" class="btn btn-ghost btn-sm max-md:min-h-11" wire:click="discardRuleChanges">Descartar</button>
            <button type="button" class="btn btn-primary btn-sm max-md:min-h-11" wire:click="saveRuleChanges" aria-disabled="{{ mb_strlen(trim($reason)) < 10 ? 'true' : 'false' }}" data-testid="rule-save">Guardar</button>
        </div>
        @if (mb_strlen(trim($reason)) < 10)<p class="mt-1 text-end text-xs text-neutral">Escribe el motivo del cambio para guardar.</p>@endif
    @endif
</div>
