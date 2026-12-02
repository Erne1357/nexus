<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Models\LoadGroupReview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * VC-03: el jefe o el JPD marcan «revisados» uno o varios grupos de su departamento. Solo cuentan los grupos no
 * cancelados del departamento, periodo y modalidad; marcar uno ya marcado no cambia nada (idempotente, a lo más una
 * marca por grupo). Quién puede lo decide StaffingPermission::LoadValidationDepartment. No cambia el estado de la
 * carga (VC-04).
 */
final class MarkGroupsReviewed
{
    /**
     * @param  list<string>  $groupIds
     * @return int cuántos grupos quedaron marcados ahora
     */
    public function handle(User $actor, string $termId, string $modalityId, string $departmentId, array $groupIds): int
    {
        $ids = array_values(array_unique(array_filter($groupIds, fn ($id): bool => is_string($id) && Str::isUuid($id))));

        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($actor, $termId, $modalityId, $departmentId, $ids): int {
            $valid = Group::query()->active()
                ->where('groups.term_id', $termId)
                ->where('groups.modality_id', $modalityId)
                ->where('groups.department_id', $departmentId)
                ->whereIn('groups.id', $ids)
                ->lockForUpdate()
                ->pluck('groups.id')
                ->all();

            $marked = LoadGroupReview::query()->whereIn('group_id', $valid)->pluck('group_id')->all();
            $new = array_values(array_diff($valid, $marked));

            foreach ($new as $groupId) {
                LoadGroupReview::query()->create(['group_id' => $groupId, 'reviewed_by' => $actor->getKey(), 'reviewed_at' => now()]);
            }

            if ($new !== []) {
                activity()
                    ->causedBy($actor)
                    ->event('load_groups_reviewed')
                    ->withProperties(['group_ids' => $new])
                    ->log('Marcó '.count($new).' grupos como revisados');
            }

            return count($new);
        });
    }
}
