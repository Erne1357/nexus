<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Rules\TeacherAccessSettings;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Queries\TeacherAccessQuery;
use Illuminate\Validation\ValidationException;

/**
 * Invita a activar su acceso a los docentes del departamento de una revisión de docentes validada (AC-09, confirmado
 * el 11 de noviembre de 2026): los activos adscritos a él con usuario sin contraseña, correo institucional y sin
 * invitación vigente (TeacherAccessQuery; no el que carga el jefe, SEL-27), cada uno con InviteTeacherAccess a nombre de `$actor` o, sin él, de quien
 * validó. Con `$teacherId`, solo ese docente (quedó en condiciones después de validar). La invitación vigente se
 * vuelve a revisar con el usuario bloqueado, así dos corridas a la vez no mandan dos. Los que no tienen correo
 * institucional no se invitan ni detienen a los demás (supuesto por confirmar), y a un docente en dos departamentos lo invita la
 * primera validación, porque la segunda ya lo encuentra con su invitación vigente (supuesto por confirmar).
 *
 * Si una invitación no se puede mandar (por ejemplo, el correo ya es de otro usuario), sigue con los demás. Si invitó
 * o falló alguna, deja una entrada `teachers-invited` sobre la revisión con cuántas mandó y el motivo de cada RFC que
 * falló; cada invitación deja además la suya sobre el usuario (SendAccessInvitation).
 *
 * CE-03: con su envío `catalog_validation.teacher_invitation` apagado no invita a nadie ni marca a nadie como invitado
 * (como el parámetro `catalog_validation.invite_on_validation` que reemplazó); al encenderlo no se reenvía nada.
 */
final class InviteReviewTeachers
{
    public function __construct(
        private readonly TeacherAccessQuery $teachers,
        private readonly InviteTeacherAccess $inviteTeacherAccess,
    ) {}

    /**
     * @return array{invited: int, failed: array<string, string>}
     */
    public function handle(CatalogReview $review, ?string $teacherId = null, ?User $actor = null): array
    {
        if (! TeacherAccessSettings::invitesOnValidation()) {
            return ['invited' => 0, 'failed' => []];
        }

        $actor ??= $review->validator;
        $invited = 0;
        $failed = [];

        foreach ($this->teachers->awaitingInvitation($review->department_id, $review->term->starts_on, $teacherId) as $teacher) {
            try {
                $invited += $this->inviteTeacherAccess->handle($teacher, $actor, unlessInvited: true, dispatch: 'catalog_validation.teacher_invitation') ? 1 : 0;
            } catch (ValidationException $exception) {
                $failed[$teacher->rfc] = (string) collect($exception->errors())->flatten()->first();
            }
        }

        if ($invited > 0 || $failed !== []) {
            activity()
                ->performedOn($review)
                ->causedBy($actor)
                ->event('teachers-invited')
                ->withProperties(['invited' => $invited, 'failed' => $failed])
                ->log('Invitó a '.($invited === 1 ? '1 docente' : "{$invited} docentes")." a activar su acceso al validar «{$review->title}»"
                    .match (count($failed)) {
                        0 => '',
                        1 => '; 1 no se pudo invitar',
                        default => '; '.count($failed).' no se pudieron invitar',
                    });
        }

        return ['invited' => $invited, 'failed' => $failed];
    }
}
