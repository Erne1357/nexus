<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Models\LoadObservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VC-02: el coordinador corrige el tipo, la cantidad o la nota de una observación suya mientras siga pendiente. Quién
 * puede lo decide LoadObservationPolicy::update.
 */
final class UpdateLoadObservation
{
    use ValidatesObservation;

    /**
     * @throws ValidationException
     */
    public function handle(LoadObservation $observation, User $actor, LoadObservationKind $kind, ?int $quantity, ?string $note): LoadObservation
    {
        [$quantity, $note] = $this->cleanKindFields($kind, $quantity, $note);

        return DB::transaction(function () use ($observation, $actor, $kind, $quantity, $note): LoadObservation {
            $fresh = LoadObservation::query()->lockForUpdate()->findOrFail($observation->getKey());

            if (! $fresh->isPending()) {
                throw ValidationException::withMessages(['observation' => $fresh->resolved_at !== null ? 'La observación ya fue atendida.' : 'Ya la retiraste.']);
            }

            if ($kind === LoadObservationKind::MissingSubject && $fresh->group_id !== null) {
                throw ValidationException::withMessages(['kind' => 'Una materia que falta no lleva grupo.']);
            }

            $fresh->update(['kind' => $kind, 'quantity' => $quantity, 'note' => $note]);

            activity()
                ->performedOn($fresh)
                ->causedBy($actor)
                ->event('load_observation_updated')
                ->withProperties(['kind' => $kind->value, 'quantity' => $quantity])
                ->log("Corrigió una observación: {$kind->label()}");

            $observation->setRawAttributes($fresh->getAttributes(), sync: true);

            return $observation;
        });
    }
}
