{{--
    El detalle de un documento de «Lineamientos»: encabezado con emisor, fecha y fuente, la vigencia con su evidencia y
    los artículos plegables. `$suffix` distingue los ids del panel y del cajón.
--}}
@if ($guidelineDetail === null)
    <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center" data-testid="guideline-detail-empty">
        <x-icon name="o-book-open" class="mx-auto mb-2 h-8 w-8 text-neutral" aria-hidden="true" />
        <p class="font-semibold">Elige un documento</p>
        <p class="mx-auto mt-1 max-w-prose text-sm text-neutral">Verás sus artículos y cómo los aplica Nexus.</p>
    </div>
@else
    @php
        $doc = $guidelineDetail;
        $verdictTone = ['complies' => 'success', 'approved_exception' => 'info', 'not_covered' => 'draft', 'to_review' => 'warning'];
    @endphp
    <article class="space-y-5 pb-5" data-testid="guideline-detail">
        <header class="space-y-2">
            <p class="text-[11.5px] font-semibold tracking-wide text-neutral uppercase">{{ $doc['department'] }}</p>
            <h2 id="guideline-{{ $suffix }}-title" class="text-xl font-bold">{{ $doc['title'] }}</h2>
            <p class="flex flex-wrap items-center gap-1.5">@include('scheduling::rules.guideline-badges', ['row' => $doc])</p>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt class="text-neutral">Emisor</dt><dd>{{ $doc['issuer'] }}</dd>
                <dt class="text-neutral">Fecha o versión</dt><dd>{{ $doc['date'] }}@if ($doc['version']) <span class="font-mono">· {{ $doc['version'] }}</span>@endif</dd>
                <dt class="text-neutral">Fuente</dt>
                <dd><a href="{{ $doc['url'] }}" target="_blank" rel="noopener noreferrer" class="link">Abrir el documento<span class="sr-only"> (se abre en otra pestaña)</span></a></dd>
                <dt class="text-neutral">Vigencia</dt><dd>{{ $doc['evidence'] }} <span class="text-neutral">Verificado el <span class="font-mono">{{ $doc['verifiedLabel'] }}</span>.</span></dd>
            </dl>
        </header>

        @unless ($doc['official'])
            <div role="note" class="alert alert-warning text-sm" data-testid="unofficial-note">
                <x-icon name="o-exclamation-triangle" class="h-5 w-5" aria-hidden="true" />
                <span><strong>Ojo con esta copia.</strong> No es la versión oficial del TecNM; su vigencia está por confirmar y no puede poner candados.</span>
            </div>
        @endunless

        @if ($doc['validity'] === \App\Modules\Core\Guidelines\GuidelineValidity::Superseded)
            <div role="note" class="alert alert-info text-sm" data-testid="superseded-note">
                <x-icon name="o-arrow-path" class="h-5 w-5" aria-hidden="true" />
                <span>
                    Sustituido por
                    @if ($doc['replacement'])
                        <button type="button" class="link font-medium" wire:click="pickDocument('{{ $doc['replacement']['slug'] }}')">{{ $doc['replacement']['title'] }}</button>.
                    @else
                        <span class="font-mono">{{ $doc['supersededBy'] }}</span>.
                    @endif
                    Documento sustituido: sus artículos ya no se aplican.
                </span>
            </div>
        @else
            <section aria-labelledby="articles-{{ $suffix }}">
                <h3 id="articles-{{ $suffix }}" class="mb-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">
                    Artículos <span class="font-mono">{{ count($doc['articles']) }}</span>
                    @foreach (\App\Modules\Core\Guidelines\GuidelineVerdict::cases() as $case)
                        @if ($doc['verdicts'][$case->value] > 0)
                            <span class="font-normal normal-case">{{ $case->label() }} <span class="font-mono">{{ $doc['verdicts'][$case->value] }}</span></span>
                        @endif
                    @endforeach
                </h3>
                <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100" data-testid="articles">
                    @foreach ($doc['articles'] as $art)
                        @include('scheduling::rules.article-row', ['art' => $art])
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endif
