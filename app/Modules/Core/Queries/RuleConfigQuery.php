<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\RuleConfig;

/**
 * RC-01 y RC-02: arma la configuración viva de los choques con dos lecturas (`rule_settings` y los parámetros del
 * catálogo en `settings`). Una llave que ningún módulo declaró se omite; un estado que el catálogo ya no permite se
 * ignora y gana lo de fábrica.
 */
final class RuleConfigQuery
{
    public function __construct(private readonly SettingRegistry $settings) {}

    public function current(): RuleConfig
    {
        $base = [];
        $byDepartment = [];

        foreach (RuleSetting::query()->get(['rule', 'department_id', 'state']) as $row) {
            if (! ConflictRuleCatalog::has($row->rule) || ! in_array($row->state, ConflictRuleCatalog::get($row->rule)->allowedStates, true)) {
                continue;
            }

            if ($row->department_id === null) {
                $base[$row->rule] = $row->state;
            } else {
                $byDepartment[$row->department_id][$row->rule] = $row->state;
            }
        }

        $wanted = array_flip([...RuleConfig::parameterKeys(), RuleConfig::SOFT_WEIGHTS_KEY]);
        $definitions = [];
        foreach ($this->settings->all() as $definition) {
            if (isset($wanted[$definition->key])) {
                $definitions[$definition->key] = $definition;
            }
        }

        $stored = $definitions === [] ? collect() : Setting::query()
            ->where('scope', SettingScope::Global)
            ->whereNull('scope_id')
            ->whereIn('key', array_keys($definitions))
            ->pluck('value', 'key');

        $params = [];
        $weights = [];
        foreach ($definitions as $key => $definition) {
            $value = $stored->has($key) && $definition->accepts($stored[$key]) ? $stored[$key] : $definition->default;

            if ($key === RuleConfig::SOFT_WEIGHTS_KEY) {
                $weights = RuleConfig::weightsFrom($value);
            } else {
                $params[$key] = $value;
            }
        }

        return new RuleConfig($base, $byDepartment, $params, $weights);
    }
}
