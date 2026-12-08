<?php

namespace App\Modules\Academic\Database\Factories;

use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Una equivalencia declarada y activa entre dos materias nuevas, en orden canónico. between() la pone entre dos
 * materias dadas (en el orden que sea).
 *
 * @extends Factory<SubjectEquivalence>
 */
#[UseModel(SubjectEquivalence::class)]
class SubjectEquivalenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'equivalent_subject_id' => Subject::factory(),
            'kind' => SubjectEquivalenceKind::Equivalent,
            'is_active' => true,
        ];
    }

    /**
     * El par queda en orden canónico, sea cual sea el orden en que se crearon las materias.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (SubjectEquivalence $equivalence): void {
            if (strcmp($equivalence->subject_id, $equivalence->equivalent_subject_id) > 0) {
                [$equivalence->subject_id, $equivalence->equivalent_subject_id] = [$equivalence->equivalent_subject_id, $equivalence->subject_id];
            }
        });
    }

    public function between(Subject $a, Subject $b): static
    {
        $ids = [$a->id, $b->id];
        sort($ids);

        return $this->state(['subject_id' => $ids[0], 'equivalent_subject_id' => $ids[1]]);
    }

    public function veto(): static
    {
        return $this->state(['kind' => SubjectEquivalenceKind::NotEquivalent]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
