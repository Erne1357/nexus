<?php

namespace App\Modules\Staffing\Database\Factories;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Models\LoadObservation;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Observación pendiente «Falta un grupo» (1) de una materia, sin grupo, de la carrera dada o de una nueva; el departamento
 * es el de la materia.
 *
 * @extends Factory<LoadObservation>
 */
#[UseModel(LoadObservation::class)]
class LoadObservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'term_id' => Term::factory(),
            'modality_id' => fn (): string => Modality::withTrashed()->where('code', 'PRES')->value('id') ?? Modality::factory()->create()->id,
            'career_id' => Career::factory(),
            'subject_id' => Subject::factory(),
            'department_id' => fn (array $attributes): string => Subject::query()->findOrFail($attributes['subject_id'])->department_id,
            'group_id' => null,
            'kind' => LoadObservationKind::MissingGroup,
            'quantity' => 1,
            'note' => null,
            'created_by' => User::factory(),
        ];
    }
}
