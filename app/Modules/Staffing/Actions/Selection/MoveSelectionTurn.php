<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\Concerns\ReschedulesSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SEL-25. El administrador cambia el turno de un docente que todavía no elige, con la selección publicada o en curso y
 * antes de la ronda extra; en borrador el horario se cambia en el paso de horario (ScheduleSelection). El inicio nuevo es
 * futuro y puede ser antes del inicio de la selección: entonces la selección empieza a esa hora (`starts_at` pasa al
 * inicio nuevo; nunca se recorre a más tarde), porque cancelar se fía de `starts_at` como la primera hora y el reloj
 * arranca la selección con el primer turno. El turno dura lo que los demás (`slot_minutes`) y puede encimarse con el de
 * otro renglón, que se queda a su hora (decisión del usuario del 8 de diciembre de 2026). El docente conserva su lugar y su empate (`position`, `slot_index`). Igual con el orden fijo del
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
            $entry->isPriorChoice() => 'Trae elección previa (SEL-16): no tiene turno.',
            $entry->status === SelectionEntryStatus::Done => 'Ya terminó su carga: su turno ya no se mueve.',
            $entry->status === SelectionEntryStatus::Unresolved => 'Quedó sin resolver: su turno ya no se mueve.',
            $entry->status === SelectionEntryStatus::PendingExtra && $entry->closed_at !== null => 'Ya cerró su carga en esta ronda: vuelve a elegir en la ronda extra.',
            default => null,
        };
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

            $refusal = self::refusal($selection, $entry) ?? (! $startsAt->isFuture() ? 'El inicio nuevo debe estar en el futuro.' : null);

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
                'notified_soon_at' => null,
                'notified_start_at' => null,
            ]);

            $properties = ['entry_id' => $entry->getKey(), 'teacher_id' => $entry->teacher_id, 'from' => $from, 'to' => ['starts_at' => $startsAt->toIso8601String(), 'ends_at' => $endsAt->toIso8601String()]];

            // Antes del inicio de la selección: la selección empieza con este turno (cancelar se fía de `starts_at`).
            if ($selection->starts_at !== null && $startsAt->lessThan($selection->starts_at)) {
                $properties['selection_starts_at'] = ['from' => $selection->starts_at->toIso8601String(), 'to' => $startsAt->toIso8601String()];
                $selection->update(['starts_at' => $startsAt]);
            }

            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_turn_moved')
                ->withProperties($properties)
                ->log("Cambió el turno de {$entry->teacher?->name} del {$before} al ".self::turn($startsAt, $endsAt).' (SEL-25)');

            return [$selection, $entry];
        });

        $this->announceTurns($selection, [$entry]);

        return $entry;
    }
}
