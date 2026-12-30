{{--
    Un salón de «Salón para todas las sesiones» en el cajón del grupo (D4): botón con rol de radio (el punto lleno si está
    elegido), clave en Mono, tipo y dueño; sus insignias («Actual», «Ocupado el jueves» o «Apartado el lunes», «Préstamo»
    o «Préstamo pendiente» en `warning`) y los choques que dejaría (no cabe, tipo, bloqueo); por qué se sugiere, sin el
    tipo, que ya va junto a la clave; si está ocupado algún día, quién; y, elegido y de otro departamento, la nota del
    préstamo («el dueño decide día por día»). Ocupado o apartado algún día no se elige. `row` null: «Cada horario con su
    salón». `hidden`: tras «Ver N más» (Alpine `more`).
--}}
@php
    $value = $row['id'] ?? '';
    $selectable = $row === null || $row['selectable'];
    $facts = $row === null ? [] : array_values(array_filter($row['reasons'], fn (string $reason): bool => $reason !== $row['type']));
    $conflicts = $row === null ? [] : array_values(array_filter($row['conflicts'], fn (array $conflict): bool => $conflict['rule'] !== 'HC-10'));
@endphp
<button type="button" role="radio" aria-checked="{{ $checked ? 'true' : 'false' }}" data-room="{{ $value }}" wire:key="group-room-{{ $value ?: 'keep' }}"
    wire:click="$set('roomId', '{{ $value }}')" @disabled(! $selectable) @if ($hidden) x-show="more" x-cloak @endif
    class="group grid w-full min-w-0 grid-cols-[1rem_minmax(0,1fr)] items-start gap-x-2.5 px-3 py-2.5 text-left hover:bg-base-200 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-checked:bg-primary/5 disabled:cursor-not-allowed disabled:bg-base-200">
    <span class="mt-1 inline-grid size-4 place-items-center rounded-full border-2 {{ $checked ? 'border-primary' : 'border-base-300' }}" aria-hidden="true">
        @if ($checked)
            <span class="size-2 rounded-full bg-primary"></span>
        @endif
    </span>
    <span class="grid min-w-0 gap-0.5">
        @if ($row === null)
            <span class="font-medium">Cada horario con su salón</span>
            <span class="text-sm text-neutral">Cada renglón se queda con el salón que ya tiene.</span>
        @else
            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <b class="font-mono text-[15px] font-semibold">{{ $row['code'] }}</b>
                <span class="text-sm text-neutral">{{ $row['type'] }}{{ $row['owner'] ? ' · '.$row['owner']['name'] : '' }}</span>
                @if ($row['current'])
                    <x-core::status-badge tone="success" label="Actual" />
                @endif
                @if ($row['state']['busy'])
                    <x-core::status-badge tone="neutral" icon="o-no-symbol" :label="$row['state']['busy']" />
                @elseif (($row['loanDays'] ?? []) !== [])
                    <x-core::status-badge tone="warning" :icon="$row['state']['pending'] ? 'o-clock' : 'o-arrows-right-left'" :label="$row['state']['pending'] ? 'Préstamo pendiente' : 'Préstamo'" />
                @endif
                @foreach ($conflicts as $conflict)
                    <x-core::status-badge :tone="$conflict['hard'] ? 'error' : 'warning'" :label="$conflict['label'].' · '.$conflict['rule']" />
                @endforeach
            </span>
            @if ($facts !== [])
                <span class="text-sm break-words text-neutral">{{ implode(' · ', $facts) }}</span>
            @endif
            @if ($row['state']['busyDetail'])
                <span class="text-sm break-words text-neutral">{{ $row['state']['busyDetail'] }}</span>
            @endif
            @if ($loanNote)
                <span class="mt-1 flex items-start gap-2 rounded-field bg-warning/10 px-2.5 py-1.5 text-sm text-base-content" data-testid="group-room-loan">
                    <x-icon name="o-arrows-right-left" class="mt-0.5 h-4 w-4 shrink-0 text-warning" aria-hidden="true" /><span class="min-w-0">{{ $loanNote }}</span>
                </span>
            @endif
        @endif
    </span>
</button>
