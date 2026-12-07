<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\RevokeHourAllowance;
use App\Modules\Faculty\Events\TeachingHoursChanged;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherHourAllowance;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Notifications\PriorChoiceHoursPending;
use App\Modules\Staffing\Notifications\SelectionCancelled;
use App\Modules\Staffing\Notifications\SelectionExtraRoundScheduled;
use App\Modules\Staffing\Notifications\SelectionFinishedWithPending;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Notifications\SelectionTurnStarting;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regresa a borrador una orden de selección publicada, en curso, en la ronda extra o terminada: una corrección de datos,
 * no un paso del proceso (paquetes de datos, ADR-0042; tipo `staffing.selection_draft`). Deja la selección como la crea
 * CreateSelection, con sus cargas incluidas:
 *
 * - `draft`, sin fechas (inicio, publicación, rondas, fin y cancelación) y con la ventana por omisión de la tabla
 *   (09:00 a 14:00, de lunes a viernes, turnos de 30 minutos);
 * - los renglones del CSV conservan sus criterios y su nombre resuelto, pero sin lo del turno ni el cierre (horario,
 *   lugar, `closed_*`, elección previa, la casilla de fuera de banda y las marcas de aviso) y esperando; los agregados se
 *   borran (el siguiente cálculo de la cola los vuelve a poner). Con `$emptyQueue` se borran todos. No son catálogo ni
 *   bitácora: la historia queda en la bitácora;
 * - quita con RevokeHourAllowance las horas autorizadas en el periodo a los docentes de su cola desde que se publicó
 *   (SEL-12 al terminar, SEL-16 al publicar);
 * - borra las campanas que mandó desde que se publicó: los avisos de la cola a los usuarios de sus docentes, del periodo y
 *   la modalidad de la selección, y el de pendientes al jefe y al JPD, que lleva su id. Compara `type` por igualdad con
 *   la lista de clases: la diagonal invertida es el escape de LIKE en PostgreSQL.
 *
 * No mueve las cargas ni suelta grupos ni salones: eso va en operaciones aparte y explícitas. No avisa a nadie. Un
 * borrador no cambia (ceros, sin bitácora); una cancelada no vuelve. Bitácora `selection_reset_to_draft` con el estado de
 * origen y cuántos renglones, autorizaciones y campanas quitó.
 *
 * Toma primero el candado de la selección (pg_advisory_xact_lock sobre `staffing_selection:{id}`), el mismo que usan los
 * turnos, el reloj y la publicación, antes de cualquier bloqueo de fila.
 */
final class ResetSelectionToDraft
{
    /** Los avisos que la orden de selección manda a los docentes de su cola. */
    private const array TEACHER_NOTICES = [
        SelectionTurnPublished::class,
        SelectionTurnStarting::class,
        SelectionExtraRoundScheduled::class,
        SelectionCancelled::class,
        PriorChoiceHoursPending::class,
    ];

    public const string REVOKE_REASON = 'La orden de selección volvió a borrador (corrección de datos).';

    public function __construct(private readonly RevokeHourAllowance $revoke) {}

    /**
     * @return array{entries: int, allowances: int, notifications: int}
     *
     * @throws ValidationException si la selección está cancelada
     */
    public function handle(Selection $selection, User $actor, bool $emptyQueue = false): array
    {
        return DB::transaction(function () use ($selection, $actor, $emptyQueue): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["staffing_selection:{$selection->getKey()}"]);

            $selection->setRawAttributes(Selection::query()->lockForUpdate()->findOrFail($selection->getKey())->getAttributes(), sync: true);

            if ($selection->status === SelectionStatus::Cancelled) {
                throw ValidationException::withMessages(['status' => 'La selección está cancelada: no vuelve a borrador; crea una nueva.']);
            }

            if ($selection->status === SelectionStatus::Draft) {
                return ['entries' => 0, 'allowances' => 0, 'notifications' => 0];
            }

            $from = $selection->status;
            $publishedAt = $selection->published_at;
            $teacherIds = $selection->entries()->whereNotNull('teacher_id')->pluck('teacher_id')->unique()->values()->all();

            $allowances = $publishedAt === null ? 0 : $this->revokeAllowances($selection, $teacherIds, $actor);
            $notifications = $publishedAt === null ? 0 : $this->deleteNotifications($selection, $teacherIds);
            $entries = $this->resetEntries($selection, $emptyQueue);

            $selection->update([
                'status' => SelectionStatus::Draft,
                'starts_at' => null,
                'published_at' => null,
                'first_round_ends_at' => null,
                'extra_round_starts_at' => null,
                'extra_round_ends_at' => null,
                'finished_at' => null,
                'cancelled_at' => null,
                'window_starts' => '09:00',
                'window_ends' => '14:00',
                'weekdays' => [1, 2, 3, 4, 5],
                'slot_minutes' => 30,
            ]);

            // Los renglones que se borran o vuelven a esperar cambian las horas del CSV de respaldo (HC-08, tarea 1.50).
            TeachingHoursChanged::dispatchFor($selection->term_id, $teacherIds);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_reset_to_draft')
                ->withProperties(['from' => $from->value, 'entries' => $entries, 'allowances' => $allowances, 'notifications' => $notifications, 'empty_queue' => $emptyQueue])
                ->log("Regresó a borrador la selección ({$from->label()}): quitó {$entries} renglones, {$allowances} autorizaciones de horas y {$notifications} avisos");

            return ['entries' => $entries, 'allowances' => $allowances, 'notifications' => $notifications];
        });
    }

    /**
     * @param  list<string>  $teacherIds
     */
    private function revokeAllowances(Selection $selection, array $teacherIds, User $actor): int
    {
        $allowances = TeacherHourAllowance::query()
            ->where('term_id', $selection->term_id)
            ->whereIn('teacher_id', $teacherIds)
            ->where('granted_at', '>=', $selection->published_at)
            ->orderBy('teacher_id')
            ->get();

        foreach ($allowances as $allowance) {
            $this->revoke->handle($allowance, self::REVOKE_REASON, $actor);
        }

        return $allowances->count();
    }

    /**
     * @param  list<string>  $teacherIds
     */
    private function deleteNotifications(Selection $selection, array $teacherIds): int
    {
        $userIds = Teacher::withTrashed()->whereIn('id', $teacherIds)->whereNotNull('user_id')->pluck('user_id')->all();

        return DB::table('notifications')
            ->where('created_at', '>=', $selection->published_at)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $teacher) => $teacher
                    ->whereIn('type', self::TEACHER_NOTICES)
                    ->whereIn('notifiable_id', $userIds)
                    ->where('notifiable_type', (new User)->getMorphClass())
                    ->where('data->term_id', $selection->term_id)
                    ->where('data->modality_id', $selection->modality_id))
                ->orWhere(fn (Builder $heads) => $heads
                    ->where('type', SelectionFinishedWithPending::class)
                    ->where('data->parameters->seleccion', (string) $selection->getKey())))
            ->delete();
    }

    private function resetEntries(Selection $selection, bool $emptyQueue): int
    {
        if ($emptyQueue) {
            return $selection->entries()->delete();
        }

        $deleted = $selection->entries()->where('source', '!=', SelectionEntrySource::Csv->value)->delete();

        $selection->entries()->update([
            'status' => SelectionEntryStatus::Waiting,
            'position' => 0,
            'slot_index' => 0,
            'slot_starts_at' => null,
            'slot_ends_at' => null,
            'extra_slot_starts_at' => null,
            'extra_slot_ends_at' => null,
            'closed_at' => null,
            'closed_hours' => null,
            'out_of_band_acknowledged_at' => null,
            'notified_soon_at' => null,
            'notified_start_at' => null,
            'notified_extra_at' => null,
            'prior_choice_at' => null,
            'prior_choice_confirm_required_at' => null,
        ]);

        return $deleted;
    }
}
