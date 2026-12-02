<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Models\LoadGroupReview;
use Illuminate\Support\Facades\DB;

/**
 * VC-03: quita la marca de «revisado» de un grupo. Sin marca no hace nada. Quién puede lo decide
 * StaffingPermission::LoadValidationDepartment.
 */
final class UnmarkGroupReviewed
{
    public function handle(User $actor, Group $group): void
    {
        DB::transaction(function () use ($actor, $group): void {
            $deleted = LoadGroupReview::query()->where('group_id', $group->getKey())->delete();

            if ($deleted > 0) {
                activity()
                    ->performedOn($group)
                    ->causedBy($actor)
                    ->event('load_group_unreviewed')
                    ->log('Quitó la marca de revisado de un grupo');
            }
        });
    }
}
