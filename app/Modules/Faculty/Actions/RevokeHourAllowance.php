<?php

namespace App\Modules\Faculty\Actions;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Events\HourAllowanceChanged;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherHourAllowance;
use Illuminate\Support\Facades\DB;

/**
 * Quita las horas autorizadas de un docente en un periodo (SEL-12): el límite de HC-08 vuelve a ser su base más la
 * tolerancia. La llama Staffing al regresar una selección a borrador (ResetSelectionToDraft), para deshacer lo que la
 * selección autorizó; quién puede lo decide quien la llama.
 *
 * En una transacción bloquea al docente y la fila, la borra (no es catálogo; la historia queda en la bitácora
 * `hour_allowance_revoked`, con las horas y las dos razones) y, después del commit, avisa con HourAllowanceChanged, igual
 * que GrantHourAllowance. Si la fila ya no existe no hace nada.
 */
final class RevokeHourAllowance
{
    public function handle(TeacherHourAllowance $allowance, string $reason, User $actor): void
    {
        DB::transaction(function () use ($allowance, $reason, $actor): void {
            $teacher = Teacher::withTrashed()->lockForUpdate()->findOrFail($allowance->teacher_id);
            $locked = TeacherHourAllowance::query()->lockForUpdate()->find($allowance->getKey());

            if ($locked === null) {
                return;
            }

            $locked->delete();

            activity()
                ->performedOn($teacher)
                ->causedBy($actor)
                ->event('hour_allowance_revoked')
                ->withProperties([
                    'teacher_id' => $teacher->getKey(),
                    'term_id' => $locked->term_id,
                    'hours' => $locked->hours,
                    'granted_reason' => $locked->reason,
                    'granted_at' => $locked->granted_at?->toIso8601String(),
                    'reason' => $reason,
                ])
                ->log("Quitó las {$locked->hours} h autorizadas a {$teacher->name}");

            HourAllowanceChanged::dispatch($locked);
        });
    }
}
