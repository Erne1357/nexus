<?php

namespace App\Modules\CatalogValidation\Listeners;

use App\Modules\CatalogValidation\Jobs\InviteReviewTeachersJob;
use App\Modules\CatalogValidation\Queries\TeacherInvitationReleaseQuery;
use App\Modules\CatalogValidation\Rules\TeacherAccessSettings;
use App\Modules\Faculty\Enums\AccessSync;
use App\Modules\Faculty\Events\AdscriptionChanged;
use App\Modules\Faculty\Events\TeacherAccessChanged;
use App\Modules\Faculty\Events\TeacherUpdated;
use App\Modules\Faculty\Models\Teacher;

/**
 * Un docente que queda en condiciones de recibir su invitación después de que su departamento validó la revisión de
 * docentes la recibe en ese momento (AC-09): al capturarle el correo institucional (supuesto por confirmar), y también
 * al reactivarlo, al adscribirlo a ese departamento o cuando SyncTeacherAccess le crea o le liga el usuario (supuesto
 * por confirmar). Encola InviteReviewTeachersJob solo para ese docente, que lo invita si sigue sin acceso ni invitación
 * vigente, a nombre de quien hizo el cambio o, sin él, de quien validó.
 *
 * Cuenta la revisión que libera su invitación (TeacherInvitationReleaseQuery): una de docentes validada de cualquiera de
 * sus departamentos en un periodo que no ha terminado, la primera que se validó. Sale después del commit de Faculty. Con el
 * envío `catalog_validation.teacher_invitation` apagado (CE-03, por omisión) no hace nada; el trabajo lo vuelve a revisar
 * al correr (InviteReviewTeachers).
 */
final class InviteTeacherAfterValidation
{
    public function __construct(private readonly TeacherInvitationReleaseQuery $releases) {}

    public function handle(TeacherUpdated|AdscriptionChanged|TeacherAccessChanged $event): void
    {
        $teacher = match (true) {
            $event instanceof TeacherUpdated => array_intersect(['institutional_email', 'is_active'], $event->changed) === [] ? null : $event->teacher,
            $event instanceof AdscriptionChanged => $event->adscription->trashed() ? null : $event->adscription->teacher,
            default => in_array($event->result, [AccessSync::Created, AccessSync::Linked], true) ? $event->teacher : null,
        };

        if (! $teacher instanceof Teacher || ! $teacher->is_active || $teacher->institutional_email === null) {
            return;
        }

        // Con el envío apagado (CE-03) el trabajo no invitaría a nadie: ni se busca la revisión ni se encola. El trabajo lo
        // vuelve a revisar al correr, por si se apaga o se enciende entre tanto.
        if (! TeacherAccessSettings::invitesOnValidation()) {
            return;
        }

        $review = $this->releases->releasingReview($teacher);

        if ($review !== null) {
            InviteReviewTeachersJob::dispatch($review->getKey(), $teacher->getKey(), $event instanceof TeacherAccessChanged ? null : $event->actor?->getKey());
        }
    }
}
