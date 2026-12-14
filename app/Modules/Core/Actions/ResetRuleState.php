<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\RuleStateRules;
use App\Modules\Core\Support\RuleConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vuelve un choque a lo de fábrica: borra su fila (la base global o la excepción de un departamento) con motivo
 * obligatorio (RC-06). Sin fila no hace nada. La autorización es del componente (RuleSettingPolicy::update).
 */
final class ResetRuleState
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, string $rule, ?string $departmentId, string $reason): void
    {
        RuleStateRules::assert($rule, $departmentId, null, $reason);
        $reason = trim($reason);

        $changed = DB::transaction(function () use ($actor, $rule, $departmentId, $reason): bool {
            $row = RuleSetting::query()
                ->where('rule', $rule)
                ->when($departmentId === null, fn ($q) => $q->whereNull('department_id'), fn ($q) => $q->where('department_id', $departmentId))
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return false;
            }

            $definition = ConflictRuleCatalog::get($rule);
            $row->delete();

            // Lo que queda vigente: la base si es una excepción y la hay; si no, lo de fábrica.
            $effective = $definition->defaultState;
            if ($departmentId !== null) {
                $effective = RuleSetting::query()->where('rule', $rule)->whereNull('department_id')->first()?->state ?? $effective;
            }

            $deptName = $departmentId === null ? null : OrgUnit::query()->whereKey($departmentId)->value('name');

            activity()
                ->performedOn($row)
                ->causedBy($actor)
                ->event('deleted')
                ->withChanges([
                    'attributes' => ['state' => $effective->value],
                    'old' => ['rule' => $rule, 'department_id' => $departmentId, 'state' => $row->state->value, 'reason' => $row->reason],
                ])
                ->withProperties(['rule' => $rule, 'department_id' => $departmentId, 'reason' => $reason])
                ->log("Regresó «{$definition->label}» ({$rule}) a ".($departmentId === null ? 'lo de fábrica' : 'la base')." ({$effective->label()})".($deptName !== null ? " para {$deptName}" : ''));

            return true;
        });

        if ($changed) {
            app()->forgetInstance(RuleConfig::class);
            RuleSettingsChanged::dispatch($rule, $departmentId);
        }
    }
}
