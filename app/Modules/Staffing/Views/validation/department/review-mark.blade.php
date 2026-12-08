{{--
    La marca de revisión del grupo (VC-03) con sus acciones, igual en la tabla y en la tarjeta: «Marcar revisado» si falta
    y, si ya está, la insignia «Revisado» con quién y cuándo y «Quitar la marca». `$mark` es null mientras falta;
    `$compact` (la tarjeta) pone la marca en una línea. `$stamp` formatea el momento.
--}}
@php($compact ??= false)
@if ($mark === null)
    <button type="button" @class(['btn btn-outline btn-sm', 'max-md:h-11' => $compact]) wire:click="setReviewed('{{ $group->id }}', true)" x-on:click="forget('{{ $group->id }}')" wire:loading.attr="disabled" wire:target="setReviewed('{{ $group->id }}', true)" aria-label="Marcar el grupo {{ $group->code }} de {{ $subject->code }} como revisado" @unless ($compact) data-testid="mark-{{ $group->code }}" @endunless>
        <x-icon name="o-check" class="h-4 w-4" aria-hidden="true" />Marcar revisado
    </button>
@elseif ($compact)
    <button type="button" class="btn btn-ghost btn-sm max-md:h-11" wire:click="setReviewed('{{ $group->id }}', false)" aria-label="Quitar la marca del grupo {{ $group->code }} de {{ $subject->code }}">Quitar la marca</button>
@else
    <span class="inline-flex flex-col items-start gap-0.5">
        <x-core::status-badge tone="success" label="Revisado" />
        <span class="text-[12.5px] text-neutral tabular-nums" title="{{ $mark->reviewer?->name }}">{{ \Illuminate\Support\Str::before((string) $mark->reviewer?->name, ' ') }} · {{ $stamp($mark->reviewed_at) }}</span>
        <button type="button" class="link text-xs" wire:click="setReviewed('{{ $group->id }}', false)" aria-label="Quitar la marca del grupo {{ $group->code }} de {{ $subject->code }}">Quitar la marca</button>
    </span>
@endif
