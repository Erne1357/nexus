<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\Concerns\ReschedulesSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SEL-25. El administrador cambia el turno de un docente que todavía no elige, con la selección publicada o en curso y
 * antes de la ronda extra; en borrador el horario se cambia en el paso de horario (ScheduleSelection). El inicio nuevo es
 * desde el minuto en curso (startRefusal(): uno en ese minuto empieza de inmediato) y puede ser antes del inicio de la
 * selección. Mientras la selección está publicada, su inicio (`starts_at`) es su primer turno: después del cambio pasa
 * al primer inicio de la cola (RecomputeSelectionOrder::firstTurnStart, con el que el reloj la arranca), antes o
 * después que el anterior, porque cancelar se fía de él como la primera hora; uno que ya pasó (el primer turno empezó
 * y el reloj no ha corrido) no se recorre a más tarde, y en curso o después no se toca. El turno
 * dura lo que los demás (`slot_minutes`) y puede encimarse con el de otro renglón, que se queda a su hora (decisión del
 * usuario del 8 de diciembre de 2026). A un turno que queda a menos de AdvanceSelections::SOON_MINUTES se le da por
 * avisado el «en 10 minutos» (ya le llega el aviso del cambio con su hora). El docente conserva su lugar y su empate (`position`, `slot_index`). Igual con el orden fijo del
 * departamento (SEL-22).
 *
 * En una transacción escribe el turno, deja el renglón en `waiting` sin sus marcas de aviso (el reloj avisa el turno
 * nuevo a su hora), recalcula el fin de la primera ronda como al publicar (RecomputeSelectionOrder::refreshFirstRoundEnd)
 * y deja la bitácora `selection_turn_moved` con el turno anterior y el nuevo (y el inicio anterior y el nuevo de la
 * selección, si cambió). Ya confirmada, avisa al docente con el
 * aviso de la publicación (SelectionTurnPublished), por los canales que decide SEL-24.
 *
 * Toma primero el candado de la selección (pg_advisory_xact_lock sobre `staffing_selection:{id}`), el mismo que usan
 * el reloj y los turnos de los docentes, antes de cualquier bloqueo de fila.
 */
final class MoveSelectionTurn
{
    use ReschedulesSelectionTurns;

    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * Por qué los turnos de esa selección ya no se cambian (SEL-25, SEL-28, SEL-29), o null si se pueden: publicada o en
     * curso, antes de la ronda extra.
     */
    public static function selectionRefusal(Selection $selection): ?string
    {
        return match (true) {
            $selection->status === SelectionStatus::Draft => 'La selección está en borrador: el horario se cambia en el paso «Horario de turnos».',
            $selection->status === SelectionStatus::ExtraRound => 'Ya empezó la ronda extra: los turnos ya no se mueven.',
            $selection->status !== SelectionStatus::Published && $selection->status !== SelectionStatus::Running => 'La selección está '.mb_strtolower($selection->status->label()).': los turnos ya no se mueven.',
            default => null,
        };
    }

    /**
     * Por qué no se puede cambiar el turno de ese renglón, o null si se puede (sin mirar la hora nueva). El monitor y
     * «Turnos del día» lo usan para ofrecer «Cambiar turno» solo donde cabe.
     */
    public static function refusal(Selection $selection, SelectionEntry $entry): ?string
    {
        return self::selectionRefusal($selection) ?? match (true) {
            ! $entry->hasTurn() => $entry->isPriorChoice() ? 'Trae elección previa (SEL-16): no tiene turno.' : 'Lo carga el jefe (SEL-27): no tiene turno.',
            $entry->status === SelectionEntryStatus::Done => 'Ya terminó su carga: su turno ya no se mueve.',
            $entry->status === SelectionEntryStatus::Unresolved => 'Quedó sin resolver: su turno ya no se mueve.',
            $entry->status === SelectionEntryStatus::PendingExtra && $entry->closed_at !== null => 'Ya cerró su carga en esta ronda: vuelve a elegir en la ronda extra.',
            default => null,
        };
    }

    /**
     * Por qué no sirve esa hora de inicio, o null si sirve: desde el minuto en curso. Dice la hora de Nexus, porque quien
     * la escribe puede tener otro reloj o la hora en otra zona.
     */
    public static function startRefusal(CarbonInterface $startsAt): ?string
    {
        $now = CarbonImmutable::now()->setTimezone(config('app.timezone'));

        return $startsAt->lessThan($now->startOfMinute()) ? 'Esa hora ya pasó: en Nexus son las '.$now->format('G:i').'.' : null;
    }

    /**
     * Si mover un turno a esa hora haría empezar antes la selección: publicada, una hora que se acepta y antes de su
     * inicio. Lo avisan los dos cajones «Cambiar turno» (monitor y «Turnos del día»).
     */
    public static function startsSelectionEarlier(Selection $selection, ?CarbonInterface $startsAt): bool
    {
        return $startsAt !== null && $selection->status === SelectionStatus::Published && self::startRefusal($startsAt) === null
            && $selection->starts_at !== null && $startsAt->lessThan($selection->starts_at);
    }

    /**
     * @throws AuthorizationException si quien actúa no administra la selección
     * @throws ValidationException con la clave `starts_at`
     */
    public function handle(SelectionEntry $entry, CarbonImmutable $startsAt, User $actor): SelectionEntry
    {
        Gate::forUser($actor)->authorize('manage', $entry->selection);

        $startsAt = $startsAt->setTimezone(config('app.timezone'));

        [$selection, $entry] = DB::transaction(function () use ($entry, $startsAt, $actor): array {
            $selection = $this->lockSelectionTurns($entry->selection_id);
            $entry = SelectionEntry::query()->lockForUpdate()->findOrFail($entry->getKey())->load('teacher.user');

            $refusal = self::refusal($selection, $entry) ?? self::startRefusal($startsAt);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['starts_at' => $refusal]);
            }

            $endsAt = $startsAt->addMinutes((int) $selection->slot_minutes);
            $from = ['starts_at' => $entry->slot_starts_at?->toIso8601String(), 'ends_at' => $entry->slot_ends_at?->toIso8601String()];
            $before = $entry->slot_starts_at === null ? null : self::turn($entry->slot_starts_at, $entry->slot_ends_at);

            $entry->update([
                'slot_starts_at' => $startsAt,
                'slot_ends_at' => $endsAt,
                'status' => SelectionEntryStatus::Waiting,
                'notified_soon_at' => self::soonNoticeMark($startsAt),
                'notified_start_at' => null,
            ]);

            $properties = ['entry_id' => $entry->getKey(), 'teacher_id' => $entry->teacher_id, 'from' => $from, 'to' => ['starts_at' => $startsAt->toIso8601String(), 'ends_at' => $endsAt->toIso8601String()]];
            $log = "Cambió el turno de {$entry->teacher?->name} del {$before} al ".self::turn($startsAt, $endsAt).' (SEL-25).';

            // Publicada, su inicio es su primer turno (el del reloj), antes o después: cancelar se fía de `starts_at`.
            $first = $selection->status === SelectionStatus::Published ? RecomputeSelectionOrder::firstTurnStart($selection)?->setTimezone(config('app.timezone')) : null;

            // Un inicio que ya pasó no se recorre a más tarde: alguien ya pudo elegir y cancelar se reabriría.
            $movable = $selection->starts_at === null || $selection->starts_at->isFuture() || $first?->lessThan($selection->starts_at);

            if ($first !== null && $movable && ($selection->starts_at === null || ! $first->equalTo($selection->starts_at))) {
                $properties['selection_starts_at'] = ['from' => $selection->starts_at?->toIso8601String(), 'to' => $first->toIso8601String()];
                $log .= ' La selección ahora empieza el '.$first->locale('es')->isoFormat('dddd D [de] MMMM [a las] H:mm')
                    .($selection->starts_at === null ? '' : ' (antes, el '.$selection->starts_at->setTimezone(config('app.timezone'))->locale('es')->isoFormat('dddd D [de] MMMM [a las] H:mm').')').'.';
                $selection->update(['starts_at' => $first]);
            }

            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_turn_moved')
                ->withProperties($properties)
                ->log($log);

            return [$selection, $entry];
        });

        $this->announceTurns($selection, [$entry]);

        return $entry;
    }
}
