<?php

namespace App\Modules\Imports\Policies;

use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;
use App\Modules\Imports\Enums\ImportsPermission;
use App\Modules\Imports\Models\StudentUpload;

/**
 * Quién sube y aplica los alumnos y el kárdex del SII: solo el administrador, con los permisos de Importaciones. Nadie borra una
 * subida: es el registro de qué se cargó (no hay `delete`).
 */
final class StudentUploadPolicy
{
    use AuthorizesActor;

    public function viewAny(User $user): bool
    {
        return $this->actor($user)->allowsAny(ImportsPermission::BatchView);
    }

    public function create(User $user): bool
    {
        return $this->actor($user)->allows(ImportsPermission::BatchCreate);
    }

    public function apply(User $user, StudentUpload $upload): bool
    {
        return $this->actor($user)->allows(ImportsPermission::BatchApply);
    }
}
