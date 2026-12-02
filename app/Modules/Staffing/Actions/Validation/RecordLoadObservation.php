<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Queries\CareerLoadQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VC-02: el coordinador observa la carga de su carrera. La observación queda dirigida al departamento de la materia
 * (le llega al jefe y al JPD de ese departamento) y pendiente hasta que la retire su autor o el departamento la
 * atienda. «Falta la materia» solo para una materia del plan que no tiene grupo, y sin grupo; «Cambiar lugares» puede
 * ir sin grupo (todos los de la materia). Quién puede lo decide LoadObservationPolicy::update; el estado de la carga no
 * importa (VC-04).
 */
final class RecordLoadObservation
{
    use ValidatesObservation;

    public function __construct(private readonly CareerLoadQuery $careerLoad) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $actor, string $termId, string $modalityId, Career $career, Subject $subject, ?Group $group, LoadObservationKind $kind, ?int $quantity, ?string $note): LoadObservation
    {
        [$quantity, $note] = $this->cleanKindFields($kind, $quantity, $note);

        if ($kind === LoadObservationKind::MissingSubject) {
            if ($group !== null) {
                throw ValidationException::withMessages(['kind' => 'Una materia que falta no lleva grupo.']);
            }

            if (! $this->careerLoad->missingSubjects($termId, $modalityId, (string) $career->getKey())->contains('id', $subject->getKey())) {
                throw ValidationException::withMessages(['kind' => 'Esa materia no falta: ya tiene grupo o no es de los planes activos de la carrera.']);
            }
        }

        if ($group !== null && $group->status === GroupStatus::Cancelled) {
            throw ValidationException::withMessages(['group' => 'El grupo está cancelado.']);
        }

        if ($group !== null && ! ($group->subject_id === $subject->getKey()
            && $group->owner_career_id === $career->getKey()
            && $group->term_id === $termId
            && $group->modality_id === $modalityId)) {
            throw ValidationException::withMessages(['group' => 'El grupo no es de esa materia en la carga de la carrera.']);
        }

        return DB::transaction(function () use ($actor, $termId, $modalityId, $career, $subject, $group, $kind, $quantity, $note): LoadObservation {
            $observation = LoadObservation::query()->create([
                'term_id' => $termId,
                'modality_id' => $modalityId,
                'career_id' => $career->getKey(),
                'department_id' => $subject->department_id,
                'subject_id' => $subject->getKey(),
                'group_id' => $group?->getKey(),
                'kind' => $kind,
                'quantity' => $quantity,
                'note' => $note,
                'created_by' => $actor->getKey(),
            ]);

            activity()
                ->performedOn($observation)
                ->causedBy($actor)
                ->event('load_observation_recorded')
                ->withProperties(['career_id' => $career->getKey(), 'subject_id' => $subject->getKey(), 'department_id' => $subject->department_id, 'group_id' => $group?->getKey(), 'kind' => $kind->value, 'quantity' => $quantity])
                ->log("Observó {$subject->code} en la carga de {$career->code}: {$kind->label()}");

            return $observation;
        });
    }
}
