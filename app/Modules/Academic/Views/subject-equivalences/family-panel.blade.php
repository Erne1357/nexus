{{--
    Una familia de materias que casan por nombre (EXP-02) en el drawer de «Equivalencias de materias»: sus materias, los
    vetos vigentes entre ellas con «Quitar veto» y, abajo, vetar un par (EXP-04). `close()` es del x-drawer.
--}}
@php($codes = array_column($family['subjects'], 'code', 'id'))
<div class="flex min-h-full flex-col" data-testid="family-panel">
    <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
        <div class="min-w-0 flex-1">
            <h2 id="equivalences-drawer-title" class="text-xl font-bold leading-tight">{{ $family['subjects'][0]['name'] }}</h2>
            <p class="mt-1 text-neutral">Se llaman igual, así que la experiencia en una cuenta en las demás, aunque una esté inactiva o borrada. Veta los pares que no son la misma materia.</p>
        </div>
        <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar el panel" />
    </header>

    <div class="flex-1 space-y-6 px-5 pt-4 pb-8">
        <ul class="divide-y divide-base-300 rounded-box border border-base-300">
            @foreach ($family['subjects'] as $subject)
                <li class="px-3.5 py-2.5" wire:key="family-subject-{{ $subject['id'] }}">
                    <span class="font-mono font-semibold">{{ $subject['code'] }}</span> {{ $subject['name'] }}@if ($subject['department'])<span class="text-neutral"> · {{ $subject['department'] }}</span>@endif
                    @if ($subject['deleted'])
                        <x-core::status-badge tone="neutral" label="Borrada" class="ms-1" />
                    @elseif (! $subject['active'])
                        <x-core::status-badge tone="neutral" label="Inactiva" class="ms-1" />
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($family['vetoes'] !== [])
            <section class="space-y-2">
                <h3 class="font-semibold">No son equivalentes</h3>
                <ul class="divide-y divide-base-300 rounded-box border border-base-300">
                    @foreach ($family['vetoes'] as $veto)
                        <li class="flex items-center gap-2 px-3.5 py-2" wire:key="veto-{{ $veto['id'] }}" data-testid="veto-{{ $veto['id'] }}">
                            <span class="min-w-0 flex-1 font-mono">{{ $codes[$veto['a']] ?? '' }} y {{ $codes[$veto['b']] ?? '' }}</span>
                            <x-button label="Quitar veto" class="btn-ghost btn-sm" wire:click="revoke('{{ $veto['id'] }}')" x-confirm="Las dos vuelven a contar como la misma materia para la experiencia académica." data-confirm-title="¿Quitar el veto de {{ $codes[$veto['a']] ?? '' }} y {{ $codes[$veto['b']] ?? '' }}?" data-confirm-button="Quitar veto" data-confirm-tone="warning" spinner="revoke('{{ $veto['id'] }}')" />
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @php($options = array_map(fn (array $subject): array => ['id' => $subject['id'], 'name' => $subject['code'].' · '.$subject['name']], $family['subjects']))
        <x-form wire:submit="veto" no-separator>
            <h3 class="font-semibold">Marcar un par como no equivalente</h3>
            <x-select label="Materia" wire:model="vetoA" :options="$options" placeholder="Elige una materia" />
            <x-select label="No es equivalente a" wire:model="vetoB" :options="$options" placeholder="Elige otra materia" />

            <x-slot:actions>
                <x-button label="No son equivalentes" type="submit" icon="o-no-symbol" class="btn-primary" spinner="veto" />
            </x-slot:actions>
        </x-form>
    </div>
</div>
