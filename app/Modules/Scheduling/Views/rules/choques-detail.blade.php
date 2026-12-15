{{--
    El detalle de una regla (RC-01 a RC-03, RC-06): estado (editable con `core.rule.update`), efecto, parámetros,
    excepciones por departamento, origen e historial, con el pie de cambios sin guardar. `$suffix` distingue los ids del
    panel y del cajón.
--}}
@php
    $stateTone = ['blocks' => 'error', 'warns' => 'warning', 'off' => 'neutral'];
    $stateIcon = ['blocks' => 'o-no-symbol', 'warns' => 'o-exclamation-triangle', 'off' => 'o-minus-circle'];
    $pendingRule = $detail === null ? [] : ($pending[$detail->id] ?? []);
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
            @php
                $isSoft = $detail->kind === \App\Modules\Core\Enums\ConflictRuleKind::Soft;
                $pendingState = $pendingRule['state'] ?? null;
                $pendingWeight = $pendingRule['params']['weight'] ?? null;
                $shownState = $isSoft
                    ? ($pendingWeight !== null ? ($pendingWeight === 0 ? 'off' : 'warns') : $detail->state->value)
                    : ($pendingState ?? $detail->state->value);
            @endphp
            <div class="flex flex-wrap items-center gap-2">
                @if ($canUpdate)
                    <div role="group" aria-label="Estado global" class="join">
                        @foreach (\App\Modules\Core\Enums\RuleState::cases() as $option)
                            @continue($isSoft && $option === \App\Modules\Core\Enums\RuleState::Blocks)
                            @php
                                $locked = ! in_array($option, $detail->allowedStates, true);
                            @endphp
                            <button type="button" wire:click="pickState('{{ $option->value }}')" @class(['btn btn-sm join-item max-md:min-h-11', 'btn-active' => $shownState === $option->value, 'opacity-60' => $locked])
                                aria-pressed="{{ $shownState === $option->value ? 'true' : 'false' }}" @if ($locked) data-locked="true" title="Tiene candado: toca para ver por qué" @endif data-testid="state-{{ $option->value }}">
                                @if ($locked)<x-icon name="o-lock-closed" class="h-3.5 w-3.5" aria-hidden="true" />@endif{{ $option->label() }}
                            </button>
                        @endforeach
                    </div>
                @else
                    <x-core::status-badge :tone="$stateTone[$detail->state->value]" :icon="$stateIcon[$detail->state->value]" :label="$detail->state->label()" />
                @endif
                <span class="text-xs text-neutral">De fábrica: {{ $detail->defaultState->label() }}</span>
            </div>
            @error('pending')<p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p>@enderror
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
                        @php
                            $name = $parameter['field'] !== null ? 'weight' : str_replace('.', '__', $parameter['key']);
                            $isTable = $parameter['field'] === null && \App\Modules\Core\Settings\SettingType::from($parameter['type'])->isTable();
                            $current = array_key_exists($name, $pendingRule['params'] ?? []) ? $pendingRule['params'][$name] : $parameter['value'];
                        @endphp
                        <div class="flex flex-wrap items-baseline justify-between gap-3 px-3 py-2">
                            <dt><label for="param-{{ $suffix }}-{{ $name }}">{{ $parameter['label'] }}</label></dt>
                            <dd>
                                @if ($canUpdate && ! $isTable)
                                    @if ($parameter['type'] === 'bool')
                                        <input id="param-{{ $suffix }}-{{ $name }}" type="checkbox" class="toggle toggle-sm" @checked($current) wire:change="setParameter('{{ $name }}', $event.target.checked)" />
                                    @else
                                        <input id="param-{{ $suffix }}-{{ $name }}" type="number" step="any" value="{{ $current }}" class="input input-sm w-28 font-mono" wire:change="setParameter('{{ $name }}', $event.target.value)" data-testid="param-{{ $name }}" />
                                    @endif
                                    @error('pending.'.$detail->id.'.params.'.$name)<span class="block text-xs text-error" role="alert">{{ $message }}</span>@enderror
                                @else
                                    <span class="font-mono">{{ $parameter['shown'] }}</span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        <section aria-labelledby="rule-exceptions-{{ $suffix }}">
            <h3 id="rule-exceptions-{{ $suffix }}" class="mb-1 text-[11.5px] font-semibold tracking-wide text-neutral uppercase">Excepciones por departamento</h3>
            @php
                $removed = $pendingRule['remove'] ?? [];
                $added = $pendingRule['add'] ?? [];
            @endphp
            @if ($detail->exceptions === [] && $added === [])
                <p class="text-sm text-neutral">Ningún departamento la cambia: todos siguen el estado global.</p>
            @else
                <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                    <table class="table table-sm">
                        <thead><tr><th>Departamento</th><th>Estado</th><th>Motivo</th>@if ($canUpdate)<th><span class="sr-only">Acciones</span></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($detail->exceptions as $exception)
                                @php
                                    $willRemove = in_array($exception['departmentId'], $removed, true);
                                @endphp
                                <tr @class(['opacity-50 line-through' => $willRemove]) data-testid="exception-{{ $exception['departmentId'] }}">
                                    <td>{{ $exception['departmentName'] }}</td>
                                    <td><x-core::status-badge :tone="$stateTone[$exception['state']->value]" :icon="$stateIcon[$exception['state']->value]" :label="$exception['state']->label()" /></td>
                                    <td class="text-neutral">{{ $exception['reason'] }}</td>
                                    @if ($canUpdate)
                                        <td class="text-end">
                                            @unless ($willRemove)
                                                <button type="button" class="btn btn-ghost btn-xs max-md:min-h-11" wire:click="removeException('{{ $exception['departmentId'] }}')" aria-label="Quitar la excepción de {{ $exception['departmentName'] }}">Quitar</button>
                                            @endunless
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            @foreach ($added as $departmentId => $exceptionState)
                                @php($exceptionState = is_string($exceptionState) ? $exceptionState : '')
                                <tr data-testid="exception-new-{{ $departmentId }}">
                                    <td>{{ $pendingNames[$departmentId] ?? 'Departamento' }}</td>
                                    <td><x-core::status-badge :tone="$stateTone[$exceptionState] ?? 'neutral'" :icon="$stateIcon[$exceptionState] ?? 'o-minus-circle'" :label="\App\Modules\Core\Enums\RuleState::tryFrom((string) $exceptionState)?->label() ?? '?'" /></td>
                                    <td class="text-neutral">Sin guardar</td>
                                    @if ($canUpdate)<td class="text-end"><button type="button" class="btn btn-ghost btn-xs max-md:min-h-11" wire:click="removeException('{{ $departmentId }}')">Quitar</button></td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($canUpdate && $detail->kind === \App\Modules\Core\Enums\ConflictRuleKind::Hard)
                @if ($addingException)
                    @include('scheduling::rules.exception-form')
                @else
                    <button type="button" class="btn btn-sm btn-outline mt-2 max-md:min-h-11" wire:click="startException" data-testid="add-exception">Agregar excepción</button>
                @endif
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
    @if ($canUpdate)
        @include('scheduling::rules.choques-footer')
    @endif
@endif
