{{--
    «Reglas de la carga» (RC-01 a RC-04). Pestaña Choques: la lista a la izquierda y el detalle a la derecha; bajo
    1024 px el detalle va en un cajón. Todo lo que se pinta sale de ConflictRulesQuery.
--}}
<div>
    <x-header title="Reglas de la carga" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-4!" use-h1 separator progress-indicator>
        <x-slot:subtitle class="max-w-prose text-sm text-neutral!">
            Cada choque del motor puede bloquear, avisar o estar apagado, y cada uno cita el lineamiento del TecNM que lo explica.
        </x-slot:subtitle>
        @if ($canRules && $tab === 'choques')
            <x-slot:actions>
                <x-button label="Historial de cambios" icon="o-clock" class="btn-sm btn-outline max-md:min-h-11" wire:click="openHistory" data-testid="open-history" />
            </x-slot:actions>
        @endif
    </x-header>

    @if ($canRules && $canGuidelines)
        <div role="tablist" aria-label="Reglas de la carga" class="tabs tabs-border mb-4" data-testid="rules-tabs">
            <button type="button" role="tab" wire:click="showTab('choques')" @class(['tab max-md:min-h-11', 'tab-active font-semibold' => $tab === 'choques']) aria-selected="{{ $tab === 'choques' ? 'true' : 'false' }}" data-testid="tab-choques">
                Choques <span class="ms-2 font-mono text-xs text-neutral">{{ $list['counts']['all'] ?? count(\App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog::all()) }}</span>
            </button>
            <button type="button" role="tab" wire:click="showTab('lineamientos')" @class(['tab max-md:min-h-11', 'tab-active font-semibold' => $tab === 'lineamientos']) aria-selected="{{ $tab === 'lineamientos' ? 'true' : 'false' }}" data-testid="tab-lineamientos">
                Lineamientos <span class="ms-2 font-mono text-xs text-neutral">{{ $guidelineCount }}</span>
            </button>
        </div>
    @endif

    @if ($tab === 'choques')
        <div class="lg:grid lg:grid-cols-[minmax(320px,2fr)_3fr] lg:items-start lg:gap-6" data-testid="rules-choques">
            @include('scheduling::rules.choques-list')

            <aside class="hidden lg:block" aria-label="Detalle de la regla" data-testid="rule-detail-pane">
                @include('scheduling::rules.choques-detail', ['suffix' => 'pane'])
            </aside>
        </div>

        <x-drawer wire:model.live="showDrawer" right close-on-escape class="w-full max-w-xl p-0!" role="dialog" aria-modal="true" aria-labelledby="rule-drawer-title" data-testid="rule-drawer">
            @if ($showDrawer)
                <div class="flex h-full flex-col">
                    <div class="flex-1 overflow-y-auto px-5 pt-5">
                        @include('scheduling::rules.choques-detail', ['suffix' => 'drawer'])
                    </div>
                </div>
            @endif
        </x-drawer>
        @if ($canUpdate)
            @include('scheduling::rules.lock-modal')
        @endif
        @include('scheduling::rules.history-drawer')
    @else
        <div class="lg:grid lg:grid-cols-[minmax(320px,2fr)_3fr] lg:items-start lg:gap-6" data-testid="rules-guidelines">
            @include('scheduling::rules.lineamientos-list')

            <aside class="hidden lg:block" aria-label="Detalle del documento" data-testid="guideline-detail-pane">
                @include('scheduling::rules.lineamientos-detail', ['suffix' => 'pane'])
            </aside>
        </div>

        <x-drawer wire:model.live="showDrawer" right close-on-escape class="w-full max-w-xl p-0!" role="dialog" aria-modal="true" aria-labelledby="guideline-drawer-title" data-testid="guideline-drawer">
            @if ($showDrawer)
                <div class="flex h-full flex-col">
                    <div class="flex-1 overflow-y-auto px-5 pt-5">
                        @include('scheduling::rules.lineamientos-detail', ['suffix' => 'drawer'])
                    </div>
                </div>
            @endif
        </x-drawer>
    @endif
</div>
