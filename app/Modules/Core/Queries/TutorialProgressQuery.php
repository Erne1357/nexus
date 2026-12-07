<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Models\TutorialProgress;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tutorials\TutorialRegistry;

/**
 * El avance de un usuario en los tutoriales (TU-05): el estado de cada llave y si el aviso del primer ingreso ya se le
 * mostró (TU-06).
 */
final class TutorialProgressQuery
{
    /**
     * Estado por llave de tutorial; las que no ha abierto no vienen.
     *
     * @return array<string, TutorialStatus>
     */
    public function statusesOf(User $user): array
    {
        return TutorialProgress::query()
            ->where('user_id', $user->getKey())
            ->pluck('status', 'tutorial')
            ->all();
    }

    /**
     * Si el aviso del primer ingreso ya se le mostró y lo respondió (TU-06): no vuelve.
     */
    public function invitationAnswered(User $user): bool
    {
        return TutorialProgress::query()
            ->where('user_id', $user->getKey())
            ->where('tutorial', TutorialRegistry::INVITATION)
            ->exists();
    }
}
