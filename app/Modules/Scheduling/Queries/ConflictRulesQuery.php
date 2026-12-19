<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\RuleConfigQuery;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Settings\SettingType;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Rules\ConflictParameters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Lo que lee la pantalla «Reglas de la carga» (RC-01 a RC-03, RC-06): la lista de choques por familia con su estado, el
 * detalle de uno con sus parámetros y excepciones, y la bitácora. Lee siempre la configuración viva, no la foto de
 * una carga publicada (RC-05).
 */
final class ConflictRulesQuery
{
    public const array EFFECTS = [
        'blocks' => 'El motor nunca la comete y la carga no se puede cerrar con ella.',
        'warns' => 'Se muestra y el motor la evita como blanda, pero no impide cerrar.',
        'off' => 'No se calcula ni se muestra.',
    ];

    public const string EFFECT_SOFT_WARNS = 'El motor la pesa al ordenar el horario.';

    /** Reglas que la maqueta marca con la insignia «Nuevo». */
    private const string NEW_RULE = 'HC-24';

    public function __construct(
        private readonly RuleConfigQuery $config,
        private readonly SettingRegistry $settings,
    ) {}

    /**
     * Las cifras cuentan todas las reglas por su estado base, sin búsqueda ni filtros, para que no bailen al teclear.
     *
     * @return array{groups: list<array{family: ConflictRuleFamily, rules: list<ConflictRuleRow>}>, counts: array{all: int, blocks: int, warns: int, off: int}, process: list<array{id: string, label: string, summary: string}>}
     */
    public function list(string $search = '', ?RuleState $state = null, bool $onlyWithExceptions = false): array
    {
        $config = $this->config->current();
        $exceptions = RuleSetting::query()->whereNotNull('department_id')
            ->selectRaw('rule, count(*) as total')->groupBy('rule')->pluck('total', 'rule');

        $needle = $this->normalize($search);
        $counts = ['all' => 0, 'blocks' => 0, 'warns' => 0, 'off' => 0];
        $byFamily = [];

        foreach (ConflictRuleCatalog::all() as $id => $definition) {
            $current = $config->stateFor($id);
            $counts['all']++;
            $counts[$current->value]++;

            $count = (int) ($exceptions[$id] ?? 0);
            if (($state !== null && $current !== $state)
                || ($onlyWithExceptions && $count === 0)
                || ($needle !== '' && ! str_contains($this->normalize("{$id} {$definition->label} {$definition->summary}"), $needle))) {
                continue;
            }

            $byFamily[$definition->family->value][] = new ConflictRuleRow(
                $id, $definition->label, $definition->kind, $definition->family, $current, $definition->lock,
                $count, $this->parameterSummary($definition, $config), $id === self::NEW_RULE,
            );
        }

        $groups = [];
        foreach (ConflictRuleFamily::cases() as $family) {
            if (isset($byFamily[$family->value])) {
                $groups[] = ['family' => $family, 'rules' => $byFamily[$family->value]];
            }
        }

        return ['groups' => $groups, 'counts' => $counts, 'process' => ConflictRuleCatalog::processRules()];
    }

    /**
     * Null si el id no está en el catálogo.
     */
    public function detail(string $ruleId): ?ConflictRuleDetail
    {
        if (! ConflictRuleCatalog::has($ruleId)) {
            return null;
        }

        $definition = ConflictRuleCatalog::get($ruleId);
        $config = $this->config->current();
        $state = $config->stateFor($ruleId);

        $rows = RuleSetting::query()->where('rule', $ruleId)->whereNotNull('department_id')->get();
        $names = Department::withTrashed()->whereIn('id', $rows->pluck('department_id'))->pluck('name', 'id');
        $authors = User::query()->whereIn('id', $rows->pluck('updated_by'))->pluck('name', 'id');

        $exceptions = $rows
            ->map(fn (RuleSetting $row): array => [
                'departmentId' => $row->department_id,
                'departmentName' => $names[$row->department_id] ?? 'Departamento',
                'state' => $row->state,
                'reason' => $row->reason,
                'updatedAt' => $row->updated_at === null ? null : CarbonImmutable::instance($row->updated_at),
                'updatedBy' => $authors[$row->updated_by] ?? null,
            ])
            ->sortBy('departmentName', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->all();

        $articles = [];
        if ($definition->lock?->guidelineArticle !== null) {
            $lockId = $definition->lock->guidelineArticle;
            $articles[] = ['articleId' => $lockId, 'label' => $this->articleLabel($lockId)];

            // Los demás artículos del mismo documento que citan la regla (HC-24: arts. 155 y 156).
            foreach (GuidelineCatalog::articlesForRule($ruleId) as $article) {
                if ($article->id !== $lockId && Str::before($article->id, '#') === Str::before($lockId, '#')) {
                    $articles[] = ['articleId' => $article->id, 'label' => $this->articleLabel($article->id)];
                }
            }
        }

        return new ConflictRuleDetail(
            $ruleId, $definition->label, $definition->summary, $definition->kind, $definition->family, $state,
            $definition->defaultState, $definition->allowedStates, $definition->lock, $this->effect($definition, $state),
            $this->parameters($definition, $config), $exceptions, self::plainOrigin($definition->origin), $definition->appliesTo, $articles,
        );
    }

    /**
     * La ventana de cada modalidad activa con perfil válido (R2, HC-04): lo que la tabla del detalle de HC-04 edita con
     * UpdateModality.
     *
     * @return list<array{id: string, code: string, name: string, day_start: string, day_end: string, days: list<int>, block_minutes: int}>
     */
    public function modalityWindows(): array
    {
        return Modality::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Modality $modality): bool => $modality->valid_profile !== null)
            ->map(fn (Modality $modality): array => [
                'id' => (string) $modality->getKey(),
                'code' => $modality->code,
                'name' => $modality->name,
                'day_start' => $modality->valid_profile->dayStart,
                'day_end' => $modality->valid_profile->dayEnd,
                'days' => $modality->valid_profile->days,
                'block_minutes' => $modality->valid_profile->blockMinutes,
            ])->values()->all();
    }

    /**
     * Los departamentos académicos activos que aún no tienen excepción en la regla.
     *
     * @return list<array{id: string, name: string}>
     */
    public function departmentsFor(string $ruleId): array
    {
        $taken = RuleSetting::query()->where('rule', $ruleId)->whereNotNull('department_id')->pluck('department_id');

        return Department::query()->where('is_active', true)->whereNotIn('id', $taken)
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Department $department): array => ['id' => $department->id, 'name' => $department->name])
            ->all();
    }

    /**
     * Los nombres de unos departamentos, por id, para pintar lo pendiente.
     *
     * @param  list<mixed>  $ids
     * @return array<string, string>
     */
    public function departmentNames(array $ids): array
    {
        $ids = array_values(array_filter($ids, fn (mixed $id): bool => is_string($id) && Str::isUuid($id)));

        return $ids === [] ? [] : Department::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /**
     * Lo más reciente primero: estado, excepciones y parámetros de esa regla (RC-06).
     *
     * @return list<array{when: CarbonImmutable, who: string, what: string, reason: ?string}>
     */
    public function history(string $ruleId, int $limit = 20): array
    {
        $entries = Activity::query()->with('causer')->where('properties->rule', $ruleId)
            ->latest('created_at')->latest('id')->limit($limit)->get();

        return $entries->map(fn (Activity $activity): array => [
            'when' => CarbonImmutable::instance($activity->created_at),
            'who' => $this->causerName($activity),
            'what' => (string) $activity->description,
            'reason' => $activity->properties['reason'] ?? null,
        ])->all();
    }

    /**
     * La bitácora de todas las reglas, para el cajón «Historial de cambios».
     *
     * @return list<array{rule: string, when: CarbonImmutable, who: string, what: string, reason: ?string}>
     */
    public function historyAll(int $limit = 50): array
    {
        $entries = Activity::query()->with('causer')->whereNotNull('properties->rule')
            ->latest('created_at')->latest('id')->limit($limit)->get();

        return $entries->map(fn (Activity $activity): array => [
            'rule' => (string) $activity->properties['rule'],
            'when' => CarbonImmutable::instance($activity->created_at),
            'who' => $this->causerName($activity),
            'what' => (string) $activity->description,
            'reason' => $activity->properties['reason'] ?? null,
        ])->all();
    }

    private function causerName(Activity $activity): string
    {
        return $activity->causer instanceof User ? $activity->causer->name : 'Sistema';
    }

    private function effect(ConflictRuleDefinition $definition, RuleState $state): string
    {
        if ($definition->kind === ConflictRuleKind::Soft && $state === RuleState::Warns) {
            return self::EFFECT_SOFT_WARNS;
        }

        return self::EFFECTS[$state->value];
    }

    /**
     * Los parámetros que algún módulo declaró; los que aún no existen en el registro se omiten.
     *
     * @return list<array{key: string, label: string, type: string, unit: ?string, value: mixed, default: mixed, help: string, readOnly: bool, field: ?string}>
     */
    private function parameters(ConflictRuleDefinition $definition, RuleConfig $config): array
    {
        $weights = $config->snapshot()['soft_weights'];
        $declared = collect($this->settings->all())->keyBy('key');
        $parameters = [];

        foreach ($definition->parameters as $key) {
            $setting = $declared[$key] ?? null;
            if ($setting === null) {
                continue;
            }

            if ($key === RuleConfig::SOFT_WEIGHTS_KEY) {
                $field = strtolower(str_replace('-', '_', $definition->id));
                $parameters[] = [
                    'key' => $key, 'label' => 'Peso', 'type' => SettingType::Integer->value, 'unit' => null,
                    'value' => $weights[$definition->id] ?? ($setting->default[$field] ?? null),
                    'default' => $setting->default[$field] ?? null, 'help' => $setting->help, 'readOnly' => false, 'field' => $field,
                ];

                continue;
            }

            if ($key === ConflictParameters::WARN_WEIGHTS_SETTING) {
                // V1: del peso de los choques en Avisa solo se muestra el campo de esta regla, como número de 0 a 100.
                $field = strtolower(str_replace('-', '_', $definition->id));

                if (array_key_exists($field, ConflictParameters::DEFAULT_WARN_WEIGHTS)) {
                    $table = is_array($config->param($key)) ? $config->param($key) : [];
                    $parameters[] = [
                        'key' => $key, 'label' => 'Peso en Avisa', 'type' => SettingType::Integer->value, 'unit' => $setting->unit,
                        'value' => $table[$field] ?? ConflictParameters::DEFAULT_WARN_WEIGHTS[$field],
                        'default' => ConflictParameters::DEFAULT_WARN_WEIGHTS[$field], 'help' => $setting->help, 'readOnly' => false, 'field' => $field,
                    ];
                }

                continue;
            }

            $parameters[] = [
                'key' => $key, 'label' => $setting->label, 'type' => $setting->type->value, 'unit' => $setting->unit,
                'value' => $config->param($key), 'default' => $setting->default, 'help' => $setting->help,
                'readOnly' => false, 'field' => null,
            ];
        }

        return $parameters;
    }

    private function parameterSummary(ConflictRuleDefinition $definition, RuleConfig $config): string
    {
        $parts = [];

        foreach ($this->parameters($definition, $config) as $parameter) {
            if ($parameter['field'] !== null) {
                $parts[] = ($parameter['key'] === ConflictParameters::WARN_WEIGHTS_SETTING ? 'Peso en Avisa' : 'Peso')." {$parameter['value']}";
            } elseif (! SettingType::from($parameter['type'])->isTable()) {
                $parts[] = $this->plain($this->settings->get($parameter['key']), $parameter['value']);
            }
        }

        return implode(' · ', $parts);
    }

    private function plain(SettingDefinition $setting, mixed $value): string
    {
        $text = match (true) {
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => implode(', ', array_map('strval', $value)),
            default => (string) $value,
        };

        return "{$setting->label}: {$text}".($setting->unit !== null && ! is_bool($value) ? " {$setting->unit}" : '');
    }

    /** «reglamento-docente-tecnm#art-147» se lee «Art. 147». */
    private function articleLabel(string $articleId): string
    {
        $anchor = Str::after($articleId, '#');

        return $anchor === $articleId ? $articleId : (string) Str::of($anchor)->replaceMatches('/^art-/', 'Art. ');
    }

    private function normalize(string $text): string
    {
        return mb_strtolower(Str::ascii($text));
    }

    /**
     * El origen de una regla para quien lee la pantalla (V3): las fechas como «14 dic. 2026», sin los ids internos de
     * decisión (C7, L1, A5) y con el artículo en lugar de la clave del catálogo (`reglamento-docente-tecnm#art-156`).
     */
    public static function plainOrigin(string $origin): string
    {
        $origin = preg_replace_callback('/\b(\d{4}-\d{2}-\d{2})\b/', fn (array $m): string => CarbonImmutable::parse($m[1])->locale('es')->translatedFormat('j M Y'), $origin) ?? $origin;
        $origin = preg_replace('/,\s*[CLAM]\d+(?=\))/', '', $origin) ?? $origin;
        $origin = preg_replace('/\s*\([CLAM]\d+\)/', '', $origin) ?? $origin;
        $origin = preg_replace_callback('/\b([a-z0-9-]+)#art-(\d+)\b/', fn (array $m): string => 'art. '.$m[2].($m[1] === 'reglamento-docente-tecnm' ? ' del Reglamento docente' : ''), $origin) ?? $origin;

        return $origin;
    }
}
