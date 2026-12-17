<?php

namespace App\Modules\Scheduling\Actions\Sessions;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Rules\ContiguousSessions;
use App\Modules\Scheduling\Rules\LoadEditability;
use App\Modules\Scheduling\Rules\SessionRules;
use App\Modules\Scheduling\Validation\Minutes;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\SessionCandidate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coloca una sesión sin salón en un grupo desde el editor de horarios (tarea 3.5); el salón se asigna después (3.7).
 * No sabe de puestos: quién acomoda lo decide la pantalla con GroupPolicy::editSessions.
 *
 * En una transacción relee con bloqueo el grupo y sus sesiones del día y aplica SessionRules: grupo sin cancelar,
 * carga editable, HC-04 y sin encimarse con otra sesión del grupo. Pregunta al validador, con una foto leída después
 * del bloqueo, si la candidata empalma al docente (HC-01) y la rechaza con su mensaje; las demás reglas duras no la
 * detienen (confirmado el 7 de noviembre de 2026). Si queda pegada a una sesión del grupo del mismo tipo y sin salón,
 * se unen: la que existía se extiende (la de antes, si hay dos) y la otra se borra. Escribe en un savepoint: si otra
 * sesión gana la carrera, la exclusión de la base se traduce al mismo mensaje. Deja la bitácora en el grupo
 * (`session_placed`, con la sesión absorbida en `absorbed`) y avisa con GroupScheduleChanged después del commit, salvo
 * con `$announce` en false: quien coloca varias a la vez (PlaceGroupPattern) avisa una sola vez al final, porque cada
 * aviso recalcula los choques, la clave y el ranking. Devuelve la sesión y las violaciones del grupo con la foto de
 * después de guardar.
 */
final class PlaceGroupSession
{
    public function __construct(
        private readonly SessionRules $rules,
        private readonly ScheduleValidator $validator,
        private readonly LoadEditability $editability,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Group $group, int $day, string $startsAt, string $endsAt, SessionKind $kind, User $actor, bool $announce = true): SessionResult
    {
        $startsAt = $this->rules->time($startsAt);
        $endsAt = $this->rules->time($endsAt);

        $placed = $this->editability->guard(fn (): array => DB::transaction(function () use ($group, $day, $startsAt, $endsAt, $kind, $actor, $announce): array {
            $this->editability->lockLoad($group);
            $group = Group::query()->lockForUpdate()->findOrFail($group->getKey());

            $this->rules->ensureEditable($group);
            $this->rules->ensureWithinWindow($group, $day, $startsAt, $endsAt);

            $sameDay = $group->sessions()->where('day', $day)->lockForUpdate()->get();
            $this->rules->ensureNoOwnOverlap($group, $sameDay, $startsAt, $endsAt);

            $this->validator->forget();
            $this->rules->ensureNoOverlaps($this->validator->checkSession($group, new SessionCandidate($day, $startsAt, $endsAt, null, $kind)), null);

            [$before, $after] = ContiguousSessions::around($sameDay, $startsAt, $endsAt, $kind, null);
            $kept = $before ?? $after;
            $old = $kept === null ? null : SessionRules::snapshot($kept);
            $absorbed = $before !== null && $after !== null ? SessionRules::absorbed($after) : [];

            try {
                $session = DB::transaction(function () use ($group, $day, $startsAt, $endsAt, $kind, $before, $after, $kept): GroupSession {
                    if ($kept === null) {
                        return $group->sessions()->create(['day' => $day, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'kind' => $kind]);
                    }

                    if ($before !== null && $after !== null) {
                        $after->delete();
                    }

                    $kept->update(['starts_at' => $before?->starts_at ?? $startsAt, 'ends_at' => $after?->ends_at ?? $endsAt]);

                    return $kept;
                });
            } catch (QueryException $exception) {
                throw $this->rules->overlapTaken($exception, $group, $day, $startsAt, $endsAt, null);
            }

            $session->refresh();
            $label = SessionRules::label($group);

            activity()
                ->causedBy($actor)
                ->performedOn($group)
                ->event('session_placed')
                ->withChanges(array_filter(['attributes' => SessionRules::snapshot($session), 'old' => $old]))
                ->withProperties(array_filter(['absorbed' => $absorbed]))
                ->log("Colocó una sesión de {$label} el ".Minutes::dayName($day).' de '.Minutes::labelOf($startsAt).' a '.Minutes::labelOf($endsAt));

            if ($announce) {
                GroupScheduleChanged::dispatch($group);
            }

            return [$session, $group];
        }));

        [$session, $group] = $placed;
        $this->validator->forget();

        return new SessionResult($session, $this->validator->validateGroup($group));
    }
}
