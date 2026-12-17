<?php

namespace App\Modules\Scheduling\Actions\Sessions;

use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\ValidationResult;

/**
 * Lo que devuelve PlaceGroupPattern: los días donde quedó una sesión, los que se saltaron con el mensaje de por qué
 * (HC-01, HC-02, encimarse con el mismo grupo, HC-04 o la carga), la sesión que quedó cada día (ya unida con sus
 * vecinas) y las violaciones del grupo con la foto de después del último día colocado (null si no se colocó ninguno).
 */
final readonly class PatternResult
{
    /**
     * @param  list<int>  $placed
     * @param  array<int, string>  $skipped  día => mensaje
     * @param  array<int, GroupSession>  $sessions  día => sesión
     */
    public function __construct(
        public array $placed,
        public array $skipped,
        public array $sessions = [],
        public ?ValidationResult $validation = null,
    ) {}
}
