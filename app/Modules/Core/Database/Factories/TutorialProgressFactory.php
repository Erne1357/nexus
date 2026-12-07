<?php

namespace App\Modules\Core\Database\Factories;

use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Models\TutorialProgress;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * El avance de un usuario cualquiera en la presentación, empezada.
 *
 * @extends Factory<TutorialProgress>
 */
#[UseModel(TutorialProgress::class)]
class TutorialProgressFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tutorial' => 'presentacion',
            'status' => TutorialStatus::Started,
            'step' => 1,
            'started_at' => now(),
        ];
    }
}
