<?php

namespace App\Modules\CatalogValidation\Listeners;

use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Events\CatalogReviewValidated;
use App\Modules\CatalogValidation\Jobs\InviteReviewTeachersJob;
use App\Modules\CatalogValidation\Rules\TeacherAccessSettings;

/**
 * Al validar la revisión de docentes de un departamento, encola las invitaciones de acceso de sus docentes
 * (InviteReviewTeachersJob, AC-09). Las revisiones de otros catálogos no invitan a nadie. Sale después del commit de
 * ValidateReview. Con `catalog_validation.invite_on_validation` apagado
 * (por omisión, tarea 1.96) no invita a nadie: solo el admin da acceso.
 */
final class InviteTeachersOnReviewValidated
{
    public function handle(CatalogReviewValidated $event): void
    {
        if ($event->review->catalog === Catalog::Teachers && TeacherAccessSettings::invitesOnValidation()) {
            InviteReviewTeachersJob::dispatch($event->review->getKey());
        }
    }
}
