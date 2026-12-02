<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Models\LoadObservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VC-02: el coordinador retira una observación suya mientras siga pendiente; deja de verse para todos, pero el renglón
 * queda. Quién puede lo decide LoadObservationPolicy::update.
 */
final class WithdrawLoadObservation
{
    /**
     * @throws ValidationException
     */
    public function handle(LoadObservation $observation, User $actor): LoadObservation
    {
        return DB::transaction(function () use ($observation, $actor): LoadObservation {
            $fresh = LoadObservation::query()->lockForUpdate()->findOrFail($observation->getKey());

            if (! $fresh->isPending()) {
                throw ValidationException::withMessages(['observation' => $fresh->resolved_at !== null ? 'La observación ya fue atendida.' : 'Ya la retiraste.']);
            }

            $fresh->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->getKey()]);

            activity()
                ->performedOn($fresh)
                ->causedBy($actor)
                ->event('load_observation_withdrawn')
                ->log('Retiró una observación de la carga');

            $observation->setRawAttributes($fresh->getAttributes(), sync: true);

            return $observation;
        });
    }
}
