<?php

namespace App\Modules\Core\Database\Factories;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * El estado de un choque en la base global; `forDepartment()` lo vuelve una excepción de departamento.
 *
 * @extends Factory<RuleSetting>
 */
#[UseModel(RuleSetting::class)]
class RuleSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rule' => 'HC-03',
            'department_id' => null,
            'state' => RuleState::Blocks,
            'reason' => fake()->sentence(),
            'updated_by' => User::factory(),
        ];
    }

    public function forDepartment(OrgUnit|string $department): static
    {
        return $this->state(['department_id' => $department instanceof OrgUnit ? $department->id : $department]);
    }

    public function withState(RuleState $state): static
    {
        return $this->state(['state' => $state]);
    }
}
