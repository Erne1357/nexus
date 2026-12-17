<?php

namespace App\Modules\Scheduling\Actions\Sessions;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Rules\SessionRules;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coloca un grupo por patrón desde el editor de horarios (D3, «Colocar por patrón», confirmado el 16 de diciembre de
 * 2026; reglas-de-negocio.md, "Editor de horarios"): un bloque del perfil de su modalidad en cada día marcado, todos a
 * la misma hora (PS-01, PS-02). No sabe de puestos: quién acomoda lo decide la pantalla con GroupPolicy::editSessions.
 *
 * Cada día pasa por PlaceGroupSession (grupo y carga editables, HC-04, sin encimarse con el mismo grupo, HC-01 y HC-02,
 * unión con los bloques pegados y bitácora `session_placed`) con el tipo que sigue: teoría hasta
 * cubrir la de la materia y luego práctica (PS-05), contado con lo que de verdad quedó, así que un día saltado no cuenta.
 * Un día que no se guarda se salta con el mensaje de su ValidationException y los demás se guardan; si ninguno cabe, no
 * queda nada. Todo va en una transacción y cada día en su savepoint: un día que falla (también un deadlock que
 * LoadEditability traduce) se deshace solo, y cualquier otra falla deshace el patrón entero. El patrón no agrega
 * bitácora propia: cada sesión deja la suya. Avisa GroupScheduleChanged una sola vez, después del commit y solo si
 * colocó algo: cada aviso recalcula los choques del periodo, la clave del grupo y el ranking de Staffing, y uno por día
 * multiplicaba ese trabajo (con la cola síncrona, unos 0.65 s por aviso).
 */
final class PlaceGroupPattern
{
    public function __construct(
        private readonly PlaceGroupSession $place,
        private readonly SessionRules $rules,
    ) {}

    /**
     * @param  list<int>  $days
     *
     * @throws ValidationException si la hora no es válida
     */
    public function handle(Group $group, array $days, string $startsAt, User $actor): PatternResult
    {
        $startsAt = $this->rules->time($startsAt);
        $endsAt = $this->rules->blockEnd($group, $startsAt);
        $days = array_values(array_unique(array_map(intval(...), $days)));
        sort($days);

        return DB::transaction(function () use ($group, $days, $startsAt, $endsAt, $actor): PatternResult {
            $group->loadMissing(['subject' => fn (Relation $query) => $query->withTrashed()]);
            // Una sola vez: sin carga editable cada día fallaría con el mismo motivo.
            $this->rules->ensureEditable($group);
            $sessions = [];
            $skipped = [];
            $validation = null;

            foreach ($days as $day) {
                $kind = SessionRules::nextKind($group->load('sessions'));

                try {
                    $result = DB::transaction(fn (): SessionResult => $this->place->handle($group, $day, $startsAt, $endsAt, $kind, $actor, announce: false));
                } catch (ValidationException $exception) {
                    $skipped[$day] = (string) collect($exception->errors())->flatten()->first();

                    continue;
                }

                $sessions[$day] = $result->session;
                $validation = $result->validation;
            }

            if ($sessions !== []) {
                GroupScheduleChanged::dispatch($group->unsetRelation('sessions'));
            }

            return new PatternResult(array_keys($sessions), $skipped, $sessions, $validation);
        });
    }
}
