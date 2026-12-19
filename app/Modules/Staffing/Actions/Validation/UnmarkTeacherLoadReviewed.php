<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Models\LoadTeacherReview;
use Illuminate\Support\Facades\DB;

/**
 * VC-07: quita la marca de revisada de la carga de un docente en un departamento; vuelve a «Por revisar». La bitácora
 * guarda los grupos, quién y cuándo de la marca borrada. Sin marca no hace nada. Quién puede lo decide
 * LoadTeacherReviewPolicy::review.
 */
final class UnmarkTeacherLoadReviewed
{
    public function handle(User $actor, Term $term, Department $department, Teacher $teacher): void
    {
        DB::transaction(function () use ($actor, $term, $department, $teacher): void {
            $review = LoadTeacherReview::query()
                ->where('teacher_id', $teacher->getKey())
                ->where('term_id', $term->getKey())
                ->where('department_id', $department->getKey())
                ->lockForUpdate()
                ->first();

            if ($review === null) {
                return;
            }

            $review->delete();

            // Sin el renglón, la bitácora es la única constancia de la marca: sus grupos, quién y cuándo.
            activity()
                ->performedOn($teacher)
                ->causedBy($actor)
                ->event('teacher_load_unreviewed')
                ->withProperties([
                    'term_id' => $term->getKey(),
                    'department_id' => $department->getKey(),
                    'group_ids' => $review->group_ids,
                    'reviewed_by' => $review->reviewed_by,
                    'reviewed_at' => $review->reviewed_at->toIso8601String(),
                ])
                ->log('Quitó la marca de revisada de la carga de un docente');
        });
    }
}
