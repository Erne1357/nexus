<?php

namespace App\Modules\Core\Tutorials;

use App\Modules\Core\Models\User;

/**
 * Lo real del usuario que un tutorial muestra junto al ejemplo, para que nunca se confunda con él (TU-07): por ejemplo,
 * el turno del docente en una orden de selección publicada. La implementa el módulo dueño del dato; Core no lo conoce.
 *
 * @phpstan-type Card array{label: string, value: string, detail: ?string, url: ?string, link: ?string}
 */
interface TutorialRealCard
{
    /**
     * La tarjeta, o null si el usuario no tiene ese dato todavía (entonces se muestra `pendingText()`).
     *
     * @return array{label: string, value: string, detail: ?string, url: ?string, link: ?string}|null
     */
    public function for(User $user): ?array;

    /**
     * La línea que va en su lugar cuando aún no hay dato real.
     */
    public function pendingText(): string;
}
