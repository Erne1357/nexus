<?php

namespace Tests\Fixtures\DataPackages;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tipo de operación de prueba (`fixture.after_commit_failure`): escribe `fixture.after_commit` en `settings` y deja un
 * efecto para después del commit que falla, como una cola que no responde al encolar.
 */
final class AfterCommitFailureOperation implements DataOperation
{
    public static function type(): string
    {
        return 'fixture.after_commit_failure';
    }

    public static function summary(): string
    {
        return 'Escribe un parámetro y falla después del commit.';
    }

    public static function rules(): array
    {
        return [];
    }

    public function prepare(array $fields): PreparedOperation
    {
        return new class implements PreparedOperation
        {
            public function apply(User $actor): OperationOutcome
            {
                Setting::query()->create(['scope' => SettingScope::Global->value, 'scope_id' => null, 'key' => 'fixture.after_commit', 'value' => 'si']);
                DB::afterCommit(fn () => throw new RuntimeException('la cola no respondió'));

                return OperationOutcome::changed('fixture.after_commit vale si');
            }
        };
    }
}
