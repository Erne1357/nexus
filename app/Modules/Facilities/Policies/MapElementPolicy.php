<?php

namespace App\Modules\Facilities\Policies;

use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;
use App\Modules\Facilities\Enums\FacilitiesPermission;
use App\Modules\Facilities\Models\MapElement;

/**
 * Quién edita y publica el mapa del campus (MP-06): quien tiene `facilities.map.edit`, que de fábrica es solo el admin.
 * Eliminar (MP-07) pide el mismo permiso; qué tipos se eliminan lo decide `MapElementKind::deletable`.
 */
final class MapElementPolicy
{
    use AuthorizesActor;

    public function viewAny(User $user): bool
    {
        return $this->actor($user)->allowsAny(FacilitiesPermission::MapEdit);
    }

    public function create(User $user, Campus $campus): bool
    {
        return $this->allowsOn($user, $campus->getKey());
    }

    public function update(User $user, MapElement $element): bool
    {
        return $this->allowsOn($user, $element->campus_id);
    }

    public function delete(User $user, MapElement $element): bool
    {
        return $this->allowsOn($user, $element->campus_id);
    }

    public function publish(User $user, Campus $campus): bool
    {
        return $this->allowsOn($user, $campus->getKey());
    }

    private function allowsOn(User $user, string $campusId): bool
    {
        return $this->actor($user)->allows(FacilitiesPermission::MapEdit, Target::of(campus: $campusId));
    }
}
