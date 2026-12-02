<?php

namespace App\Modules\Faculty\Actions;

use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Events\TeacherUpdated;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Da de baja a un docente o lo reactiva (confirmado el 30 de octubre de 2026): la baja desactiva su usuario, salvo
 * que sea admin, y termina sus jefaturas vigentes; reactivarlo devuelve su usuario. Eso lo hace SyncTeacherAccess,
 * que esta Action llama en la misma transacción. Quién puede lo decide TeacherPolicy (`deactivate`).
 *
 * Vuelve a leer al docente con bloqueo; si ya estaba en ese estado, no escribe, no registra ni avisa. Si cambia,
 * deja en la bitácora el estado anterior y el nuevo y, después del commit, avisa con TeacherUpdated. Deja el
 * docente leído en `$teacher`.
 *
 * `$reason` solo vale al dar de baja y es de DisableTeacher (CV19): queda en `deactivation_reason`. Reactivar, y toda
 * otra baja, lo dejan nulo.
 */
final class SetTeacherActive
{
    public function __construct(private readonly SyncTeacherAccess $syncTeacherAccess) {}

    public function handle(Teacher $teacher, bool $active, ?TeacherDeactivationReason $reason = null): Teacher
    {
        return DB::transaction(function () use ($teacher, $active, $reason): Teacher {
            $teacher->setRawAttributes($teacher->newQuery()->lockForUpdate()->findOrFail($teacher->getKey())->getAttributes(), sync: true);

            if ($teacher->is_active === $active) {
                return $teacher;
            }

            $reason = $active ? null : $reason;
            $old = ['is_active' => ! $active];
            $new = ['is_active' => $active];

            if ($teacher->deactivation_reason !== $reason) {
                $old['deactivation_reason'] = $teacher->deactivation_reason?->value;
                $new['deactivation_reason'] = $reason?->value;
            }

            $teacher->forceFill(['is_active' => $active, 'deactivation_reason' => $reason])->save();

            activity()
                ->performedOn($teacher)
                ->event(ActivityEvent::Updated)
                ->withChanges(['attributes' => $new, 'old' => $old])
                ->log(($active ? 'Reactivó al docente ' : 'Dio de baja al docente ').$teacher->rfc);

            $this->syncTeacherAccess->handle($teacher);

            TeacherUpdated::dispatch($teacher, array_keys($new), auth()->user());

            return $teacher;
        });
    }
}
