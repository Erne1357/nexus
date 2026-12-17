@php
    $label = 'text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral';
@endphp
<div>
    @if ($panel !== null)
        {{-- MN-12: el tablero del docente y del alumno es su «Mi puesto», sin cambios de contenido (HomePanels). --}}
        <x-header title="Mi puesto" separator>
            <x-slot:subtitle class="text-neutral!">{{ $panelSubtitle ?? 'Lo tuyo en Nexus.' }}</x-slot:subtitle>
        </x-header>
        @livewire($panel, [], 'home-panel')
    @else
        <x-header :title="$board['title']" separator>
            <x-slot:subtitle class="text-neutral!">{{ $board['subtitle'] }}</x-slot:subtitle>
        </x-header>

        <div class="space-y-4" data-testid="position-board">
            {{-- «Avance de …»: de dos a cuatro medidores; sin medidores la caja no se pinta. --}}
            @if ($board['progress'] !== [])
                <section class="rounded-box border border-base-300 bg-base-100 p-4 md:p-5" aria-labelledby="board-progress-title" data-testid="board-progress">
                    <h2 id="board-progress-title" class="text-base font-bold">{{ $board['progressTitle'] }}</h2>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($board['progress'] as $metric)
                            <div data-testid="board-metric">
                                <p class="{{ $label }}">{{ $metric->label }}</p>
                                <p class="mt-1 font-mono text-2xl font-semibold">{{ number_format($metric->value) }}<small class="text-sm font-normal text-neutral"> de {{ number_format($metric->total) }}</small></p>
                                <progress class="progress progress-primary mt-2 h-1.5 w-full" value="{{ $metric->value }}" max="{{ max($metric->total, 1) }}" aria-label="{{ $metric->label }}"></progress>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-box border border-base-300 bg-base-100 p-4 md:p-5" aria-labelledby="board-todo-title" data-testid="board-todo">
                    <h2 id="board-todo-title" class="text-base font-bold">Lo que te toca hoy</h2>
                    @if ($board['pending'] === [])
                        <p class="mt-3 text-neutral" data-testid="board-todo-empty">Nada pendiente por hoy</p>
                    @else
                        <ul class="mt-2 divide-y divide-base-300">
                            @foreach ($board['pending'] as $work)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3" data-testid="board-pending">
                                    @if ($work->tone === 'warning')
                                        <x-icon name="o-exclamation-triangle" class="h-5 w-5 flex-none text-warning" aria-label="Requiere atención" />
                                    @else
                                        <x-icon name="o-arrow-right" class="h-5 w-5 flex-none text-neutral" aria-hidden="true" />
                                    @endif
                                    <span class="w-10 flex-none font-mono text-lg font-semibold">{{ number_format($work->count) }}</span>
                                    <span class="min-w-0 flex-1 font-medium">{{ $work->label }}</span>
                                    <x-button label="Abrir" :link="route($work->route, $work->params)" @class(['btn-sm', 'btn-primary' => $work->primary, 'btn-outline' => ! $work->primary]) />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                @if ($board['team'] !== [] || $board['notices']->isNotEmpty())
                    <section class="rounded-box border border-base-300 bg-base-100 p-4 md:p-5" aria-labelledby="board-team-title" data-testid="board-team-notices">
                        <h2 id="board-team-title" class="text-base font-bold">{{ $board['team'] === [] ? 'Avisos' : 'Tu equipo y avisos' }}</h2>
                        @if ($board['team'] !== [])
                            <ul class="mt-2 divide-y divide-base-300" data-testid="board-team">
                                @foreach ($board['team'] as $member)
                                    <li class="py-2">
                                        <p class="font-medium">{{ $member['name'] }}</p>
                                        <p class="text-sm text-neutral">{{ $member['role'] }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($board['notices']->isNotEmpty())
                            <ul @class(['divide-y divide-base-300', 'mt-2', 'mt-4 border-t border-base-300 pt-2' => $board['team'] !== []]) data-testid="board-notices">
                                @foreach ($board['notices'] as $notice)
                                    <li class="py-2">
                                        <p class="font-medium">{{ $notice['title'] }}</p>
                                        <p class="text-sm text-neutral">{{ $notice['body'] }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    @endif
</div>
