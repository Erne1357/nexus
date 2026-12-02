<?php

namespace App\Modules\Staffing\Database\Factories;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Models\LoadGroupReview;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Marca de revisado de un grupo, de hoy.
 *
 * @extends Factory<LoadGroupReview>
 */
#[UseModel(LoadGroupReview::class)]
class LoadGroupReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group_id' => Group::factory(),
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ];
    }
}
