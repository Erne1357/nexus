<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\RecipientsQuery;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Notifications\LoadObservationResolved;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VC-02: el jefe o el JPD del departamento atienden una observación pendiente, con una nota opcional de hasta 500
 * caracteres. Avisa a quien la hizo, solo por la campana (VC-S4). Quién puede lo decide LoadObservationPolicy::resolve.
 */
final class ResolveLoadObservation
{
    public function __construct(private readonly RecipientsQuery $recipients) {}

    /**
     * @throws ValidationException
     */
    public function handle(LoadObservation $observation, User $actor, ?string $note): LoadObservation
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);

        if ($note !== null && mb_strlen($note) > 500) {
            throw ValidationException::withMessages(['note' => 'La nota no puede pasar de 500 caracteres.']);
        }

        return DB::transaction(function () use ($observation, $actor, $note): LoadObservation {
            $fresh = LoadObservation::query()->lockForUpdate()->findOrFail($observation->getKey());

            if (! $fresh->isPending()) {
                throw ValidationException::withMessages(['observation' => $fresh->withdrawn_at !== null ? 'La coordinación retiró la observación.' : 'La observación ya fue atendida.']);
            }

            $fresh->update(['resolved_at' => now(), 'resolved_by' => $actor->getKey(), 'resolution_note' => $note]);

            activity()
                ->performedOn($fresh)
                ->causedBy($actor)
                ->event('load_observation_resolved')
                ->log('Atendió una observación de la carga');

            $fresh->loadMissing(['subject' => fn ($query) => $query->withTrashed(), 'author']);
            $this->notifyAuthor($fresh, $actor);

            $observation->setRawAttributes($fresh->getAttributes(), sync: true);

            return $observation;
        });
    }

    /**
     * El aviso va al puesto de coordinación con el que el autor valida esa carrera (así al abrirlo la página lo deja
     * pasar); si ya no lo tiene, no se avisa.
     */
    private function notifyAuthor(LoadObservation $observation, User $actor): void
    {
        $author = $observation->author;

        if ($author === null) {
            return;
        }

        $target = Target::of(campus: Campus::query()->where('is_active', true)->pluck('id')->all(), modality: (string) $observation->modality_id, career: (string) $observation->career_id);
        $holder = collect($this->recipients->holders(StaffingPermission::LoadValidationCareer, $target))
            ->first(fn (array $holder): bool => (string) $holder['user']->getKey() === (string) $author->getKey());

        if ($holder === null) {
            return;
        }

        $author->notify((new LoadObservationResolved(
            (string) $observation->term_id,
            (string) $observation->modality_id,
            (string) $observation->subject?->name,
            (string) $actor->name,
        ))->addressedTo($holder['role'], $holder['scope']));
    }
}
