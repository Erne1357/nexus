<?php

namespace App\Modules\Facilities\Database\Factories;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Models\MapPublication;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Publicación vacía, no viva, sin quien la publicó.
 *
 * @extends Factory<MapPublication>
 */
#[UseModel(MapPublication::class)]
class MapPublicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'campus_id' => Campus::factory(),
            'hash' => fake()->unique()->regexify('[0-9a-f]{16}'),
            'payload' => '{}',
            'published_by' => null,
            'is_live' => false,
        ];
    }

    public function live(): static
    {
        return $this->state(['is_live' => true]);
    }
}
