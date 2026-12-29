<?php

namespace App\Modules\AcademicLoad\Policies;

use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;

/**
 * Quién sube y aplica la oferta académica del SII: solo el administrador (confirmado el 28 de diciembre de 2026). Ningún
 * puesto recibe estos permisos por concesión. Nadie borra una subida: es el registro de qué se cargó (no hay `delete`).
 */
final class OfferUploadPolicy
{
    use AuthorizesActor;

    public function viewAny(User $user): bool
    {
        return $this->actor($user)->allowsAny(AcademicLoadPermission::OfferUploadView);
    }

    public function create(User $user): bool
    {
        return $this->actor($user)->allowsAny(AcademicLoadPermission::OfferUploadApply);
    }

    public function apply(User $user, OfferUpload $upload): bool
    {
        return $this->actor($user)->allowsAny(AcademicLoadPermission::OfferUploadApply);
    }
}
