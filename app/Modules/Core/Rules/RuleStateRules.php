<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use Illuminate\Validation\ValidationException;

/**
 * Validación común de SetRuleState y ResetRuleState (RC-01, RC-02, RC-03, RC-06): la regla existe y no es una
 * preferencia, el estado lo admite (candados), la excepción apunta a un departamento académico activo y el motivo
 * trae al menos 5 caracteres (supuesto por confirmar, S2).
 */
final class RuleStateRules
{
    public const MIN_REASON = 5;

    /**
     * @param  ?RuleState  $state  nulo al volver a fábrica (solo se valida regla, departamento y motivo)
     *
     * @throws ValidationException
     */
    public static function assert(string $rule, ?string $departmentId, ?RuleState $state, string $reason): void
    {
        if (! ConflictRuleCatalog::has($rule)) {
            throw ValidationException::withMessages(['rule' => "La regla «{$rule}» no existe."]);
        }

        $definition = ConflictRuleCatalog::get($rule);

        if ($definition->kind === ConflictRuleKind::Soft) {
            throw ValidationException::withMessages(['rule' => 'Los pesos de las preferencias se cambian en Parámetros, no aquí (S11).']);
        }

        if ($state !== null && ! $definition->allows($state)) {
            throw ValidationException::withMessages(['state' => self::refusal($definition, $state)]);
        }

        if ($departmentId !== null) {
            $isDepartment = OrgUnit::query()
                ->whereKey($departmentId)
                ->where('kind', OrgUnitKind::DepartamentoAcademico)
                ->where('is_active', true)
                ->exists();

            if (! $isDepartment) {
                throw ValidationException::withMessages(['department_id' => 'La excepción debe apuntar a un departamento académico activo.']);
            }
        }

        if (mb_strlen(trim($reason)) < self::MIN_REASON) {
            throw ValidationException::withMessages(['reason' => 'Escribe el motivo del cambio (al menos '.self::MIN_REASON.' caracteres).']);
        }
    }

    /**
     * Al volver a fábrica solo se valida regla y motivo: la excepción de un departamento dado de baja después
     * debe poder quitarse (RC-06).
     *
     * @throws ValidationException
     */
    public static function assertForReset(string $rule, string $reason): void
    {
        if (! ConflictRuleCatalog::has($rule)) {
            throw ValidationException::withMessages(['rule' => "La regla «{$rule}» no existe."]);
        }

        if (mb_strlen(trim($reason)) < self::MIN_REASON) {
            throw ValidationException::withMessages(['reason' => 'Escribe el motivo del cambio (al menos '.self::MIN_REASON.' caracteres).']);
        }
    }

    private static function refusal(ConflictRuleDefinition $definition, RuleState $state): string
    {
        $lock = $definition->lock;

        if ($lock?->isPhysical()) {
            return 'Ese choque es físico y no se puede cambiar (RC-03).';
        }

        if ($lock !== null && $state === RuleState::Off) {
            return "Lo respalda el artículo {$lock->guidelineArticle} y no se puede apagar (RC-03).";
        }

        return "Esa regla no admite el estado {$state->label()}.";
    }
}
