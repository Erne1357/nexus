<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SEL-25. El administrador cambia el turno de un docente que todavía no elige, con la selección publicada o en curso y
 * antes de la ronda extra; en borrador el horario se cambia en el paso de horario (ScheduleSelection). El inicio nuevo es
 * futuro y no antes del inicio de la selección (`starts_at`, que no cambia), el turno dura lo que los demás
 * (`slot_minutes`) y no se encima con el de otro renglón de la selección. El docente conserva su lugar y su empate
 * (`position`, `slot_index`). Igual con el orden fijo del departamento (SEL-22).
 *
 * En una transacción escribe el turno, deja el renglón en `waiting` sin sus marcas de aviso (el reloj avisa el turno
 * nuevo a su hora), recalcula el fin de la primera ronda como al publicar (RecomputeSelectionOrder::refreshFirstRoundEnd)
 * y deja la bitácora `selection_turn_moved` con el turno anterior y el nuevo. Ya confirmada, avisa al docente con el
 * aviso de la publicación (SelectionTurnPublished), por los canales que decide SEL-24.
 *
 * Toma primero el candado de la selección (pg_advisory_xact_lock sobre `staffing_selection:{id}`), el mismo que usan
 * el reloj y los turnos de los docentes, antes de cualquier bloqueo de fila.
 */
final class MoveSelectionTurn
{
    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * Por qué no se puede cambiar el turno de ese renglón, o null si se puede (sin mirar la hora nueva). El monitor lo usa
     * para ofrecer «Cambiar turno» solo donde cabe.
     */
    public static function refusal(Selection $selection, SelectionEntry $entry): ?string
    {
        return match (true) {
            $selection->status === SelectionStatus::Draft => 'La selección está en borrador: el horario se cambia en el paso «Horario de turnos».',
            $selection->status === SelectionStatus::ExtraRound => 'Ya empezó la ronda extra: los turnos ya no se mueven.',
            $selection->status !== SelectionStatus::Published && $selection->status !== SelectionStatus::Running => 'La selección está '.mb_strtolower($selection->status->label()).': los turnos ya no se mueven.',
            ! $entry->hasTurn() => $entry->isPriorChoice() ? 'Trae elección previa (SEL-16): no tiene turno.' : 'Lo carga el jefe (SEL-27): no tiene turno.',
            $entry->status === SelectionEntryStatus::Done => 'Ya terminó su carga: su turno ya no se mueve.',
            $entry->status === SelectionEntryStatus::Unresolved => 'Quedó sin resolver: su turno ya no se mueve.',
            $entry->status === SelectionEntryStatus::PendingExtra && $entry->closed_at !== null => 'Ya cerró su carga en esta ronda: vuelve a elegir en la ronda extra.',
            default => null,
        };
    }

    /**
     * @throws ValidationException con la clave `starts_at`
     */
    public function handle(SelectionEntry $entry, CarbonImmutable $startsAt, User $actor): SelectionEntry
    {
        $startsAt = $startsAt->setTimezone(config('app.timezone'));

        [$selection, $entry] = DB::transaction(function () use ($entry, $startsAt, $actor): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["staffing_selection:{$entry->selection_id}"]);

            $selection = Selection::query()->lockForUpdate()->findOrFail($entry->selection_id);
            $entry = SelectionEntry::query()->lockForUpdate()->findOrFail($entry->getKey())->load('teacher.user');

            $refusal = self::refusal($selection, $entry) ?? match (true) {
                ! $startsAt->isFuture() => 'El inicio nuevo debe estar en el futuro.',
                // Cancelar se fía de `starts_at` como la primera hora: ningún turno empieza antes.
                $selection->starts_at !== null && $startsAt->lessThan($selection->starts_at) => 'El turno no puede empezar antes que la selección, el '.$selection->starts_at->locale('es')->isoFormat('dddd D [de] MMMM [a las] H:mm').': para empezar antes, la selección se reprograma desde el borrador.',
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['starts_at' => $refusal]);
            }

            $endsAt = $startsAt->addMinutes((int) $selection->slot_minutes);
            $blocking = $selection->entries()->with('teacher:id,name')
                ->whereKeyNot($entry->getKey())
                ->where('slot_starts_at', '<', $endsAt)
                ->where('slot_ends_at', '>', $startsAt)
                ->orderBy('slot_starts_at')
                ->first();

            if ($blocking !== null) {
                throw ValidationException::withMessages(['starts_at' => 'Se encima con el turno de '.($blocking->teacher?->name ?? $blocking->csv_name).', el '.self::turn($blocking->slot_starts_at, $blocking->slot_ends_at).'.']);
            }

            $from = ['starts_at' => $entry->slot_starts_at?->toIso8601String(), 'ends_at' => $entry->slot_ends_at?->toIso8601String()];
            $before = $entry->slot_starts_at === null ? null : self::turn($entry->slot_starts_at, $entry->slot_ends_at);

            $entry->update([
                'slot_starts_at' => $startsAt,
                'slot_ends_at' => $endsAt,
                'status' => SelectionEntryStatus::Waiting,
                'notified_soon_at' => null,
                'notified_start_at' => null,
            ]);

            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_turn_moved')
                ->withProperties(['entry_id' => $entry->getKey(), 'teacher_id' => $entry->teacher_id, 'from' => $from, 'to' => ['starts_at' => $startsAt->toIso8601String(), 'ends_at' => $endsAt->toIso8601String()]])
                ->log("Cambió el turno de {$entry->teacher?->name} del {$before} al ".self::turn($startsAt, $endsAt).' (SEL-25)');

            return [$selection, $entry];
        });

        $user = $entry->teacher?->user;

        if ($user !== null) {
            try {
                $user->notify((new SelectionTurnPublished($selection->term_id, $selection->modality_id, (string) $selection->department()->value('name'), $entry->slot_starts_at, $entry->slot_ends_at))->ofSelection((string) $selection->getKey()));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $entry;
    }

    /** «lunes 4 de enero de 9:00 a 9:30». */
    private static function turn(CarbonImmutable $startsAt, CarbonImmutable $endsAt): string
    {
        return $startsAt->locale('es')->isoFormat('dddd D [de] MMMM [de] H:mm').' a '.$endsAt->format('G:i');
    }
}
