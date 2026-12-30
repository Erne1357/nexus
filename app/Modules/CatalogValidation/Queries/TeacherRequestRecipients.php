<?php

namespace App\Modules\CatalogValidation\Queries;

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * La bandeja de Recursos Humanos para los avisos de docentes de los jefes (CV26, CV27): por ahora, los usuarios activos
 * con nombramiento `admin` vigente. Cuando entre Recursos Humanos serán el jefe y el personal de `RECURSOS-HUMANOS`
 * (decisión del usuario del 30 de diciembre de 2026).
 */
final class TeacherRequestRecipients
{
    /**
     * @return Collection<int, User>
     */
    public function all(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roleAssignments', fn (Builder $assignments) => $assignments->current()->where('role', Role::Admin))
            ->get();
    }
}
