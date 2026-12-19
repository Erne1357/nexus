<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\RuleSettingFactory;
use App\Modules\Core\Enums\RuleState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El estado de un choque (RC-01): la base global (`department_id` nulo) o la excepción de un departamento académico
 * (RC-02; `org_units.id` es el mismo que `departments.id`). No es un catálogo: sin borrado lógico; volver a fábrica
 * borra el renglón y la bitácora guarda el valor anterior.
 */
#[Fillable(['rule', 'department_id', 'state', 'reason', 'updated_by'])]
#[UseFactory(RuleSettingFactory::class)]
class RuleSetting extends Model
{
    /** @use HasFactory<RuleSettingFactory> */
    use HasFactory, HasUuids;

    protected $table = 'rule_settings';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['state' => RuleState::class];
    }

    /**
     * @return BelongsTo<OrgUnit, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'department_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
