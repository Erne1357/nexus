<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Settings\SettingType;
use App\Modules\Scheduling\Queries\ConflictRulesQuery;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «Reglas de la carga»: los choques del motor con su estado (Bloquea, Avisa o Apagado), sus candados, parámetros y
 * excepciones por departamento (RC-01 a RC-03) y, en su otra pestaña, los lineamientos del TecNM. La ven quienes tienen
 * `core.rule.view` o `core.guideline.view` (RC-04; de fábrica, solo el admin). Esta entrega es de solo lectura: la
 * edición llega aparte. Cada método público vuelve a autorizar, porque la petición puede llegar con una pantalla
 * que abrió otra sesión.
 */
new #[Title('Reglas de la carga')] class extends Component
{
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
        ];

        if ($tab !== 'choques') {
            return $data;
        }

        $state = RuleState::tryFrom($this->stateFilter);
        $data['list'] = $rules->list($this->search, $state, $this->onlyExceptions);
        $data['detail'] = $this->rule === '' ? null : $rules->detail($this->rule);

        if ($data['detail'] !== null) {
            $data['history'] = $rules->history($this->rule);
            $data['parameters'] = array_map(fn (array $parameter): array => [...$parameter, 'shown' => $this->present($parameter['type'], $parameter['value'], $parameter['unit'])], $data['detail']->parameters);
        }

        return $data;
    }

    public function showTab(string $tab, Actor $context): void
    {
        $this->authorizeAccess($context);
        $this->tab = $tab;
        $this->tab = $this->normalizedTab($context);
        $this->showDrawer = false;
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
