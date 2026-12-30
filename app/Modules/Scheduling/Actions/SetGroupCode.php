<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Le pone a un grupo un nombre propio (GN-01, confirmado el 2 de diciembre de 2026; reglas-de-negocio.md, "Grupos y
 * horarios"): la clave que se escribe en lugar de la que calcula AssignGroupCode por la hora, y el grupo queda marcado
 * (`code_is_manual`) para que AssignGroupCode ya no la recalcule.
 *
 * Formato: mayúsculas y dígitos, de 1 a 6 caracteres (supuesto por confirmar). No la puede tener otro grupo no
 * cancelado de la misma materia y periodo (el índice `groups_code_unique` lo garantiza; aquí se vuelve un error legible).
 * No toca un grupo cancelado ni el de un departamento con la carga publicada (supuesto por confirmar, como AssignGroupCode).
 * Idempotente: si el grupo ya tiene esa clave puesta a mano, no hace nada. En una transacción con el mismo candado
 * consultivo de AssignGroupCode, deja en la bitácora la clave anterior y la nueva.
 */
final class SetGroupCode
{
    public const string FORMAT = '/^[A-Z0-9]{1,6}$/';

    public function __construct(private readonly RecordOfferEdit $offerEdit) {}

    /**
     * @throws ValidationException
     */
    public function handle(Group $group, string $code, ?User $actor = null): Group
    {
        $code = trim($code);

        if (preg_match(self::FORMAT, $code) !== 1) {
            throw ValidationException::withMessages(['code' => 'La clave del grupo lleva de 1 a 6 caracteres, solo mayúsculas y dígitos.']);
        }

        try {
            return $this->set($group, $code, $actor);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => "Otro grupo de la materia en el periodo ya tiene la clave {$code}."]);
        }
    }

    private function set(Group $group, string $code, ?User $actor): Group
    {
        return DB::transaction(function () use ($group, $code, $actor): Group {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["groups:{$group->term_id}:{$group->subject_id}"]);

            $group->setRawAttributes($group->newQuery()->lockForUpdate()->findOrFail($group->getKey())->getAttributes(), sync: true);

            if ($group->status === GroupStatus::Cancelled) {
                throw ValidationException::withMessages(['code' => 'Un grupo cancelado no cambia de clave.']);
            }

            if ($group->code === $code && $group->code_is_manual) {
                return $group;
            }

            $published = AcademicLoad::query()
                ->ofDepartment($group->term_id, $group->modality_id, $group->teachingDepartmentId())
                ->where('status', LoadStatus::Published)
                ->exists();

            if ($published) {
                throw ValidationException::withMessages(['code' => 'La carga del departamento está publicada: la clave del grupo ya no cambia.']);
            }

            $taken = Group::query()->active()
                ->where('term_id', $group->term_id)
                ->where('subject_id', $group->subject_id)
                ->whereKeyNot($group->getKey())
                ->where('code', $code)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages(['code' => "Otro grupo de la materia en el periodo ya tiene la clave {$code}."]);
            }

            $old = $group->code;
            $group->update(['code' => $code, 'code_is_manual' => true]);

            activity()
                ->causedBy($actor)
                ->performedOn($group)
                ->event(ActivityEvent::Updated)
                ->withChanges(['attributes' => ['code' => $code, 'code_is_manual' => true], 'old' => ['code' => $old]])
                ->log("Puso a mano la clave del grupo: de {$old} a {$code}");

            $this->offerEdit->handle($group, $old);

            return $group;
        });
    }
}
