{{--
    La única acción de la fila de «Validar la carga» (VC-03), igual en la tabla y en la tarjeta: «Marcar revisado» si falta
    y, si ya está, la marca «Revisado · <nombre> · <fecha>» con su deshacer. Lo que falta del grupo (docente, salón,
    choque) va encima, una sola vez (LV-02). `$mark` es null mientras falta; VC-08: si el grupo cambió después de revisarlo, la marca dice «Cambió» y se ofrece «Marcar de nuevo»; `$compact` (la tarjeta) lo pone en una línea.
--}}
@php($compact ??= false)
@php($changedSince = $mark !== null && ! empty($line['changes']))
@if ($mark === null)
    <button type="button" @class(['btn btn-outline btn-sm', 'max-md:h-11' => $compact]) wire:click="setReviewed('{{ $group->id }}', true)" x-on:click="forget('{{ $group->id }}')" wire:loading.attr="disabled" wire:target="setReviewed('{{ $group->id }}', true)" aria-label="Marcar el grupo {{ $group->code }} de {{ $subject->code }} como revisado" @unless ($compact) data-testid="mark-{{ $group->code }}" @endunless>
        <x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />Marcar revisado
    </button>
@else
    <span class="inline-flex flex-wrap items-center justify-end gap-x-2 gap-y-0.5" data-testid="reviewed-{{ $group->code }}">
        <span class="inline-flex items-center gap-1">
            @if ($changedSince)
                <x-core::status-badge tone="warning" icon="o-arrow-path" label="Cambió" data-testid="changed-{{ $group->code }}" />
            @else
                <x-core::status-badge tone="success" label="Revisado" />
            @endif
            <button type="button" @class(['btn btn-ghost btn-xs btn-square', 'max-md:h-11 max-md:w-11' => $compact]) wire:click="setReviewed('{{ $group->id }}', false)" aria-label="Quitar la marca del grupo {{ $group->code }} de {{ $subject->code }}" title="Quitar la marca"><x-icon name="o-arrow-uturn-left" class="h-4 w-4" aria-hidden="true" /></button>
        </span>
        @if ($changedSince)
            <button type="button" @class(['btn btn-outline btn-sm', 'max-md:h-11' => $compact]) wire:click="setReviewed('{{ $group->id }}', true)" wire:loading.attr="disabled" wire:target="setReviewed('{{ $group->id }}', true)" aria-label="Marcar de nuevo el grupo {{ $group->code }} de {{ $subject->code }} como revisado" @unless ($compact) data-testid="remark-{{ $group->code }}" @endunless>
                <x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />Marcar de nuevo
            </button>
        @endif
        <span class="text-[12.5px] text-neutral tabular-nums" title="{{ $mark->reviewer?->name }}">{{ \Illuminate\Support\Str::before((string) $mark->reviewer?->name, ' ') }} · {{ $stamp($mark->reviewed_at) }}</span>
    </span>
@endif
