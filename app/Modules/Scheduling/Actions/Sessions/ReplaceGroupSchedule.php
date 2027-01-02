<?php

namespace App\Modules\Scheduling\Actions\Sessions;

use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Rules\SessionRules;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\SessionCandidate;
use Illuminate\Validation\ValidationException;

/**
 * El «Guardar» del cajón del grupo en el editor de horarios (D4, «Cajón del grupo», confirmado el 16 de diciembre de
 * 2026; reglas-de-negocio.md, "Editor de horarios"): escribe de una vez el horario completo de un grupo, un renglón por
 * horario (días, inicio, fin y tipo), con un salón para todas sus sesiones. No sabe de puestos: quién acomoda lo decide
 * la pantalla con GroupPolicy::editSessions, y quién pone el salón, con GroupPolicy::assignRoom.
 *
 * Con `$room`, todas las sesiones quedan en ese salón. Sin él, cada renglón conserva el salón que trae (`room_id`; el
 * cajón manda el que el horario ya tenía, ScheduleEditorQuery::scheduleRows) o va sin salón.
 *
 * Antes de escribir pregunta al validador por el horario completo (ScheduleValidator::checkGroupSessions, con una foto
 * nueva): si un día choca con el docente (HC-01) o con el salón (HC-02) no escribe nada y da su mensaje, que nombra el
 * día. Lo demás es de ReplaceGroupSessions, en una transacción: grupo sin cancelar con la carga editable
 * (LoadEditability), HC-04, salones del campus y activos, une las sesiones que se pegan, conserva las que ya están igual,
 * deja los préstamos (HC-10) de cada salón y día que tocó al tamaño de sus sesiones (SyncSessionLoans: un salón de otro
 * departamento pide su préstamo; el dueño lo decide día por día), una bitácora (`sessions_replaced`, con el horario de
 * antes y de después) y GroupScheduleChanged después del commit. Las exclusiones de la base siguen de respaldo si otro
 * editor gana la carrera. Sin cambios no escribe, no registra ni avisa.
 */
final class ReplaceGroupSchedule
{
    /** De dónde viene el horario, para la bitácora. */
    public const string ORIGIN = 'desde el cajón del grupo';

    public function __construct(
        private readonly ReplaceGroupSessions $replace,
        private readonly ScheduleValidator $validator,
        private readonly SessionRules $rules,
    ) {}

    /**
     * @param  list<array{days: list<int>, starts_at: string, ends_at: string, kind: SessionKind, room_id?: ?string}>  $rows
     *
     * @throws ValidationException
     */
    public function handle(Group $group, array $rows, ?Room $room, User $actor): GroupScheduleResult
    {
        $candidates = self::candidates($rows, $room);

        if ($candidates === []) {
            throw ValidationException::withMessages(['schedule' => 'Marque al menos un día.']);
        }

        $this->validator->forget();
        $this->rules->ensureNoOverlaps($this->validator->checkGroupSessions($group, $candidates), null);

        $result = $this->replace->handle([$group->id => $candidates], $actor, self::ORIGIN);
        $this->validator->forget();

        return new GroupScheduleResult(isset($result['groups'][$group->id]), $result['loans_requested'], $result['loans_blocked']);
    }

    /**
     * Una sesión por cada día de cada renglón (un día repetido en el renglón cuenta una vez).
     *
     * @param  list<array{days: list<int>, starts_at: string, ends_at: string, kind: SessionKind, room_id?: ?string}>  $rows
     * @return list<SessionCandidate>
     */
    public static function candidates(array $rows, ?Room $room): array
    {
        $candidates = [];

        foreach ($rows as $row) {
            foreach (array_values(array_unique(array_map(intval(...), $row['days']))) as $day) {
                $candidates[] = new SessionCandidate($day, $row['starts_at'], $row['ends_at'], $room?->id ?? ($row['room_id'] ?? null), $row['kind']);
            }
        }

        return $candidates;
    }
}
