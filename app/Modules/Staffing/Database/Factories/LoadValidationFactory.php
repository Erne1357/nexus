<?php

namespace App\Modules\Staffing\Database\Factories;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Models\LoadValidation;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Validación de la carga de una carrera, en Presencial, con un resumen vacío. `forDepartment()` la hace de un departamento.
 *
 * @extends Factory<LoadValidation>
 */
#[UseModel(LoadValidation::class)]
class LoadValidationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'term_id' => Term::factory(),
            'modality_id' => fn (): string => Modality::withTrashed()->where('code', 'PRES')->value('id') ?? Modality::factory()->create()->id,
            'scope' => LoadValidationScope::Career,
            'career_id' => Career::factory(),
            'department_id' => null,
            'validated_by' => User::factory(),
            'validated_at' => now(),
            'summary' => [],
        ];
    }

    public function forCareer(Career $career): static
    {
        return $this->state(['scope' => LoadValidationScope::Career, 'career_id' => $career->id, 'department_id' => null]);
    }

    public function forDepartment(Department $department): static
    {
        return $this->state(['scope' => LoadValidationScope::Department, 'career_id' => null, 'department_id' => $department->id]);
    }
}
