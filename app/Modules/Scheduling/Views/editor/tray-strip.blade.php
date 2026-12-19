{{--
    La bandeja plegada (D5; DESIGN.md, "Editor de horarios"), desde 1200 px: una tira de 2.5rem pegada arriba, con el
    botón que la abre, los grupos sin acomodar (`warning/10` con texto `warning`, el icono arriba de la cifra), cuántos
    grupos tiene el semestre y «Grupos del semestre» de lado. Se ve si el área del editor mide menos de 72rem (ahí la bandeja se abre encima de la semana) o,
    más ancha, si quien edita la plegó (`data-tray=folded` en la rejilla del editor).
--}}
@php
    $missing = count(array_filter($groups, fn (array $group): bool => $group['placed_hours'] < $group['required_hours']));
@endphp
<div class="sticky top-[calc(var(--shell-top)+1rem)] hidden flex-col items-center gap-2.5 rounded-box border border-base-300 bg-base-100 pt-1.5 pb-3.5 desktop:col-start-1 desktop:row-start-1 desktop:flex desktop:@min-[72rem]/editor:hidden desktop:@min-[72rem]/editor:group-data-[tray=folded]/editor:flex" data-testid="tray-strip">
    <button type="button" class="btn btn-square btn-ghost btn-sm" x-on:click="openTray()" data-tray-unfold
        aria-label="Abrir los grupos del semestre" title="Abrir los grupos del semestre" aria-controls="tray-body" aria-expanded="false">
        <x-icon name="o-chevron-double-right" class="h-5 w-5" aria-hidden="true" />
    </button>
    @if ($missing > 0)
        <span class="flex flex-col items-center gap-0.5 rounded-selector bg-warning/10 px-1 py-1 text-[13px] font-medium text-warning" title="{{ $missing }} sin acomodar">
            <x-icon name="o-exclamation-triangle" class="h-3.5 w-3.5" aria-hidden="true" />
            <span class="font-mono">{{ $missing }}</span><span class="sr-only">sin acomodar</span>
        </span>
    @endif
    <x-core::status-badge tone="neutral" icon="" :label="(string) count($groups)" class="px-1.5 font-mono" :title="count($groups).' grupos'"><span class="sr-only font-sans">grupos</span></x-core::status-badge>
    <span class="rotate-180 font-bold whitespace-nowrap [writing-mode:vertical-rl]">Grupos del semestre</span>
</div>
