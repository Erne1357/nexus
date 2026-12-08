{{--
    «Equivalencias de materias» (tarea 1.118, EXP-02 a EXP-04), con la anatomía de las pantallas de catálogo (DESIGN.md,
    "Layout"): encabezado, barra con búsqueda, el segmentado de las tres vistas y una sola acción principal; la lista en
    una superficie blanca con filete, las claves en Mono; al pie, la paginación. El detalle de una familia y el alta de
    un par van en un x-drawer a la derecha (ADR-0023); «Quitar» se confirma con x-confirm.
--}}
@use('App\Modules\Academic\Enums\SubjectEquivalenceKind')
<div>
    <x-header title="Equivalencias de materias" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-6!" use-h1 separator progress-indicator>
        <x-slot:subtitle class="max-w-prose text-sm text-neutral!">
            La experiencia académica de un docente cuenta igual en las materias equivalentes de otras retículas. Las que se llaman igual casan solas; aquí se vetan las que no lo son y se declaran las de nombre distinto.
        </x-slot:subtitle>
    </x-header>

    <x-core::catalog-toolbar>
        <x-slot:search>
            <x-input wire:model.live.debounce.300ms="search" placeholder="Buscar por clave o nombre" aria-label="Buscar materias" icon="o-magnifying-glass" clearable />
        </x-slot:search>

        <div role="group" aria-label="Vista" class="join max-md:flex max-md:w-full" data-testid="equivalence-views">
            @foreach (['name' => 'Por nombre', 'suggestions' => 'Sugerencias', 'declared' => 'Declaradas'] as $value => $label)
                <button type="button" wire:click="setView('{{ $value }}')" aria-pressed="{{ $view === $value ? 'true' : 'false' }}" data-testid="view-{{ $value }}"
                    @class(['btn join-item max-md:flex-1', 'btn-primary' => $view === $value, 'border-base-300 bg-base-100' => $view !== $value])>{{ $label }}</button>
            @endforeach
        </div>

        <x-slot:action>
            <x-button label="Declarar equivalencia" icon="o-plus" class="btn-primary" wire:click="openDeclare" spinner="openDeclare" />
        </x-slot:action>
    </x-core::catalog-toolbar>

    <div class="overflow-hidden rounded-box border border-base-300 bg-base-100">
        @if ($rows->isEmpty())
            <p class="px-4 py-8 text-center text-neutral">
                {{ match ($view) { 'suggestions' => 'No hay sugerencias pendientes.', 'declared' => 'No hay equivalencias ni vetos declarados.', default => 'Ninguna materia casa por nombre con la búsqueda.' } }}
            </p>
        @else
            <ul class="divide-y divide-base-300">
                @foreach ($rows as $row)
                    @if ($view === 'name')
                        <li wire:key="family-{{ $row['key'] }}" class="flex flex-wrap items-center gap-3 px-4 py-3" data-testid="family">
                            <div class="min-w-0 flex-1 space-y-0.5">
                                <p class="font-semibold">{{ $row['subjects'][0]['name'] }}</p>
                                <p class="flex flex-wrap gap-x-3 gap-y-0.5 text-sm text-neutral">
                                    @foreach ($row['subjects'] as $subject)
                                        <span><span class="font-mono">{{ $subject['code'] }}</span> {{ $subject['name'] }}@if ($subject['department']) · {{ $subject['department'] }}@endif{{ $subject['deleted'] ? ' · Borrada' : ($subject['active'] ? '' : ' · Inactiva') }}</span>
                                    @endforeach
                                </p>
                            </div>
                            @if ($row['vetoes'] > 0)
                                <x-core::status-badge tone="warning" :label="$row['vetoes'] === 1 ? '1 veto' : $row['vetoes'].' vetos'" />
                            @endif
                            <x-button label="Revisar" icon="o-adjustments-horizontal" class="btn-ghost btn-sm" wire:click="openFamily('{{ $row['key'] }}')" spinner="openFamily('{{ $row['key'] }}')" />
                        </li>
                    @elseif ($view === 'suggestions')
                        <li wire:key="suggestion-{{ $row['id'] }}" class="flex flex-wrap items-center gap-3 px-4 py-3" data-testid="suggestion-{{ $row['id'] }}">
                            <div class="grid min-w-0 flex-1 gap-1 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
                                @foreach ([$row['left'], $row['right']] as $side)
                                    <div class="min-w-0 space-y-0.5">
                                        @foreach ($side as $subject)
                                            <p><span class="font-mono">{{ $subject['code'] }}</span> {{ $subject['name'] }}@if ($subject['department'])<span class="text-neutral"> · {{ $subject['department'] }}</span>@endif</p>
                                        @endforeach
                                    </div>
                                    @if ($loop->first)
                                        <x-icon name="o-arrows-right-left" class="h-4 w-4 text-neutral max-sm:hidden" aria-hidden="true" />
                                    @endif
                                @endforeach
                            </div>
                            <span class="font-mono text-sm text-neutral" title="Parecido por palabras">{{ (int) round($row['similarity'] * 100) }} %</span>
                            <div class="flex gap-1">
                                <x-button label="Aceptar" icon="o-check" class="btn-ghost btn-sm" wire:click="accept('{{ $row['left_key'] }}', '{{ $row['right_key'] }}')" spinner="accept('{{ $row['left_key'] }}', '{{ $row['right_key'] }}')" />
                                <x-button label="Descartar" icon="o-x-mark" class="btn-ghost btn-sm" wire:click="dismiss('{{ $row['left_key'] }}', '{{ $row['right_key'] }}')" spinner="dismiss('{{ $row['left_key'] }}', '{{ $row['right_key'] }}')" />
                            </div>
                        </li>
                    @else
                        <li wire:key="declared-{{ $row->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3" data-testid="declared-{{ $row->id }}">
                            <div class="min-w-0 flex-1 space-y-0.5">
                                <p><span class="font-mono font-semibold">{{ $row->subject?->code }}</span> {{ $row->subject?->name }} <span class="text-neutral">y</span> <span class="font-mono font-semibold">{{ $row->equivalentSubject?->code }}</span> {{ $row->equivalentSubject?->name }}</p>
                                <p class="text-sm text-neutral">{{ $row->declarer?->name ?? 'Sin usuario' }} · {{ $row->updated_at?->timezone('America/Ciudad_Juarez')->format('d/m/Y') }}@if ($row->notes) · {{ $row->notes }}@endif</p>
                            </div>
                            <x-core::status-badge :tone="$row->kind === SubjectEquivalenceKind::Equivalent ? 'success' : 'warning'" :label="$row->kind->label()" />
                            <x-button label="Quitar" icon="o-trash" class="btn-ghost btn-sm text-error" wire:click="revoke('{{ $row->id }}')" x-confirm="Queda en la bitácora y cambia la experiencia académica de los docentes en las dos materias." data-confirm-title="¿Quitar «{{ $row->kind->label() }}» de {{ $row->subject?->code }} y {{ $row->equivalentSubject?->code }}?" data-confirm-button="Quitar" data-confirm-tone="error" spinner="revoke('{{ $row->id }}')" />
                        </li>
                    @endif
                @endforeach
            </ul>
        @endif

        @if ($rows->hasPages())
            <div class="flex justify-end border-t border-base-300 px-4 py-2.5">
                {{ $rows->onEachSide(1)->links(data: ['scrollTo' => false]) }}
            </div>
        @endif
    </div>

    <x-drawer wire:model.live="showDrawer" right close-on-escape class="w-screen max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="equivalences-drawer-title" data-testid="equivalences-drawer">
        @if ($panel === 'family' && $family !== null)
            @include('academic::subject-equivalences.family-panel')
        @elseif ($panel === 'family')
            <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                <div class="min-w-0 flex-1">
                    <h2 id="equivalences-drawer-title" class="text-xl font-bold leading-tight">Familia por nombre</h2>
                    <p class="mt-1 text-neutral">Estas materias ya no casan por nombre.</p>
                </div>
                <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar el panel" />
            </header>
        @elseif ($panel === 'declare')
            @include('academic::subject-equivalences.declare-panel')
        @endif
    </x-drawer>
</div>
