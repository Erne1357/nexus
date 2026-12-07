<?php

namespace Tests\Fixtures\DataPackages;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;

/**
 * Tipo de operación de prueba con el tipo «fixture.other_noop»: solo para el registro.
 */
final class OtherNoopOperation implements DataOperation
{
    public static function type(): string
    {
        return 'fixture.other_noop';
    }

    public static function summary(): string
    {
        return 'No hace nada.';
    }

    public static function rules(): array
    {
        return ['nota' => ['nullable', 'string']];
    }

    public function prepare(array $fields): PreparedOperation
    {
        return new class implements PreparedOperation
        {
            public function apply(User $actor): OperationOutcome
            {
                return OperationOutcome::unchanged('Nada que hacer');
            }
        };
    }
}
