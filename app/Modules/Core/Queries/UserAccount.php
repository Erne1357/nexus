<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Enums\UserAccess;
use App\Modules\Core\Models\User;

/**
 * El bloque «Cuenta» de la ficha de la persona y por qué no se puede cada acción de su menú (1.22-C1), armado por
 * UserAccountQuery. `resetBlocker` es el de «Restablecer y enviar por correo» (CF-08, con la cuenta de envío) y
 * `resetDefaultBlocker` el de «Restablecer sin correo» (CF-10). Cada motivo es nulo si la acción sí se puede; la baja solo se ofrece a una cuenta activa, la
 * reactivación a una dada de baja y la invitación (CF-07) a una activa sin contraseña, así que el motivo de la que no
 * aplica también es nulo. `reactivationEmail` es el correo al que irá la invitación al reactivarla (CF-06), o nulo.
 */
final readonly class UserAccount
{
    public function __construct(
        public User $person,
        public UserAccess $access,
        public bool $isStudent,
        public bool $emailVerified,
        public ?string $updateBlocker,
        public ?string $resetBlocker,
        public ?string $resetDefaultBlocker,
        public ?string $deactivateBlocker,
        public ?string $reactivateBlocker,
        public ?string $inviteBlocker,
        public ?string $reactivationEmail,
    ) {}
}
