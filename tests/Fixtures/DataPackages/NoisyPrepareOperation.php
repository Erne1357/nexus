<?php

namespace Tests\Fixtures\DataPackages;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Tipo de operación de prueba (`fixture.noisy_prepare`): escribe en la caché al resolver sus claves, para probar que el
 * simulacro ya está aislado desde prepare().
 */
final class NoisyPrepareOperation implements DataOperation
{
    public const string CACHE_KEY = 'fixture-data-package:prepare';

    public static function type(): string
    {
        return 'fixture.noisy_prepare';
    }

    public static function summary(): string
    {
        return 'Escribe en la caché al resolver.';
    }

    public static function rules(): array
    {
        return [
            'grupo' => ['required', 'array:materia,codigo'],
            'grupo.materia' => ['required', 'string'],
            'grupo.codigo' => ['required', 'string'],
            'grupos' => ['sometimes', 'array'],
            'grupos.*' => ['array:materia,codigo'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        Cache::forever(self::CACHE_KEY, true);

        return new class implements PreparedOperation
        {
            public function apply(User $actor): OperationOutcome
            {
                return OperationOutcome::unchanged('Nada que hacer');
            }
        };
    }
}
