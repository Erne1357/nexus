<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use Illuminate\Support\Facades\DB;

/**
 * GD-01: un grupo pasó a otro departamento que lo imparte. Lo de la validación de la carga dirigido al departamento de
 * antes sigue al grupo (supuesto por confirmar):
 * - sus observaciones pendientes (VC-02) pasan al departamento nuevo, que es el que ahora lo atiende; las atendidas se
 *   quedan con el de antes (es quien las atendió);
 * - su marca de «revisado» (VC-03) se quita: la puso el departamento de antes y el nuevo no lo ha revisado.
 * Corre dentro de la transacción del cambio (GroupTeachingDepartmentMoved) y deja la bitácora si movió algo.
 */
final class FollowGroupTeachingDepartment
{
    public function handle(string $groupId, string $fromDepartmentId, string $toDepartmentId, ?string $actorId): void
    {
        DB::transaction(function () use ($groupId, $fromDepartmentId, $toDepartmentId, $actorId): void {
            $observations = LoadObservation::query()->pending()
                ->where('group_id', $groupId)
                ->where('department_id', '<>', $toDepartmentId)
                ->pluck('id')
                ->all();

            if ($observations !== []) {
                LoadObservation::query()->whereKey($observations)->update(['department_id' => $toDepartmentId]);
            }

            $unmarked = LoadGroupReview::query()->where('group_id', $groupId)->delete();

            if ($observations === [] && $unmarked === 0) {
                return;
            }

            activity()
                ->causedBy($actorId)
                ->event('load_group_followed_teaching_department')
                ->withProperties(['group_id' => $groupId, 'from_department_id' => $fromDepartmentId, 'to_department_id' => $toDepartmentId, 'observation_ids' => $observations, 'review_removed' => $unmarked > 0])
                ->log('Pasó '.count($observations).' observaciones pendientes del grupo al departamento que lo imparte'.($unmarked > 0 ? ' y quitó su marca de revisado' : ''));
        });
    }
}
