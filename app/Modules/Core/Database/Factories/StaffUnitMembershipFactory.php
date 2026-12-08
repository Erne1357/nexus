<?php

namespace App\Modules\Core\Database\Factories;

use App\Modules\Core\Enums\MembershipSource;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Una persona nueva adscrita a una unidad nueva, a mano y activa.
 *
 * @extends Factory<StaffUnitMembership>
 */
#[UseModel(StaffUnitMembership::class)]
class StaffUnitMembershipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'org_unit_id' => OrgUnit::factory(),
            'source' => MembershipSource::Manual,
            'is_active' => true,
        ];
    }

    public function fromSii(): static
    {
        return $this->state(['source' => MembershipSource::Sii]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
