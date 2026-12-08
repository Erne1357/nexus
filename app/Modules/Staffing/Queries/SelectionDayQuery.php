<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\ExtendSelectionTurn;
use App\Modules\Staffing\Actions\Selection\MoveSelectionTurn;
use App\Modules\Staffing\Actions\Selection\SwapSelectionTurns;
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
 *   un solo turno). Cada uno dice si está en curso (`now`: alguien del turno está en su turno), si ya pasó (`past`) y con
 *   qué docentes que todavía pueden elegir se encima (`overlaps`): los turnos pueden encimarse (SEL-25, SEL-28; decisión
 *   del usuario del 8 de diciembre de 2026).
 * - Cada docente (`rows`, de todos los días, para «Intercambiar con…»): su estado, si está en su turno ahora por su
 *   propio inicio y fin (no SelectionTurnQuery::currentEntry, que da uno solo), si todavía puede elegir, si su turno ya
 *   pasó, los grupos y las
 *   horas que lleva (los del monitor, SelectionMonitorQuery) y su acceso: invitación, credenciales (CF-11), último
 *   acceso, si debe cambiar su contraseña, si ya eligió la suya y por qué no se le pueden mandar credenciales.
 * - `refusals` y `reasons` por docente: por qué no aplica «Cambiar turno», «Dar más tiempo» o «Intercambiar con…», de
 *   las Actions mismas (MoveSelectionTurn, ExtendSelectionTurn y SwapSelectionTurns::refusal).
 * - `days`: los días con turnos; `day`: el pedido si es una fecha válida (aunque ya no tenga turnos), si no hoy si tiene,
 *   el siguiente con turnos o el último; `free_at`: el fin del último turno del día y, si es hoy, no antes del minuto
 *   siguiente (el atajo «Al final de hoy»).
 * - `credentials`: a quién le llegarían las credenciales del día (CF-11): los que tienen usuario, nunca han entrado y
 *   nunca las recibieron, o cuyo último correo de credenciales no salió (`to_send`); los que ya las recibieron quedan
 *   aparte (`already_sent`). `access.credentials_failed` dice si el último correo de credenciales falló (CF-S8).
 * - En borrador (vista previa) cada renglón es su turno propuesto: nadie está en su turno.
 *
 * Las consultas del monitor más tres (docentes, usuarios y el registro de correos), sin importar cuántos docentes haya.
 *
 * @phpstan-type Access array{has_user: bool, email: ?string, has_password: bool, own_password: bool, must_change: bool, invited_at: ?CarbonInterface, credentials_at: ?CarbonInterface, credentials_failed: bool, login_at: ?CarbonInterface, blocker: ?string}
 * @phpstan-type Row array{entry: SelectionEntry, name: string, position: int, state: string, in_turn: bool, can_pick: bool, passed: bool, refusals: array{move: ?string, extend: ?string, swap: ?string}, reasons: list<string>, hours: int, groups: list<string>, access: Access}
 * @phpstan-type Turn array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, minutes: int, now: bool, past: bool, overlaps: list<string>, teachers: list<Row>}
 */
final class SelectionDayQuery
{
    public function __construct(private readonly SelectionMonitorQuery $monitor) {}

    /**
     * @param  string  $day  Y-m-d en la zona de la app; vacío o sin turnos, el día por omisión
     * @return array{day: string, days: list<string>, turns: list<Turn>, free_at: ?CarbonImmutable, rows: list<Row>, credentials: array{to_send: list<Row>, already_sent: list<Row>, blocked: list<Row>}}
     */
    public function for(Selection $selection, string $day, CarbonImmutable $now): array
    {
        $zone = config('app.timezone');
        $firstRound = in_array($selection->status, [SelectionStatus::Published, SelectionStatus::Running], true);
        $timed = collect($this->monitor->for($selection, $now)['rows'])->filter(fn (array $row): bool => $row['entry']->slot_starts_at !== null && $row['entry']->slot_ends_at !== null);
        $access = $this->accessOf($timed->pluck('entry.teacher_id')->filter()->unique()->values()->all());

        $rows = $timed->map(function (array $row) use ($selection, $now, $firstRound, $access): array {
            $entry = $row['entry'];
            $passed = $entry->slot_ends_at->lessThanOrEqualTo($now);
            $canPick = $firstRound && $entry->status === SelectionEntryStatus::Waiting && ! $passed;
            $inTurn = $canPick && $entry->slot_starts_at->lessThanOrEqualTo($now);
            $refusals = [
                'move' => MoveSelectionTurn::refusal($selection, $entry),
                'extend' => ExtendSelectionTurn::refusal($selection, $entry, $now),
                'swap' => SwapSelectionTurns::refusal($selection, $entry, $now),
            ];

            return [
                'entry' => $entry,
                'name' => (string) $row['name'],
                'position' => (int) $entry->position,
                'state' => match (true) {
                    // En borrador nada corre: es el turno que propone, hasta publicar.
                    $selection->status === SelectionStatus::Draft => 'proposed',
                    $inTurn => 'in_turn',
                    $entry->status === SelectionEntryStatus::Done => 'done',
                    $entry->status === SelectionEntryStatus::Unresolved => 'unresolved',
                    $entry->status === SelectionEntryStatus::PendingExtra => $entry->closed_at === null ? 'missed' : 'closed_short',
                    // Su turno terminó y el reloj (cada minuto) todavía no lo pasa a la ronda extra.
                    $passed => 'expired',
                    default => 'waiting',
                },
                'in_turn' => $inTurn,
                'can_pick' => $canPick,
                'passed' => $passed,
                'refusals' => $refusals,
                'reasons' => array_values(array_unique(array_filter($refusals))),
                'hours' => $row['hours'],
                'groups' => $row['groups'],
                'access' => $access[$entry->teacher_id] ?? self::noAccess(),
            ];
        })->sort(fn (array $a, array $b): int => [$a['entry']->slot_starts_at->getTimestamp(), $a['entry']->slot_ends_at->getTimestamp(), $a['position']]
            <=> [$b['entry']->slot_starts_at->getTimestamp(), $b['entry']->slot_ends_at->getTimestamp(), $b['position']])->values();

        $dayOf = fn (array $row): string => $row['entry']->slot_starts_at->setTimezone($zone)->format('Y-m-d');
        $days = $rows->map($dayOf)->unique()->sort()->values()->all();
        $today = $now->setTimezone($zone)->format('Y-m-d');
        // Un día válido elegido se queda aunque ya no tenga turnos; vacío o inválido, el día por omisión.
        $valid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
        $day = $valid ? $day : (collect($days)->first(fn (string $candidate): bool => $candidate >= $today) ?? ($days === [] ? $today : end($days)));
        $ofDay = $rows->filter(fn (array $row): bool => $dayOf($row) === $day)->values();

        $turns = $ofDay->groupBy(fn (array $row): string => $row['entry']->slot_starts_at->getTimestamp().'-'.$row['entry']->slot_ends_at->getTimestamp())
            ->map(function ($teachers) use ($zone, $now): array {
                $startsAt = $teachers->first()['entry']->slot_starts_at->setTimezone($zone);
                $endsAt = $teachers->first()['entry']->slot_ends_at->setTimezone($zone);

                return [
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'minutes' => (int) $startsAt->diffInMinutes($endsAt),
                    // «Ahora» solo si alguien del turno está en su turno, no por la hora sola.
                    'now' => $teachers->contains('in_turn', true),
                    'past' => $endsAt->lessThanOrEqualTo($now),
                    'teachers' => $teachers->values()->all(),
                ];
            })->values();

        $ofDayRows = $ofDay->all();
        $turns = $turns->map(fn (array $turn): array => $turn + [
            'overlaps' => collect($turn['teachers'])->contains('can_pick', true)
                ? self::overlapsWith($ofDayRows, $turn['starts_at'], $turn['ends_at'], array_map(fn (array $row): string => (string) $row['entry']->getKey(), $turn['teachers']))
                : [],
        ]);

        $lastEnd = $turns->max('ends_at');
        // Hoy o un día que ya pasó: la primera hora libre no es una que ya pasó, a lo más el minuto siguiente.
        $freeAt = $day <= $today ? collect([$lastEnd, $now->setTimezone($zone)->startOfMinute()->addMinute()])->filter()->max() : $lastEnd;
        $neverEntered = $ofDay->filter(fn (array $row): bool => $row['access']['has_user'] && $row['access']['login_at'] === null)
            ->unique(fn (array $row): string => (string) $row['entry']->teacher_id);

        return [
            'day' => $day,
            'days' => $days,
            'turns' => $turns->all(),
            'free_at' => $freeAt,
            'rows' => $rows->all(),
            // CF-11, «a los de este día»: los que tienen usuario y nunca han entrado; a quien ya se le mandaron no se le
            // vuelven a mandar (cambiaría la contraseña del correo que ya tiene).
            'credentials' => [
                // A quien el último correo de credenciales no le salió no tiene ninguna: se le vuelven a mandar. Quien no las
                // puede recibir por un motivo que ya se sabe (sin correo institucional, cuenta inactiva…) no cuenta: va aparte.
                'to_send' => $neverEntered->filter(fn (array $row): bool => $row['access']['blocker'] === null && ($row['access']['credentials_at'] === null || $row['access']['credentials_failed']))->values()->all(),
                'already_sent' => $neverEntered->filter(fn (array $row): bool => $row['access']['blocker'] === null && $row['access']['credentials_at'] !== null && ! $row['access']['credentials_failed'])->values()->all(),
                'blocked' => $neverEntered->filter(fn (array $row): bool => $row['access']['blocker'] !== null)->values()->all(),
            ],
        ];
    }

    /**
     * Los nombres de los docentes que todavía pueden elegir (primera ronda, esperando y con su turno sin terminar) y cuyo
     * turno se cruza con el de `$startsAt` a `$endsAt`, salvo `$except` (ids de renglón): con quién se encima un turno.
     * Lo usan la línea de tiempo y el cajón «Cambiar turno».
     *
     * @param  list<Row>  $rows
     * @param  list<string>  $except
     * @return list<string>
     */
    public static function overlapsWith(array $rows, CarbonInterface $startsAt, CarbonInterface $endsAt, array $except = []): array
    {
        return collect($rows)
            ->filter(fn (array $row): bool => $row['can_pick'] && ! in_array((string) $row['entry']->getKey(), $except, true)
                && $row['entry']->slot_starts_at->lessThan($endsAt) && $row['entry']->slot_ends_at->greaterThan($startsAt))
            ->pluck('name')->values()->all();
    }

    /**
     * El acceso de cada docente, por su id. Tres consultas: docentes, usuarios y el registro de correos de las
     * credenciales temporales (CF-S8).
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

        // El registro liga un correo con un usuario por su dirección (RecordMail): las credenciales van al institucional del
        // docente, que puede no ser el de su cuenta, así que se busca por usuario o por destino. Lo último, primero.
        $emails = $teachers->pluck('institutional_email')->filter()->map(fn (string $email): string => mb_strtolower($email))->values()->all();
        $credentialMails = MailLog::query()
            ->where('kind', class_basename(TemporaryCredentials::class))
            ->where(fn ($mails) => $mails->whereIn('user_id', $teachers->pluck('user_id')->filter()->all())->orWhereIn(DB::raw('lower("to")'), $emails))
            ->orderByDesc('sent_at')->orderByDesc('id')
            ->get(['user_id', 'to', 'status', 'sent_at']);

        return $teachers->mapWithKeys(function (Teacher $teacher) use ($credentialMails): array {
            /** @var User|null $user */
            $user = $teacher->user;
            $hasPassword = (bool) $user?->has_password;
            // Los de su usuario y, por su dirección, solo los que no están ligados a otro usuario.
            $since = $user?->credentials_sent_at === null ? collect() : $credentialMails->filter(fn (MailLog $mail): bool => ($mail->user_id === $user->getKey()
                || ($mail->user_id === null && $teacher->institutional_email !== null && mb_strtolower($mail->to) === mb_strtolower($teacher->institutional_email)))
                && $mail->sent_at?->greaterThanOrEqualTo($user->credentials_sent_at) === true);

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
                // El último envío de credenciales no llegó al servicio de correo: desde ese envío hay un correo fallido y
                // ninguno que saliera, y la persona sigue con la temporal sin haber entrado. Nadie tiene esa contraseña.
                'credentials_failed' => $user !== null && $user->password_origin === PasswordOrigin::Temporary && $user->last_login_at === null
                    && $since->contains('status', MailStatus::Failed) && ! $since->contains('status', MailStatus::Sent),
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
        return ['has_user' => false, 'email' => null, 'has_password' => false, 'own_password' => false, 'must_change' => false, 'invited_at' => null, 'credentials_at' => null, 'credentials_failed' => false, 'login_at' => null, 'blocker' => 'El renglón no tiene docente.'];
    }
}
