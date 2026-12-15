<?php

use App\Modules\Core\Actions\ResetRuleState;
use App\Modules\Core\Actions\SetRuleParameters;
use App\Modules\Core\Actions\SetRuleState;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Settings\SettingType;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Queries\ConflictRulesQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * «Reglas de la carga»: los choques del motor con su estado (Bloquea, Avisa o Apagado), sus candados, parámetros y
 * excepciones por departamento (RC-01 a RC-03) y, en su otra pestaña, los lineamientos del TecNM. La ven quienes tienen
 * `core.rule.view` o `core.guideline.view` y solo `core.rule.update` cambia algo (RC-04; de fábrica, solo el admin).
 * Los cambios se acumulan en `$pending` y se guardan juntos con un motivo de al menos 10 letras (RC-06). Cada método
 * público vuelve a autorizar, porque la petición puede llegar con una pantalla que abrió otra sesión.
 */
new #[Title('Reglas de la carga')] class extends Component
{
    use Toast;

    /** 'choques' o 'lineamientos'. */
    #[Url(as: 'tab', except: 'choques')]
    public string $tab = 'choques';

    /** La regla elegida de la lista (`HC-03`); vacía, ninguna. */
    #[Url(as: 'regla', except: '')]
    public string $rule = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** 'blocks', 'warns', 'off' o vacío (todas). */
    #[Url(as: 'estado', except: '')]
    public string $stateFilter = '';

    #[Url(as: 'excepciones', except: false)]
    public bool $onlyExceptions = false;

    /** El detalle como cajón, bajo 1024 px. */
    public bool $showDrawer = false;

    /**
     * Cambios sin guardar por regla: `state` global, `params` (llave con `__` en lugar de punto => valor), `add`
     * (departamento => estado de la excepción nueva) y `remove` (departamentos cuya excepción se quita).
     *
     * @var array<string, array{state?: string, params?: array<string, mixed>, add?: array<string, string>, remove?: list<string>}>
     */
    public array $pending = [];

    /** El motivo del pie (RC-06). */
    public string $reason = '';

    /** El modal que explica un candado (RC-03). */
    public bool $showLockModal = false;

    /** El cajón «Historial de cambios» de todas las reglas. */
    public bool $showHistory = false;

    public bool $addingException = false;

    public string $exceptionDepartment = '';

    public string $exceptionState = '';

    #[Locked]
    public string $lockRule = '';

    #[Locked]
    public string $lockState = '';

    public function mount(Actor $context): void
    {
        $this->authorizeAccess($context);
        $this->tab = $this->normalizedTab($context);

        if ($this->rule !== '' && ! ConflictRuleCatalog::has($this->rule)) {
            $this->rule = '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(ConflictRulesQuery $rules, Actor $context): array
    {
        $this->authorizeAccess($context);
        $tab = $this->normalizedTab($context);
        $canRules = $context->allowsAny(CorePermission::RuleView);
        $canGuidelines = $context->allowsAny(CorePermission::GuidelineView);

        $data = [
            'tab' => $tab,
            'canRules' => $canRules,
            'canGuidelines' => $canGuidelines,
            'guidelineCount' => $canGuidelines ? count(GuidelineCatalog::documents()) : 0,
            'list' => null,
            'detail' => null,
            'parameters' => [],
            'history' => [],
            'canUpdate' => $canRules && $context->allowsAny(CorePermission::RuleUpdate),
            'changes' => [],
            'lock' => null,
            'departments' => [],
            'historyAll' => [],
            'pendingNames' => [],
        ];

        if ($tab !== 'choques') {
            return $data;
        }

        $state = RuleState::tryFrom($this->stateFilter);
        $data['list'] = $rules->list($this->search, $state, $this->onlyExceptions);
        $data['detail'] = $this->rule === '' ? null : $rules->detail($this->rule);

        if ($data['detail'] !== null) {
            $data['history'] = $rules->history($this->rule);
            $names = $rules->departmentNames([...array_keys((array) ($this->pending[$this->rule]['add'] ?? [])), ...(array) ($this->pending[$this->rule]['remove'] ?? [])]);
            $data['pendingNames'] = $names;
            $data['changes'] = $this->changes($data['detail'], $names);
            $data['departments'] = $this->addingException ? array_values(array_filter($rules->departmentsFor($this->rule), fn (array $d): bool => ! isset($this->pending[$this->rule]['add'][$d['id']]))) : [];
            $data['lock'] = $this->lockRule === '' || ! ConflictRuleCatalog::has($this->lockRule) ? null : ConflictRuleCatalog::get($this->lockRule)->lock;
            $data['parameters'] = array_map(fn (array $parameter): array => [...$parameter, 'shown' => $this->present($parameter['type'], $parameter['value'], $parameter['unit'])], $data['detail']->parameters);
        }

        if ($this->showHistory && $canRules) {
            $data['historyAll'] = $rules->historyAll();
        }

        return $data;
    }

    public function showTab(string $tab, Actor $context): void
    {
        $this->authorizeAccess($context);
        $this->tab = $tab;
        $this->tab = $this->normalizedTab($context);
        $this->showDrawer = false;
        $this->showLockModal = false;
        $this->showHistory = false;
    }

    public function pickRule(string $id): void
    {
        $this->authorize('viewAny', RuleSetting::class);

        if (ConflictRuleCatalog::has($id)) {
            $this->rule = $id;
        }
    }

    public function closeRuleDrawer(): void
    {
        $this->authorize('viewAny', RuleSetting::class);
        $this->showDrawer = false;
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', RuleSetting::class);
        $this->search = '';
        $this->stateFilter = '';
        $this->onlyExceptions = false;
    }

    /**
     * Cambia el estado global pendiente de la regla elegida. Si el candado no lo deja, abre su explicación y no cambia
     * nada (RC-03). En una preferencia (SC) el estado es el peso: Apagado es 0 (S11).
     */
    public function pickState(string $state): void
    {
        $this->authorize('update', RuleSetting::class);
        $target = RuleState::tryFrom($state);
        abort_if($target === null || ! ConflictRuleCatalog::has($this->rule), 404);
        $definition = ConflictRuleCatalog::get($this->rule);

        if (! $definition->allows($target)) {
            $this->openLockModal($this->rule, $state);

            return;
        }

        if ($definition->kind === ConflictRuleKind::Soft) {
            $current = (int) (app(RuleConfig::class)->snapshot()['soft_weights'][$definition->id] ?? 0);
            $weight = match (true) {
                $target === RuleState::Off => 0,
                $current > 0 => $current,
                default => max(1, $this->defaultWeight($definition->id)),
            };
            $this->pending[$this->rule]['params']['weight'] = $weight;
            $this->prune($this->rule);

            return;
        }

        $this->pending[$this->rule]['state'] = $state;
        $this->prune($this->rule);
    }

    public function openLockModal(string $rule, string $state): void
    {
        $this->authorize('viewAny', RuleSetting::class);

        if (ConflictRuleCatalog::has($rule) && RuleState::tryFrom($state) !== null) {
            $this->lockRule = $rule;
            $this->lockState = $state;
            $this->showLockModal = true;
        }
    }

    /**
     * Guarda en pendientes el valor de un parámetro de la regla elegida; el valor tal cual lo valida la Action al guardar.
     */
    public function setParameter(string $key, mixed $value, ConflictRulesQuery $rules): void
    {
        $this->authorize('update', RuleSetting::class);
        $detail = $rules->detail($this->rule);
        abort_if($detail === null, 404);

        $parameter = collect($detail->parameters)->first(fn (array $p): bool => $p['field'] !== null ? $key === 'weight' : str_replace('.', '__', $p['key']) === $key);
        abort_if($parameter === null || ($parameter['field'] === null && SettingType::from($parameter['type'])->isTable()), 404);

        $this->pending[$this->rule]['params'][$key] = $this->cast($parameter['type'], $value);
        $this->prune($this->rule);
    }

    public function openHistory(): void
    {
        $this->authorize('viewAny', RuleSetting::class);
        $this->showHistory = true;
    }

    /** Las preferencias (SC) no tienen excepción por departamento (S11). */
    public function startException(): void
    {
        $this->authorizeException();
        $this->addingException = true;
        $this->exceptionDepartment = '';
        $this->exceptionState = '';
    }

    public function cancelException(): void
    {
        $this->authorize('update', RuleSetting::class);
        $this->addingException = false;
        $this->resetErrorBag(['exceptionDepartment', 'exceptionState']);
    }

    /**
     * Valida el departamento y el estado de la excepción y la deja pendiente (RC-02, RC-03).
     */
    public function queueException(ConflictRulesQuery $rules): void
    {
        $definition = $this->authorizeException();
        $free = array_column($rules->departmentsFor($this->rule), 'id');
        $taken = array_keys($this->pending[$this->rule]['add'] ?? []);

        $this->validate([
            'exceptionDepartment' => ['required', 'in:'.implode(',', array_diff($free, $taken))],
            'exceptionState' => ['required', 'in:'.implode(',', array_map(fn (RuleState $s): string => $s->value, $definition->allowedStates))],
        ], [
            'exceptionDepartment.required' => 'Elige el departamento.',
            'exceptionDepartment.in' => 'Ese departamento ya tiene excepción en esta regla.',
            'exceptionState.required' => 'Elige el estado de la excepción.',
            'exceptionState.in' => 'Esa regla no admite ese estado (RC-03).',
        ]);

        $this->pending[$this->rule]['add'][$this->exceptionDepartment] = $this->exceptionState;
        $this->addingException = false;
    }

    /** Quita una excepción: si aún estaba pendiente, solo la olvida; si ya existía, queda pendiente de borrar. */
    public function removeException(string $departmentId): void
    {
        $this->authorizeException();

        if (isset($this->pending[$this->rule]['add'][$departmentId])) {
            unset($this->pending[$this->rule]['add'][$departmentId]);
        } elseif (RuleSetting::query()->where('rule', $this->rule)->where('department_id', $departmentId)->exists()) {
            $this->pending[$this->rule]['remove'] = array_values(array_unique([...($this->pending[$this->rule]['remove'] ?? []), $departmentId]));
        }

        $this->prune($this->rule);
    }

    private function authorizeException(): ConflictRuleDefinition
    {
        $this->authorize('update', RuleSetting::class);
        abort_unless(ConflictRuleCatalog::has($this->rule), 404);
        $definition = ConflictRuleCatalog::get($this->rule);
        abort_if($definition->kind === ConflictRuleKind::Soft, 403);

        return $definition;
    }

    public function discardRuleChanges(): void
    {
        $this->authorize('update', RuleSetting::class);
        unset($this->pending[$this->rule]);
        $this->reason = '';
        $this->addingException = false;
        $this->resetErrorBag();
    }

    /**
     * Guarda de una vez lo pendiente de la regla elegida (RC-01, RC-06): el motivo es obligatorio, el servidor revalida
     * los candados aunque el cliente los haya saltado (RC-03) y todo va en una transacción.
     */
    public function saveRuleChanges(SetRuleState $setState, ResetRuleState $reset, SetRuleParameters $setParameters, ConflictRulesQuery $rules): void
    {
        $this->authorize('update', RuleSetting::class);
        $this->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']], [
            'reason.required' => 'Escribe el motivo del cambio (mínimo 10 letras).',
            'reason.min' => 'Escribe el motivo del cambio (mínimo 10 letras).',
        ]);
        abort_unless(ConflictRuleCatalog::has($this->rule), 404);

        $rule = $this->rule;
        $definition = ConflictRuleCatalog::get($rule);
        $pending = $this->pending[$rule] ?? [];
        $state = isset($pending['state']) ? RuleState::tryFrom($pending['state']) : null;

        if (isset($pending['state']) && ($state === null || ! $definition->allows($state) || $definition->kind === ConflictRuleKind::Soft)) {
            throw ValidationException::withMessages(['pending' => 'Esa regla no admite ese estado (RC-03).']);
        }

        $add = $pending['add'] ?? [];
        $remove = $pending['remove'] ?? [];
        $allowed = array_map(fn (RuleState $s): string => $s->value, array_filter(RuleState::cases(), fn (RuleState $s): bool => $definition->allows($s)));
        if (! is_array($add) || ! is_array($remove)
            || array_filter($add, fn (mixed $v, mixed $k): bool => ! is_string($k) || ! is_string($v) || ! in_array($v, $allowed, true), ARRAY_FILTER_USE_BOTH) !== []
            || ! array_is_list($remove) || array_filter($remove, fn (mixed $v): bool => ! is_string($v)) !== []) {
            throw ValidationException::withMessages(['pending' => 'Las excepciones pendientes no son válidas (RC-03).']);
        }

        $values = [];
        foreach ($pending['params'] ?? [] as $key => $value) {
            if ($key === 'weight') {
                $values[RuleConfig::SOFT_WEIGHTS_KEY] = $this->weightsWith($definition->id, $value);
            } else {
                $values[str_replace('__', '.', $key)] = $value;
            }
        }

        $actor = auth()->user();
        assert($actor instanceof User);

        try {
            DB::transaction(function () use ($actor, $rule, $definition, $state, $values, $add, $remove, $setState, $reset, $setParameters): void {
                if ($state !== null) {
                    $state === $definition->defaultState
                        ? $reset->handle($actor, $rule, null, $this->reason)
                        : $setState->handle($actor, $rule, null, $state, $this->reason);
                }

                foreach ($remove as $departmentId) {
                    $reset->handle($actor, $rule, $departmentId, $this->reason);
                }

                foreach ($add as $departmentId => $exception) {
                    $setState->handle($actor, $rule, (string) $departmentId, RuleState::from($exception), $this->reason);
                }

                if ($values !== []) {
                    $setParameters->handle($actor, $rule, $values, $this->reason);
                }
            });
        } catch (ValidationException $e) {
            throw ValidationException::withMessages($this->remapErrors($rule, $e->errors()));
        }

        unset($this->pending[$rule]);
        $this->reason = '';
        $this->addingException = false;
        $this->success('Cambios guardados', 'Aplican a las cargas no publicadas y a la siguiente corrida del motor.');
    }

    /**
     * Lo pendiente de la regla en palabras, para el pie.
     *
     * @param  array<string, string>  $names
     * @return list<string>
     */
    private function changes(object $detail, array $names): array
    {
        $pending = $this->pending[$detail->id] ?? [];
        $lines = [];

        if (isset($pending['state'])) {
            $lines[] = 'Estado global: '.$detail->state->label().' → '.(RuleState::tryFrom($pending['state'])?->label() ?? '?');
        }

        foreach ((array) ($pending['add'] ?? []) as $departmentId => $exception) {
            $lines[] = 'Excepción: '.($names[$departmentId] ?? 'Departamento').' → '.(is_string($exception) ? RuleState::tryFrom($exception)?->label() : null ?? '?');
        }
        foreach ((array) ($pending['remove'] ?? []) as $departmentId) {
            $lines[] = 'Excepción quitada: '.(is_string($departmentId) ? ($names[$departmentId] ?? 'Departamento') : '?');
        }

        foreach ($pending['params'] ?? [] as $key => $value) {
            $parameter = collect($detail->parameters)->first(fn (array $p): bool => $p['field'] !== null ? $key === 'weight' : str_replace('.', '__', $p['key']) === $key);
            $shown = is_bool($value) ? ($value ? 'Sí' : 'No') : (string) $value;
            $lines[] = ($parameter['label'] ?? $key).': '.$this->present($parameter['type'] ?? 'int', $parameter['value'] ?? null, null).' → '.$shown;
        }

        return $lines;
    }

    /** Quita lo pendiente que ya coincide con lo vigente. */
    private function prune(string $rule): void
    {
        $detail = app(ConflictRulesQuery::class)->detail($rule);
        $pending = $this->pending[$rule] ?? [];

        if ($detail !== null && ($pending['state'] ?? null) === $detail->state->value) {
            unset($pending['state']);
        }

        foreach ($pending['params'] ?? [] as $key => $value) {
            $parameter = collect($detail?->parameters ?? [])->first(fn (array $p): bool => $p['field'] !== null ? $key === 'weight' : str_replace('.', '__', $p['key']) === $key);
            if ($parameter !== null && $parameter['value'] === $value) {
                unset($pending['params'][$key]);
            }
        }

        foreach (['params', 'add', 'remove'] as $part) {
            if (($pending[$part] ?? null) === []) {
                unset($pending[$part]);
            }
        }

        $pending === [] ? $this->pending = array_diff_key($this->pending, [$rule => 1]) : $this->pending[$rule] = $pending;
    }

    private function cast(string $type, mixed $value): mixed
    {
        return match (SettingType::from($type)) {
            SettingType::Integer => is_numeric($value) && (string) (int) $value === trim((string) $value) ? (int) $value : $value,
            SettingType::Decimal => is_numeric($value) ? (float) $value : $value,
            SettingType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => $value,
        };
    }

    private function defaultWeight(string $ruleId): int
    {
        $field = strtolower(str_replace('-', '_', $ruleId));

        return (int) (app(SettingRegistry::class)->find(RuleConfig::SOFT_WEIGHTS_KEY)?->default[$field] ?? 1);
    }

    /**
     * La tabla de pesos vigente con el de una preferencia cambiado.
     *
     * @return array<string, int>
     */
    private function weightsWith(string $ruleId, mixed $weight): array
    {
        $table = [];
        foreach (app(RuleConfig::class)->snapshot()['soft_weights'] as $id => $value) {
            $table[strtolower(str_replace('-', '_', (string) $id))] = (int) $value;
        }
        $table[strtolower(str_replace('-', '_', $ruleId))] = $weight;

        return $table;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array<string, list<string>>
     */
    private function remapErrors(string $rule, array $errors): array
    {
        $mapped = [];
        foreach ($errors as $key => $messages) {
            $mapped[match (true) {
                $key === 'reason' => $key,
                $key === 'rule' => 'pending',
                $key === 'state', $key === 'department_id' => 'pending',
                str_starts_with($key, 'solver__soft_weights') => "pending.{$rule}.params.weight",
                $key === 'parameters' => 'pending',
                default => "pending.{$rule}.params.{$key}",
            }] = $messages;
        }

        return $mapped;
    }

    private function authorizeAccess(Actor $context): void
    {
        abort_unless($context->allowsAny(CorePermission::RuleView) || $context->allowsAny(CorePermission::GuidelineView), 403);
    }

    private function normalizedTab(Actor $context): string
    {
        $canRules = $context->allowsAny(CorePermission::RuleView);
        $canGuidelines = $context->allowsAny(CorePermission::GuidelineView);

        if ($this->tab === 'lineamientos' && $canGuidelines) {
            return 'lineamientos';
        }

        return $canRules ? 'choques' : 'lineamientos';
    }

    private function present(string $type, mixed $value, ?string $unit): string
    {
        if (SettingType::from($type)->isTable()) {
            return 'Tabla';
        }

        $text = match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => implode(', ', array_map(fn (mixed $item): string => is_scalar($item) ? (string) $item : '…', $value)),
            default => (string) $value,
        };

        return $unit !== null && ! is_bool($value) && $value !== null ? "{$text} {$unit}" : $text;
    }
};
