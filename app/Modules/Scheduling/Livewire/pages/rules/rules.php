<?php

use App\Modules\Core\Actions\ResetRuleState;
use App\Modules\Core\Actions\SetRuleParameters;
use App\Modules\Core\Actions\SetRuleState;
use App\Modules\Core\Actions\UpdateModality;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Settings\SettingType;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Queries\ConflictRulesQuery;
use App\Modules\Scheduling\Queries\GuidelinesTabQuery;
use App\Modules\Scheduling\Rules\ConflictParameters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    /** El documento elegido de Lineamientos (su slug); vacío, ninguno. */
    #[Url(as: 'doc', except: '')]
    public string $document = '';

    /** El artículo abierto del documento (su ancla, `art-147`); vacío, ninguno. */
    #[Url(as: 'art', except: '')]
    public string $article = '';

    /** 'current', 'to_confirm', 'superseded' o vacío (todos). */
    #[Url(as: 'vigencia', except: '')]
    public string $validityFilter = '';

    /** «Solo pendientes» en Lineamientos (1.210). */
    #[Url(as: 'pendientes', except: false)]
    public bool $onlyPending = false;

    #[Url(as: 'qd', except: '')]
    public string $guidelineSearch = '';

    /** El detalle como cajón, bajo 1024 px. */
    public bool $showDrawer = false;

    /**
     * Cambios sin guardar por regla: `state` global, `params` (llave con `__` en lugar de punto => valor), `add`
     * (departamento => estado de la excepción nueva), `remove` (departamentos cuyas excepciones se quitan) y, en HC-04,
     * `window` (id de modalidad => campos del perfil: day_start, day_end, days, block_minutes; R2).
     *
     * @var array<string, array{state?: string, params?: array<string, mixed>, add?: array<string, string>, remove?: list<string>, window?: array<string, array<string, mixed>>}>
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

    /** La regla cuya ventana por modalidad se edita en su detalle (R2). */
    private const string WINDOW_RULE = 'HC-04';

    private const array WINDOW_LABELS = ['day_start' => 'inicio', 'day_end' => 'fin', 'days' => 'días', 'block_minutes' => 'bloque'];

    public function mount(Actor $context): void
    {
        $this->authorizeAccess($context);
        $this->tab = $this->normalizedTab($context);

        if ($this->rule !== '' && ! ConflictRuleCatalog::has($this->rule)) {
            $this->rule = '';
        }

        $this->cleanGuidelineSelection(app(GuidelinesTabQuery::class));
    }

    /**
     * @return array<string, mixed>
     */
    public function with(ConflictRulesQuery $rules, GuidelinesTabQuery $guidelines, Actor $context): array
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
            'windows' => [],
            'guidelineList' => null,
            'guidelineDetail' => null,
        ];

        if ($tab === 'lineamientos') {
            $this->cleanGuidelineSelection($guidelines);
            $data['guidelineList'] = $guidelines->list($this->guidelineSearch, $this->validityFilter, $this->onlyPending);
            $data['guidelineDetail'] = $this->document === '' ? null : $guidelines->detail($this->document, $this->article, $this->onlyPending);
        }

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

            if ($this->rule === self::WINDOW_RULE) {
                $data['windows'] = array_map(fn (array $row): array => [...$row, 'editable' => $data['canUpdate'] && $context->allows(CorePermission::ModalityUpdateProfile, Target::of(modality: $row['id']))], $rules->modalityWindows());
            }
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

    /**
     * Salta de una regla (o de su candado) al artículo de Lineamientos que la explica (RC-03, L2). Pide
     * `core.guideline.view`; un id que no existe en el catálogo no hace nada.
     */
    public function goToArticle(string $articleId, Actor $context): void
    {
        abort_unless($context->allowsAny(CorePermission::GuidelineView), 403);

        $document = GuidelineCatalog::article($articleId) === null ? null : GuidelineCatalog::documentOf($articleId);

        if ($document === null) {
            return;
        }

        $this->tab = 'lineamientos';
        $this->document = $document->slug;
        $this->article = Str::after($articleId, '#');
        $this->validityFilter = '';
        $this->guidelineSearch = '';
        $this->onlyPending = false;
        $this->showLockModal = false;
    }

    /**
     * Salta de un artículo a la regla de Choques que cita, sin dejar filtros que la escondan. Pide `core.rule.view`; un
     * id que no existe en el catálogo no hace nada.
     */
    public function goToRule(string $ruleId, Actor $context): void
    {
        abort_unless($context->allowsAny(CorePermission::RuleView), 403);

        if (! ConflictRuleCatalog::has($ruleId)) {
            return;
        }

        $this->tab = 'choques';
        $this->rule = $ruleId;
        $this->search = '';
        $this->stateFilter = '';
        $this->onlyExceptions = false;
    }

    /** Elige un documento de Lineamientos; cambiar de documento cierra el artículo abierto. */
    public function pickDocument(string $id, Actor $context): void
    {
        abort_unless($context->allowsAny(CorePermission::GuidelineView), 403);

        if (GuidelineCatalog::document($id) !== null) {
            $this->document = $id;
            $this->article = '';
        }
    }

    /** Abre un artículo del documento elegido (uno a la vez); si ya estaba abierto, lo cierra. */
    public function toggleArticle(string $ref, Actor $context, GuidelinesTabQuery $guidelines): void
    {
        abort_unless($context->allowsAny(CorePermission::GuidelineView), 403);

        $anchor = $guidelines->articleAnchor($this->document, $ref);

        if ($anchor !== null) {
            $this->article = $this->article === $anchor ? '' : $anchor;
        }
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

        $parameter = collect($detail->parameters)->first(fn (array $p): bool => $p['field'] !== null ? $key === self::fieldParam($p) : str_replace('.', '__', $p['key']) === $key);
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

    /**
     * Guarda en pendientes un campo de la ventana de una modalidad (R2): `day_start`, `day_end` o `block_minutes`. Cada
     * modalidad se autoriza con su propio alcance (`core.modality.update_profile`); el valor lo valida UpdateModality.
     */
    public function setWindow(string $modality, string $field, mixed $value, ConflictRulesQuery $rules): void
    {
        $this->authorizeWindow($modality);
        abort_unless(in_array($field, ['day_start', 'day_end', 'block_minutes'], true), 404);

        $this->pending[self::WINDOW_RULE]['window'][$modality][$field] = $field === 'block_minutes' && is_numeric($value) ? (int) $value : (string) $value;
        $this->pruneWindow($modality, $rules);
    }

    /** Marca o desmarca un día (1 = lunes a 6 = sábado) de la ventana de una modalidad. */
    public function toggleWindowDay(string $modality, int $day, ConflictRulesQuery $rules): void
    {
        $this->authorizeWindow($modality);
        abort_unless($day >= 1 && $day <= 6, 404);

        $row = $this->windowRow($modality, $rules);
        $days = $this->pending[self::WINDOW_RULE]['window'][$modality]['days'] ?? $row['days'];
        $days = in_array($day, $days, true) ? array_values(array_diff($days, [$day])) : [...$days, $day];
        sort($days);

        $this->pending[self::WINDOW_RULE]['window'][$modality]['days'] = $days;
        $this->pruneWindow($modality, $rules);
    }

    private function authorizeWindow(string $modality): Modality
    {
        $this->authorize('update', RuleSetting::class);
        abort_unless($this->rule === self::WINDOW_RULE, 404);
        $model = KeyLookup::findOrFail(Modality::query(), $modality);
        $this->authorize('updateProfile', $model);

        return $model;
    }

    /**
     * @return array{id: string, code: string, name: string, day_start: string, day_end: string, days: list<int>, block_minutes: int}
     */
    private function windowRow(string $modality, ConflictRulesQuery $rules): array
    {
        $row = collect($rules->modalityWindows())->first(fn (array $window): bool => $window['id'] === $modality);
        abort_if($row === null, 404);

        return $row;
    }

    /** Quita de lo pendiente los campos de ventana que ya coinciden con el perfil vigente. */
    private function pruneWindow(string $modality, ConflictRulesQuery $rules): void
    {
        $row = $this->windowRow($modality, $rules);
        $fields = $this->pending[self::WINDOW_RULE]['window'][$modality] ?? [];

        foreach ($fields as $field => $value) {
            if ($row[$field] === $value) {
                unset($fields[$field]);
            }
        }

        if ($fields === []) {
            unset($this->pending[self::WINDOW_RULE]['window'][$modality]);
        } else {
            $this->pending[self::WINDOW_RULE]['window'][$modality] = $fields;
        }

        if (($this->pending[self::WINDOW_RULE]['window'] ?? null) === []) {
            unset($this->pending[self::WINDOW_RULE]['window']);
        }

        if (($this->pending[self::WINDOW_RULE] ?? null) === []) {
            unset($this->pending[self::WINDOW_RULE]);
        }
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
            } elseif ($key === 'warn_weight') {
                $values[ConflictParameters::WARN_WEIGHTS_SETTING] = $this->warnWeightsWith($definition->id, $value);
            } else {
                $values[str_replace('__', '.', $key)] = $value;
            }
        }

        $windows = $rule === self::WINDOW_RULE ? $this->sanitizedWindows($pending['window'] ?? []) : [];
        $models = [];
        foreach (array_keys($windows) as $modalityId) {
            $models[$modalityId] = $this->authorizeWindow((string) $modalityId);
        }

        $actor = auth()->user();
        assert($actor instanceof User);

        try {
            DB::transaction(function () use ($actor, $rule, $definition, $state, $values, $add, $remove, $setState, $reset, $setParameters, $windows, $models): void {
                foreach ($windows as $modalityId => $fields) {
                    $modality = $models[$modalityId];
                    app(UpdateModality::class)->handle($modality, ['settings' => $fields]);
                    activity()->performedOn($modality)->causedBy($actor)
                        ->withProperties(['rule' => $rule, 'reason' => $this->reason, 'window' => $fields])
                        ->log("Cambió la ventana de {$modality->code} desde {$rule}");
                }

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
        $this->success('Cambios guardados', $windows === []
            ? 'Aplican a las cargas no publicadas y a la siguiente corrida del motor.'
            : 'La ventana es el perfil de la modalidad: aplica a toda la modalidad y a lo que se recalcule, no solo a las cargas no publicadas.');
    }

    /**
     * Deja de lo pendiente de la ventana solo lo que la tabla edita (RC-07): un pendiente forjado no mezcla otras claves
     * del perfil (uses_rooms, staffing_mode...) ni rompe UpdateModality con un tipo inesperado.
     *
     * @return array<string, array<string, mixed>>
     */
    private function sanitizedWindows(mixed $windows): array
    {
        $clean = [];
        foreach (is_array($windows) ? $windows : [] as $modalityId => $fields) {
            if (! is_array($fields)) {
                throw ValidationException::withMessages(['pending' => 'La ventana pendiente no es válida (RC-07).']);
            }

            $fields = array_intersect_key($fields, array_flip(['day_start', 'day_end', 'days', 'block_minutes']));
            $days = $fields['days'] ?? [];
            if (isset($fields['days']) && (! is_array($days) || ! array_is_list($days) || array_filter($days, fn ($day): bool => ! is_int($day) || $day < 1 || $day > 6) !== [])) {
                throw ValidationException::withMessages(['pending' => 'Los días de la ventana no son válidos (RC-07).']);
            }

            if ($fields !== []) {
                $clean[(string) $modalityId] = $fields;
            }
        }

        return $clean;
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

        foreach ($pending['window'] ?? [] as $modalityId => $fields) {
            $row = collect(app(ConflictRulesQuery::class)->modalityWindows())->first(fn (array $window): bool => $window['id'] === (string) $modalityId);
            // Un pendiente forjado no debe tumbar el pie: se muestra solo lo que la tabla edita (el guardado lo rechaza).
            foreach (is_array($fields) ? array_intersect_key($fields, self::WINDOW_LABELS) : [] as $field => $value) {
                if ($field === 'days' ? ! is_array($value) : ! is_scalar($value)) {
                    continue;
                }

                $shown = $field === 'days' ? $this->dayNames($value) : (string) $value;
                $before = $row === null ? '?' : ($field === 'days' ? $this->dayNames($row[$field]) : (string) $row[$field]);
                $lines[] = ($row['name'] ?? 'Modalidad').': '.self::WINDOW_LABELS[$field].' '.$before.' → '.$shown;
            }
        }

        foreach ($pending['params'] ?? [] as $key => $value) {
            $parameter = collect($detail->parameters)->first(fn (array $p): bool => $p['field'] !== null ? $key === self::fieldParam($p) : str_replace('.', '__', $p['key']) === $key);
            $shown = is_bool($value) ? ($value ? 'Sí' : 'No') : (string) $value;
            $lines[] = ($parameter['label'] ?? $key).': '.$this->present($parameter['type'] ?? 'int', $parameter['value'] ?? null, null).' → '.$shown;
        }

        return $lines;
    }

    /**
     * @param  list<int>  $days
     */
    private function dayNames(array $days): string
    {
        $names = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S'];

        return implode(' ', array_map(fn (mixed $day): string => is_int($day) ? ($names[$day] ?? '?') : '?', $days));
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
            $parameter = collect($detail?->parameters ?? [])->first(fn (array $p): bool => $p['field'] !== null ? $key === self::fieldParam($p) : str_replace('.', '__', $p['key']) === $key);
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

    /** El nombre del pendiente de un parámetro que es un campo de una tabla: `weight` (preferencias) o `warn_weight` (choques en Avisa). */
    /** @param  array<string, mixed>  $parameter */
    private static function fieldParam(array $parameter): string
    {
        return $parameter['key'] === ConflictParameters::WARN_WEIGHTS_SETTING ? 'warn_weight' : 'weight';
    }

    /**
     * La tabla de pesos de los choques en Avisa vigente con el de una regla cambiado.
     *
     * @return array<string, int>
     */
    private function warnWeightsWith(string $ruleId, mixed $weight): array
    {
        $current = app(RuleConfig::class)->param(ConflictParameters::WARN_WEIGHTS_SETTING);
        $table = (is_array($current) ? $current : []) + ConflictParameters::DEFAULT_WARN_WEIGHTS;
        $table[strtolower(str_replace('-', '_', $ruleId))] = $weight;

        return $table;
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
                $rule === self::WINDOW_RULE && (str_starts_with($key, 'settings') || in_array($key, ['day_start', 'day_end', 'days', 'block_minutes'], true)) => "pending.{$rule}.window",
                default => "pending.{$rule}.params.{$key}",
            }] = $messages;
        }

        return $mapped;
    }

    /** Un documento, un artículo o una vigencia que no existen se limpian de la URL. */
    private function cleanGuidelineSelection(GuidelinesTabQuery $guidelines): void
    {
        if ($this->document !== '' && GuidelineCatalog::document($this->document) === null) {
            $this->document = '';
        }

        if ($this->document === '' || ($this->article !== '' && $guidelines->articleAnchor($this->document, $this->article) === null)) {
            $this->article = '';
        }

        if ($this->validityFilter !== '' && ! in_array($this->validityFilter, GuidelinesTabQuery::VALIDITY_FILTERS, true)) {
            $this->validityFilter = '';
        }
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
