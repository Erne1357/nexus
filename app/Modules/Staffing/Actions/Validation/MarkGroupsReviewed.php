<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Queries\LoadChangesQuery;
use App\Modules\Staffing\Support\GroupFingerprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * VC-03: el jefe o el JPD marcan «revisados» uno o varios grupos de su departamento. Solo cuentan los grupos no
 * cancelados del departamento, periodo y modalidad; marcar uno ya marcado no cambia nada (idempotente, a lo más una
 * marca por grupo). Cada marca guarda la huella del grupo (VC-08, GroupFingerprint): si el grupo cambió después de
 * revisarlo («Cambió»), volver a marcarlo renueva la marca y su huella. Quién puede lo decide
 * StaffingPermission::LoadValidationDepartment. No cambia el estado de la carga (VC-04).
 */
final class MarkGroupsReviewed
{
    public function __construct(private readonly LoadChangesQuery $changes) {}

    /**
     * @param  list<string>  $groupIds
     * @return int cuántos grupos quedaron marcados ahora (los nuevos y los que se volvieron a marcar por haber cambiado)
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
                ->taughtBy($departmentId)
                ->whereIn('groups.id', $ids)
                ->with([
                    'subject' => fn ($query) => $query->withTrashed(),
                    'teacher' => fn ($query) => $query->withTrashed(),
                    'sessions' => fn ($query) => $query->where('is_active', true)->with('room:id,code'),
                ])
                ->get()
                ->keyBy(fn (Group $group): string => (string) $group->getKey());

            // Sin candado de filas (podía cruzarse con otra sesión): la llave única de group_id decide quién gana.
            $existing = LoadGroupReview::query()->whereIn('group_id', $valid->keys()->all())->get()->keyBy('group_id');
            $now = now();
            $new = [];
            $again = [];
            $changed = $this->changes->sinceReviews($existing, $valid);

            foreach ($valid as $groupId => $group) {
                $snapshot = json_encode(GroupFingerprint::of($group), JSON_THROW_ON_ERROR);
                $review = $existing->get($groupId);

                if ($review === null) {
                    $inserted = LoadGroupReview::query()->insertOrIgnore([
                        'group_id' => $groupId,
                        'reviewed_by' => $actor->getKey(),
                        'reviewed_at' => $now,
                        'snapshot' => $snapshot,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($inserted > 0) {
                        $new[] = $groupId;
                    }
                } elseif (isset($changed[$groupId])) {
                    $review->forceFill(['reviewed_by' => $actor->getKey(), 'reviewed_at' => $now, 'snapshot' => json_decode($snapshot, true)])->save();
                    $again[] = $groupId;
                }
            }

            if ($new !== []) {
                activity()
                    ->causedBy($actor)
                    ->event('load_groups_reviewed')
                    ->withProperties(['group_ids' => $new])
                    ->log('Marcó '.count($new).' grupos como revisados');
            }

            if ($again !== []) {
                activity()
                    ->causedBy($actor)
                    ->event('load_groups_reviewed_again')
                    ->withProperties(['group_ids' => $again])
                    ->log('Volvió a marcar '.count($again).' grupos como revisados después de que cambiaron');
            }

            return count($new) + count($again);
        });
    }
}
