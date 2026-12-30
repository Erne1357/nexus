{{--
    Un artículo plegable de un documento de Lineamientos: referencia, título y veredicto; abierto, su resumen en
    lenguaje llano y el bloque «¿Por qué Nexus…?». `$art` es una fila de GuidelinesTabQuery::detail().
--}}
@php
    $verdictTone = ['complies' => 'success', 'approved_exception' => 'info', 'not_covered' => 'draft', 'to_review' => 'warning'];
@endphp
<li data-testid="article-{{ $art['anchor'] }}">
    <button type="button" wire:click="toggleArticle('{{ $art['anchor'] }}')" class="flex w-full items-start gap-3 px-3 py-2.5 text-start max-md:min-h-11 hover:bg-base-200" aria-expanded="{{ $art['open'] ? 'true' : 'false' }}" aria-controls="article-{{ $suffix }}-{{ $art['anchor'] }}">
        <span class="w-16 shrink-0 font-mono text-sm font-semibold">{{ $art['ref'] }}</span>
        <span class="min-w-0 flex-1 text-sm font-medium">{{ $art['title'] }}</span>
        <x-core::status-badge :tone="$verdictTone[$art['verdict']->value]" :label="$art['verdict']->label()" />
        <x-icon :name="$art['open'] ? 'o-chevron-up' : 'o-chevron-down'" class="mt-0.5 h-4 w-4 shrink-0 text-neutral" aria-hidden="true" />
    </button>
    @if ($art['open'])
        <div id="article-{{ $suffix }}-{{ $art['anchor'] }}" class="space-y-3 px-3 pb-4 ps-[5.5rem] text-sm" data-testid="article-open">
            <p>{{ $art['summary'] }}</p>
            <blockquote class="border-s-2 border-base-300 ps-3 text-neutral">{{ $art['quote'] }}</blockquote>
            <section aria-labelledby="why-{{ $suffix }}-{{ $art['anchor'] }}">
                <h4 id="why-{{ $suffix }}-{{ $art['anchor'] }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">¿Por qué Nexus lo hace así?</h4>
                @forelse ($art['applications'] as $application)
                    <div class="mb-2 rounded-box border border-base-300 bg-base-100 p-3">
                        <p class="text-[11.5px] font-semibold text-neutral">Así lo aplica Nexus</p>
                        <p class="mt-1">{{ $application['explanation'] }}</p>
                        @if ($application['decision'])
                            <p class="mt-1 text-neutral">{{ $application['decision'] }}@if ($application['decidedOn']) <span class="font-mono">({{ $application['decidedOn'] }})</span>@endif</p>
                        @endif
                        <p class="mt-2 flex flex-wrap items-center gap-1.5">
                            <x-core::status-badge :tone="$verdictTone[$application['verdict']->value]" :label="$application['verdict']->label()" />
                            @foreach ($application['rules'] as $chip)
                                @if (! \App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog::has($chip['id']))
                                    <span class="badge badge-sm badge-ghost font-mono" data-testid="article-rule-text-{{ $chip['id'] }}">{{ $chip['id'] }}</span>
                                @elseif ($canRules)
                                    <button type="button" class="badge badge-sm badge-ghost font-mono cursor-pointer hover:badge-outline max-md:min-h-11" wire:click="goToRule('{{ $chip['id'] }}')" x-on:click="$wire.showDrawer = window.innerWidth < 1024" data-testid="article-rule-chip-{{ $chip['id'] }}">{{ $chip['id'] }}</button>
                                @else
                                    <button type="button" class="badge badge-sm badge-ghost font-mono opacity-60" disabled aria-disabled="true" title="Solo la administración ve los choques." data-testid="article-rule-chip-{{ $chip['id'] }}">{{ $chip['id'] }}</button>
                                @endif
                            @endforeach
                        </p>
                        @if ($application['issue'])
                            <p class="mt-2 text-[12.5px] text-neutral">
                                <a href="{{ $application['issueUrl'] }}" target="_blank" rel="noopener noreferrer" class="link" data-testid="article-issue-{{ $application['issue'] }}">Seguimiento: issue #{{ $application['issue'] }}</a>
                            </p>
                        @endif
                    </div>
                @empty
                    <p class="text-neutral">Nexus aún no aplica este artículo.</p>
                @endforelse
            </section>
        </div>
    @endif
</li>
