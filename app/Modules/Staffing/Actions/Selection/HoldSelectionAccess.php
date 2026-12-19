<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Actions\RevokeUserAccess;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\SelectionAccessHeld;
use App\Modules\Staffing\Rules\SelectionSlots;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * SEL-32 (decisión del usuario del 9 de diciembre de 2026): retiene hasta su turno el acceso de los docentes de la cola
 * cuyo turno cae en los días dados. A cada uno le quita el acceso (RevokeUserAccess: sin contraseña, sin invitación
 * vigente y con la sesión cerrada; su cuenta sigue activa, no es una baja) y le manda la corrección SelectionAccessHeld:
 * la invitación que recibió queda sin efecto y su acceso llega `$minutesBefore` minutos antes de su turno. Ese acceso lo
 * da el administrador a mano («Enviar credenciales» o «Restablecer sin correo»).
 *
 * Una sola vez por docente y selección: la bitácora `selection_access_held` lo recuerda, así que correrla otra vez no
 * vuelve a mandar el correo; si el docente volvió a tener acceso entretanto, se lo quita otra vez y avisa de nuevo. Quien
 * no tiene correo al que avisar se cuenta aparte. Devuelve los totales.
 *
 * D2 (confirmada el 11 de diciembre de 2026): es una acción compuesta. Con el envío de la corrección
 * (`staffing.selection_access_held`) apagado el acceso se quita igual y la campana llega; el correo no sale y se cuenta en
 * `mail_off` (los de `notified` son los que sí recibieron el correo), para que el reporte lo diga.
 *
 * @phpstan-type Totals array{teachers: int, revoked: int, had_password: int, notified: int, mail_off: int, without_mail: int, already: int}
 */
final class HoldSelectionAccess
{
    public function __construct(private readonly RevokeUserAccess $revoke) {}

    /**
     * @param  list<string>  $dates  días (Y-m-d, America/Ciudad_Juarez) de los turnos que se retienen
     * @return Totals
     */
    public function handle(Selection $selection, array $dates, int $minutesBefore, User $actor): array
    {
        $totals = ['teachers' => 0, 'revoked' => 0, 'had_password' => 0, 'notified' => 0, 'mail_off' => 0, 'without_mail' => 0, 'already' => 0];
        $selection->loadMissing('department');
        $mailOn = MailDispatches::enabled(SelectionAccessHeld::DISPATCH);

        $entries = SelectionEntry::query()
            ->where('selection_id', $selection->getKey())
            ->whereNotNull('teacher_id')
            ->whereNotNull('slot_starts_at')
            ->with('teacher.user')
            ->orderBy('slot_starts_at')
            ->get()
            ->filter(fn (SelectionEntry $entry): bool => in_array($entry->slot_starts_at->setTimezone(SelectionSlots::TIMEZONE)->format('Y-m-d'), $dates, true));

        DB::transaction(function () use ($entries, $selection, $minutesBefore, $actor, $mailOn, &$totals): void {
            foreach ($entries as $entry) {
                $user = $entry->teacher?->user;

                if ($user === null) {
                    continue;
                }

                $totals['teachers']++;
                $user = User::query()->lockForUpdate()->findOrFail($user->getKey());
                $hadPassword = $user->password !== null;
                $held = Activity::query()->forSubject($user)->where('event', 'selection_access_held')
                    ->where('properties->selection_id', (string) $selection->getKey())->exists();
                $revoked = $this->revoke->handle($user, $actor);

                if (! $revoked && $held) {
                    $totals['already']++;

                    continue;
                }

                $totals['revoked'] += $revoked ? 1 : 0;
                $totals['had_password'] += $hadPassword ? 1 : 0;
                $notice = (new SelectionAccessHeld($selection->term_id, $selection->modality_id, (string) $selection->department?->name, $entry->slot_starts_at->toImmutable(), $minutesBefore))
                    ->ofSelection((string) $selection->getKey());
                $address = $notice->mailAddressFor($user->fresh());

                if ($address === null) {
                    $totals['without_mail']++;
                } else {
                    // La campana llega siempre; el correo, solo con su envío encendido (SkipDisabledMailDispatch).
                    $user->notify($notice);
                    $totals[$mailOn ? 'notified' : 'mail_off']++;
                }

                activity()
                    ->performedOn($user)
                    ->causedBy($actor)
                    ->event('selection_access_held')
                    ->withProperties([
                        'selection_id' => (string) $selection->getKey(),
                        'slot_starts_at' => $entry->slot_starts_at->toIso8601String(),
                        'minutes_before' => $minutesBefore,
                        'had_password' => $hadPassword,
                        'notified' => $address !== null,
                        'mail_sent' => $address !== null && $mailOn,
                    ])
                    ->log("Retuvo el acceso de {$user->username} hasta {$minutesBefore} minutos antes de su turno");
            }
        });

        return $totals;
    }
}
