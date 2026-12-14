<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\RuleStateRules;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\RuleConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Cambia los parámetros de un choque desde su detalle (RC-06): motivo obligatorio, solo las llaves que la regla declara,
 * y la validación y la bitácora de cada valor las pone UpdateSettings. Despacha RuleSettingsChanged para que se
 * recalculen los choques de las cargas vivas. La autorización no es de la Action: la hace el componente con
 * RuleSettingPolicy::update.
 */
final class SetRuleParameters
{
    public function __construct(private readonly UpdateSettings $update, private readonly SettingRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $values  llave de parámetro => valor
     * @return list<string> las llaves que cambiaron
     *
     * @throws ValidationException
     */
    public function handle(User $actor, string $rule, array $values, string $reason): array
    {
        RuleStateRules::assertReason($reason);

        if (! ConflictRuleCatalog::has($rule)) {
            throw ValidationException::withMessages(['rule' => "La regla «{$rule}» no existe."]);
        }

        $definition = ConflictRuleCatalog::get($rule);
        $definitions = [];

        foreach (array_keys($values) as $key) {
            $setting = in_array($key, $definition->parameters, true) ? $this->registry->find($key) : null;

            if ($setting === null) {
                throw ValidationException::withMessages(['parameters' => "El parámetro «{$key}» no pertenece a la regla {$rule}."]);
            }

            $definitions[] = $setting;
        }

        $reason = trim($reason);

        $changed = DB::transaction(function () use ($actor, $rule, $definition, $definitions, $values, $reason): array {
            $changed = $this->update->handle($definitions, $values);

            if ($changed !== []) {
                activity()
                    ->causedBy($actor)
                    ->event(ActivityEvent::Updated)
                    ->withProperties(['rule' => $rule, 'keys' => $changed, 'reason' => $reason])
                    ->log("Cambió los parámetros de «{$definition->label}» ({$rule})");
            }

            return $changed;
        });

        if ($changed !== []) {
            app()->forgetInstance(RuleConfig::class);
            RuleSettingsChanged::dispatch($rule, null);
        }

        return $changed;
    }
}
