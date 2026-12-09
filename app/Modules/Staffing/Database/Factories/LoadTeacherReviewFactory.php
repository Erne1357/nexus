<?php

namespace App\Modules\Staffing\Database\Factories;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Models\LoadTeacherReview;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Marca de revisada de la carga de un docente, de hoy y sin grupos.
 *
 * @extends Factory<LoadTeacherReview>
 */
#[UseModel(LoadTeacherReview::class)]
class LoadTeacherReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'teacher_id' => Teacher::factory(),
            'term_id' => Term::factory(),
            'department_id' => Department::factory(),
            'group_ids' => [],
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ];
    }
}
