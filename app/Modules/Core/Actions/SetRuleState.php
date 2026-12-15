<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\RuleStateRules;
use App\Modules\Core\Support\RuleConfig;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pone el estado de un choque en la base global o como excepción de un departamento (RC-01, RC-02) con motivo
 * obligatorio y bitácora (RC-06). Los candados (RC-03) los valida RuleStateRules. La autorización no es de la Action:
 * la hace el componente con RuleSettingPolicy::update.
 */
final class SetRuleState
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, string $rule, ?string $departmentId, RuleState $state, string $reason): RuleSetting
    {
        RuleStateRules::assert($rule, $departmentId, $state, $reason);
        $reason = trim($reason);

        $result = DB::transaction(function () use ($actor, $rule, $departmentId, $state, $reason): array {
            $row = $this->lock($rule, $departmentId);

            if ($row === null) {
                try {
                    // Savepoint: si otra petición ganó el índice único, la transacción externa sigue usable.
                    $row = DB::transaction(fn () => RuleSetting::query()->create([
                        'rule' => $rule, 'department_id' => $departmentId, 'state' => $state,
                        'reason' => $reason, 'updated_by' => $actor->id,
                    ]));
                    $old = $this->previous($rule, $departmentId);
                    $event = 'created';
                } catch (UniqueConstraintViolationException) {
                    $row = $this->lock($rule, $departmentId);
                }
            }

            if (! isset($event)) {
                if ($row->state === $state) {
                    return [$row, false];
                }
                $old = $row->state;
                $row->forceFill(['state' => $state, 'reason' => $reason, 'updated_by' => $actor->id])->save();
                $event = 'updated';
            }

            $label = ConflictRuleCatalog::get($rule)->label;
            $deptName = $departmentId === null ? null : OrgUnit::query()->whereKey($departmentId)->value('name');

            activity()
                ->performedOn($row)
                ->causedBy($actor)
                ->event($event)
                ->withChanges([
                    'attributes' => ['rule' => $rule, 'department_id' => $departmentId, 'state' => $state->value, 'reason' => $reason],
                    'old' => ['state' => $old->value],
                ])
                ->withProperties(['rule' => $rule, 'department_id' => $departmentId, 'reason' => $reason])
                ->log("Puso «{$label}» ({$rule}) en {$state->label()}".($deptName !== null ? " para {$deptName}" : ''));

            return [$row, true];
        });

        [$row, $changed] = $result;

        if ($changed) {
            app()->forgetInstance(RuleConfig::class);
            RuleSettingsChanged::dispatch($rule, $departmentId);
        }

        return $row;
    }

    private function lock(string $rule, ?string $departmentId): ?RuleSetting
    {
        return RuleSetting::query()
            ->where('rule', $rule)
            ->when($departmentId === null, fn ($q) => $q->whereNull('department_id'), fn ($q) => $q->where('department_id', $departmentId))
            ->lockForUpdate()
            ->first();
    }

    /** El «anterior» sin fila: lo de fábrica, o la base vigente si es una excepción. */
    private function previous(string $rule, ?string $departmentId): RuleState
    {
        if ($departmentId !== null) {
            $base = RuleSetting::query()->where('rule', $rule)->whereNull('department_id')->first();

            if ($base !== null) {
                return $base->state;
            }
        }

        return ConflictRuleCatalog::get($rule)->defaultState;
    }
}
