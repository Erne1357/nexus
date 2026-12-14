{{--
    El detalle de solo lectura de una regla (RC-01 a RC-03, RC-06): estado, efecto, parámetros, excepciones por
    departamento, origen e historial. `$suffix` distingue los ids del panel y del cajón.
--}}
@php
    $stateTone = ['blocks' => 'error', 'warns' => 'warning', 'off' => 'neutral'];
    $stateIcon = ['blocks' => 'o-no-symbol', 'warns' => 'o-exclamation-triangle', 'off' => 'o-minus-circle'];
@endphp
@if ($detail === null)
    <div class="rounded-box border border-base-300 bg-base-100 px-5 py-8 text-center" data-testid="rule-detail-empty">
        <x-icon name="o-cursor-arrow-rays" class="mx-auto mb-2 h-8 w-8 text-neutral" aria-hidden="true" />
        <p class="font-semibold">Elige una regla</p>
        <p class="mx-auto mt-1 max-w-prose text-sm text-neutral">Verás su estado, sus parámetros y las excepciones por departamento.</p>
    </div>
@else
    <article class="space-y-5 pb-5" data-testid="rule-detail">
        <header class="flex flex-wrap items-center gap-2">
            <h2 id="rule-{{ $suffix }}-title" class="text-xl font-bold"><span class="font-mono">{{ $detail->id }}</span> {{ $detail->label }}</h2>
            <x-core::status-badge tone="neutral" icon="" :label="$detail->kind === \App\Modules\Core\Enums\ConflictRuleKind::Hard ? 'Regla dura' : 'Regla blanda'" />
            @if ($detail->lock)
                <x-core::status-badge tone="info" icon="o-lock-closed" :label="$detail->lock->isPhysical() ? 'Candado físico' : 'Candado de lineamiento'" />
            @endif
        </header>

        <p class="text-sm">{{ $detail->summary }}</p>

        <section aria-labelledby="rule-state-{{ $suffix }}">
            <h3 id="rule-state-{{ $suffix }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">Estado global</h3>
            <div class="flex flex-wrap items-center gap-2">
                <x-core::status-badge :tone="$stateTone[$detail->state->value]" :icon="$stateIcon[$detail->state->value]" :label="$detail->state->label()" />
                <span class="text-xs text-neutral">De fábrica: {{ $detail->defaultState->label() }}</span>
            </div>
            <p class="mt-1 text-sm text-neutral" data-testid="rule-effect">{{ $detail->effect }}</p>
            @if ($detail->lock?->guidelineArticle)
                <p class="mt-1 text-sm">Candado por el lineamiento
                    @foreach ($detail->articles as $article)<span class="font-mono">{{ $article['label'] }}</span>@endforeach.
                </p>
            @endif
        </section>

        @if ($parameters !== [])
            <section aria-labelledby="rule-params-{{ $suffix }}">
                <h3 id="rule-params-{{ $suffix }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">Parámetros</h3>
                <dl class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100 text-sm">
                    @foreach ($parameters as $parameter)
                        <div class="flex items-baseline justify-between gap-3 px-3 py-2">
                            <dt>{{ $parameter['label'] }}</dt>
                            <dd class="font-mono">{{ $parameter['shown'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        <section aria-labelledby="rule-exceptions-{{ $suffix }}">
            <h3 id="rule-exceptions-{{ $suffix }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">Excepciones por departamento</h3>
            @if ($detail->exceptions === [])
                <p class="text-sm text-neutral">Ningún departamento la cambia: todos siguen el estado global.</p>
            @else
                <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                    <table class="table table-sm">
                        <thead><tr><th>Departamento</th><th>Estado</th><th>Motivo</th></tr></thead>
                        <tbody>
                            @foreach ($detail->exceptions as $exception)
                                <tr>
                                    <td>{{ $exception['departmentName'] }}</td>
                                    <td><x-core::status-badge :tone="$stateTone[$exception['state']->value]" :icon="$stateIcon[$exception['state']->value]" :label="$exception['state']->label()" /></td>
                                    <td class="text-neutral">{{ $exception['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section aria-labelledby="rule-origin-{{ $suffix }}">
            <h3 id="rule-origin-{{ $suffix }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">Origen</h3>
            <p class="text-sm">{{ $detail->origin }}</p>
        </section>

        <section aria-labelledby="rule-history-{{ $suffix }}">
            <h3 id="rule-history-{{ $suffix }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">Historial</h3>
            @if ($history === [])
                <p class="text-sm text-neutral">Esta regla no se ha cambiado.</p>
            @else
                <ul class="space-y-2 text-sm">
                    @foreach ($history as $entry)
                        <li>
                            <span class="font-medium">{{ $entry['what'] }}</span>
                            <span class="block text-[12.5px] text-neutral">{{ $entry['who'] }} · {{ $entry['when']->timezone('America/Ciudad_Juarez')->translatedFormat('j \d\e M Y, H:i') }}</span>
                            @if ($entry['reason'])<span class="block text-[12.5px]">«{{ $entry['reason'] }}»</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </article>
@endif
