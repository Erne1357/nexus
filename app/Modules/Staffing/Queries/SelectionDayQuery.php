<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * SEL-30 «Turnos del día» (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): la línea de tiempo
 * de un día (local) de una selección publicada, para que el admin opere ese día.
 *
 * - `turns`: los turnos del día en orden de hora; un turno es un inicio y un fin, con sus docentes por lugar (un empate es
 *   un solo turno). Cada uno dice si está en curso (`now`), si ya pasó (`past`) y con qué docentes de otros turnos se
 *   encima (`overlaps`): los turnos pueden encimarse (SEL-25, SEL-28; decisión del usuario del 8 de diciembre de 2026).
 * - Cada docente (`rows`, de todos los días, para «Intercambiar con…»): su estado, si está en su turno ahora por su
 *   propio inicio y fin (no SelectionTurnQuery::currentEntry, que da uno solo), si su turno ya pasó, los grupos y las
 *   horas que lleva (los del monitor, SelectionMonitorQuery) y su acceso: invitación, credenciales (CF-11), último
 *   acceso, si debe cambiar su contraseña, si ya eligió la suya y por qué no se le pueden mandar credenciales.
 * - `days`: los días con turnos; `day`: el pedido si tiene turnos, si no hoy si tiene, el siguiente con turnos o el
 *   último; `free_at`: el fin del último turno del día (el atajo «Al final de hoy»).
 *
 * Las consultas del monitor más dos (docentes y usuarios), sin importar cuántos docentes haya.
 *
 * @phpstan-type Access array{has_user: bool, email: ?string, has_password: bool, own_password: bool, must_change: bool, invited_at: ?CarbonInterface, credentials_at: ?CarbonInterface, login_at: ?CarbonInterface, blocker: ?string}
 * @phpstan-type Row array{entry: SelectionEntry, name: string, position: int, state: string, in_turn: bool, passed: bool, hours: int, groups: list<string>, access: Access}
 * @phpstan-type Turn array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, minutes: int, now: bool, past: bool, overlaps: list<string>, teachers: list<Row>}
 */
final class SelectionDayQuery
{
    public function __construct(private readonly SelectionMonitorQuery $monitor) {}

    /**
     * @param  string  $day  Y-m-d en la zona de la app; vacío o sin turnos, el día por omisión
     * @return array{day: string, days: list<string>, turns: list<Turn>, free_at: ?CarbonImmutable, rows: list<Row>}
     */
    public function for(Selection $selection, string $day, CarbonImmutable $now): array
    {
        $zone = config('app.timezone');
        $firstRound = in_array($selection->status, [SelectionStatus::Published, SelectionStatus::Running], true);
        $timed = collect($this->monitor->for($selection, $now)['rows'])->filter(fn (array $row): bool => $row['entry']->slot_starts_at !== null && $row['entry']->slot_ends_at !== null);
        $access = $this->accessOf($timed->pluck('entry.teacher_id')->filter()->unique()->values()->all());

        $rows = $timed->map(function (array $row) use ($now, $firstRound, $access): array {
            $entry = $row['entry'];
            $inTurn = $firstRound && $entry->status === SelectionEntryStatus::Waiting && $entry->slot_starts_at->lessThanOrEqualTo($now) && $entry->slot_ends_at->greaterThan($now);

            return [
                'entry' => $entry,
                'name' => (string) $row['name'],
                'position' => (int) $entry->position,
                'state' => match (true) {
                    $inTurn => 'in_turn',
                    $entry->status === SelectionEntryStatus::Done => 'done',
                    $entry->status === SelectionEntryStatus::Unresolved => 'unresolved',
                    $entry->status === SelectionEntryStatus::PendingExtra => $entry->closed_at === null ? 'missed' : 'closed_short',
                    default => 'waiting',
                },
                'in_turn' => $inTurn,
                'passed' => $entry->slot_ends_at->lessThanOrEqualTo($now),
                'hours' => $row['hours'],
                'groups' => $row['groups'],
                'access' => $access[$entry->teacher_id] ?? self::noAccess(),
            ];
        })->sort(fn (array $a, array $b): int => [$a['entry']->slot_starts_at->getTimestamp(), $a['entry']->slot_ends_at->getTimestamp(), $a['position']]
            <=> [$b['entry']->slot_starts_at->getTimestamp(), $b['entry']->slot_ends_at->getTimestamp(), $b['position']])->values();

        $dayOf = fn (array $row): string => $row['entry']->slot_starts_at->setTimezone($zone)->format('Y-m-d');
        $days = $rows->map($dayOf)->unique()->sort()->values()->all();
        $today = $now->setTimezone($zone)->format('Y-m-d');
        $day = in_array($day, $days, true) ? $day : (collect($days)->first(fn (string $candidate): bool => $candidate >= $today) ?? ($days === [] ? $today : end($days)));
        $ofDay = $rows->filter(fn (array $row): bool => $dayOf($row) === $day)->values();

        $turns = $ofDay->groupBy(fn (array $row): string => $row['entry']->slot_starts_at->getTimestamp().'-'.$row['entry']->slot_ends_at->getTimestamp())
            ->map(function ($teachers) use ($zone, $now): array {
                $startsAt = $teachers->first()['entry']->slot_starts_at->setTimezone($zone);
                $endsAt = $teachers->first()['entry']->slot_ends_at->setTimezone($zone);

                return [
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'minutes' => (int) $startsAt->diffInMinutes($endsAt),
                    'now' => $startsAt->lessThanOrEqualTo($now) && $endsAt->greaterThan($now),
                    'past' => $endsAt->lessThanOrEqualTo($now),
                    'teachers' => $teachers->values()->all(),
                ];
            })->values();

        $turns = $turns->map(fn (array $turn, int $index): array => $turn + [
            'overlaps' => $turns->except($index)
                ->filter(fn (array $other): bool => $other['starts_at']->lessThan($turn['ends_at']) && $other['ends_at']->greaterThan($turn['starts_at']))
                ->flatMap(fn (array $other): array => array_column($other['teachers'], 'name'))
                ->values()->all(),
        ]);

        return [
            'day' => $day,
            'days' => $days,
            'turns' => $turns->all(),
            'free_at' => $turns->isEmpty() ? null : $turns->max('ends_at'),
            'rows' => $rows->all(),
        ];
    }

    /**
     * El acceso de cada docente, por su id. Dos consultas.
     *
     * @param  list<string>  $teacherIds
     * @return array<string, Access>
     */
    private function accessOf(array $teacherIds): array
    {
        $teachers = Teacher::query()->withTrashed()
            ->with(['user' => fn ($users) => $users->select(['id', 'is_active', 'password_origin', 'must_change_password', 'access_invited_at', 'credentials_sent_at', 'last_login_at', DB::raw('password is not null as has_password')])])
            ->whereIn('id', $teacherIds)
            ->get(['id', 'user_id', 'is_active', 'deleted_at', 'institutional_email']);

        return $teachers->mapWithKeys(function (Teacher $teacher): array {
            /** @var User|null $user */
            $user = $teacher->user;
            $hasPassword = (bool) $user?->has_password;

            return [$teacher->getKey() => [
                'has_user' => $user !== null,
                // A dónde irían sus credenciales (SendTeacherCredentials): el admin lo ve antes de mandarlas.
                'email' => $teacher->institutional_email,
                'has_password' => $hasPassword,
                // La misma lectura que SendTemporaryCredentials (`replacedOwnPassword`): la que la persona eligió.
                'own_password' => $hasPassword && $user->password_origin === PasswordOrigin::User,
                'must_change' => $hasPassword && $user->must_change_password,
                'invited_at' => $user?->access_invited_at,
                'credentials_at' => $user?->credentials_sent_at,
                'login_at' => $user?->last_login_at,
                // Lo que se sabe sin preguntar más; lo demás (alumno, dominio, cuenta de envío) lo dice la Action.
                'blocker' => InviteTeacherAccess::adminBlocker($teacher, $user) ?? ($user->is_active ? null : UserAccountRules::INVITE_INACTIVE),
            ]];
        })->all();
    }

    /**
     * @return Access
     */
    private static function noAccess(): array
    {
        return ['has_user' => false, 'email' => null, 'has_password' => false, 'own_password' => false, 'must_change' => false, 'invited_at' => null, 'credentials_at' => null, 'login_at' => null, 'blocker' => 'El renglón no tiene docente.'];
    }
}
