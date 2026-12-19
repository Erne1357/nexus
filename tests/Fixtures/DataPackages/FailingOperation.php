<?php

namespace Tests\Fixtures\DataPackages;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Tipo de operación de prueba (`fixture.fail`): una regla del dominio la bloquea al aplicarla.
 */
final class FailingOperation implements DataOperation
{
    public static function type(): string
    {
        return 'fixture.fail';
    }

    public static function summary(): string
    {
        return 'Siempre la bloquea una regla.';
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
                throw ValidationException::withMessages(['regla' => 'La regla de prueba lo impide.']);
            }
        };
    }
}
