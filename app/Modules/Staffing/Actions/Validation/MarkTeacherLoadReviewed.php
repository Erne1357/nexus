<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Models\LoadTeacherReview;
use App\Modules\Staffing\Queries\TeacherLoadsBoardQuery;
use Illuminate\Support\Facades\DB;

/**
 * VC-07: el jefe o el JPD marcan revisada la carga del periodo de un docente para su departamento, con quién, cuándo y
 * los grupos que «Carga por docente» le cuenta hoy (TeacherLoadsBoardQuery::groupIdsOf). Marcar otra vez con los mismos
 * grupos no cambia nada; con otros, renueva la marca. Quién puede lo decide LoadTeacherReviewPolicy::review. No detiene
 * el cierre ni avisa a nadie.
 */
final class MarkTeacherLoadReviewed
{
    public function __construct(private readonly TeacherLoadsBoardQuery $board) {}

    public function handle(User $actor, Term $term, Department $department, Teacher $teacher): LoadTeacherReview
    {
        return DB::transaction(function () use ($actor, $term, $department, $teacher): LoadTeacherReview {
            $groupIds = $this->board->groupIdsOf($term, $teacher);
            $keys = ['teacher_id' => $teacher->getKey(), 'term_id' => $term->getKey(), 'department_id' => $department->getKey()];
            $review = LoadTeacherReview::query()->where($keys)->lockForUpdate()->first();

            if ($review !== null && $review->group_ids === $groupIds) {
                return $review;
            }

            // updateOrCreate crea con createOrFirst: si otra sesión gana la primera marca, la llave única decide y aquí se renueva.
            $review = LoadTeacherReview::query()->updateOrCreate($keys, ['group_ids' => $groupIds, 'reviewed_by' => $actor->getKey(), 'reviewed_at' => now()]);

            activity()
                ->performedOn($teacher)
                ->causedBy($actor)
                ->event('teacher_load_reviewed')
                ->withProperties(['term_id' => $term->getKey(), 'department_id' => $department->getKey(), 'group_ids' => $groupIds])
                ->log('Marcó revisada la carga de un docente');

            return $review;
        });
    }
}
