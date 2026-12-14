<?php

namespace App\Modules\Core\Policies;

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;

/**
 * Quién ve y cambia los choques del motor y quién lee los lineamientos (RC-04, L2): `core.rule.view`,
 * `core.rule.update` y `core.guideline.view`. De fábrica solo el admin; se pueden dar a otro puesto (no son candado).
 */
final class RuleSettingPolicy
{
    use AuthorizesActor;

    public function viewAny(User $user): bool
    {
        return $this->actor($user)->allowsAny(CorePermission::RuleView);
    }

    public function update(User $user, ?string $departmentId = null): bool
    {
        return $this->actor($user)->allowsAny(CorePermission::RuleUpdate);
    }

    public function viewGuidelines(User $user): bool
    {
        return $this->actor($user)->allowsAny(CorePermission::GuidelineView);
    }
}
