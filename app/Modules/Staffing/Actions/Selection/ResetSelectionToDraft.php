<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\RevokeHourAllowance;
use App\Modules\Faculty\Events\TeachingHoursChanged;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherHourAllowance;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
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
 *   (09:00 a 14:00, de lunes a viernes) y la duración del turno que ya tenía;
 * - los renglones del CSV conservan sus criterios y su nombre resuelto, pero sin lo del turno ni el cierre (horario,
 *   lugar, `closed_*`, elección previa, la casilla de fuera de banda y las marcas de aviso) y esperando; los agregados se
 *   borran (el siguiente cálculo de la cola los vuelve a poner). Con `$emptyQueue` se borran todos, también en un
 *   borrador. No son catálogo ni bitácora: la historia queda en la bitácora;
 * - quita con RevokeHourAllowance las horas autorizadas en el periodo desde que se publicó (SEL-12 al terminar, SEL-16 al
 *   publicar; PublishSelection toma la hora de la publicación antes de autorizar) a los docentes de su cola, salvo a quien
 *   también está en la cola de otra selección no cancelada del periodo (de cualquier departamento o modalidad): esas
 *   horas pueden ser de la otra, así que se conservan y se cuentan aparte;
 * - borra las campanas que mandó desde que se publicó: las que llevan su id (`data.selection_id`) y el aviso de pendientes
 *   que lo lleva en sus parámetros. Las de antes del id, por el periodo y la modalidad, solo de los docentes de su cola
 *   que no están en otra selección del periodo. Compara `type` por igualdad con la lista de clases: la diagonal invertida
 *   es el escape de LIKE en PostgreSQL.
 *
 * SEL-22: con el orden fijo del departamento, los renglones del orden conservan su lugar y su turno (y la selección su
 * inicio, su ventana y la duración del turno), sin el cierre ni los avisos; los de elección previa se borran (el siguiente
 * cálculo los vuelve a poner). Con `$emptyQueue` se borran todos y la selección vuelve al orden por criterios.
 *
 * No mueve las cargas ni suelta grupos ni salones: eso va en operaciones aparte y explícitas. No avisa a nadie. Un
 * borrador sin `$emptyQueue` no cambia (ceros, sin bitácora); una cancelada no vuelve. Bitácora
 * `selection_reset_to_draft` con el estado de origen y cuántos renglones, autorizaciones y campanas quitó y cuántas
 * autorizaciones conservó.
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
     * @return array{entries: int, allowances: int, kept_allowances: int, notifications: int}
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

            $from = $selection->status;
            $teacherIds = $selection->entries()->whereNotNull('teacher_id')->pluck('teacher_id')->unique()->values()->all();
            $counts = ['entries' => 0, 'allowances' => 0, 'kept_allowances' => 0, 'notifications' => 0];

            $fixed = $selection->hasFixedOrder();

            if ($from === SelectionStatus::Draft) {
                if (! $emptyQueue) {
                    return $counts;
                }

                $counts['entries'] = $selection->entries()->delete();

                if ($counts['entries'] === 0 && ! $fixed) {
                    return $counts;
                }

                if ($fixed) {
                    $selection->update(self::criteriaDefaults());
                }
            } else {
                if ($selection->published_at !== null) {
                    $shared = $this->teachersInOtherSelections($selection, $teacherIds);
                    [$counts['allowances'], $counts['kept_allowances']] = $this->revokeAllowances($selection, $teacherIds, $shared, $actor);
                    $counts['notifications'] = $this->deleteNotifications($selection, array_values(array_diff($teacherIds, $shared)));
                }

                $keepsFixed = $fixed && ! $emptyQueue;
                $counts['entries'] = $keepsFixed ? $this->resetFixedEntries($selection) : $this->resetEntries($selection, $emptyQueue);

                $selection->update([
                    'status' => SelectionStatus::Draft,
                    'published_at' => null,
                    'extra_round_starts_at' => null,
                    'extra_round_ends_at' => null,
                    'finished_at' => null,
                    'cancelled_at' => null,
                    ...($keepsFixed ? [] : self::criteriaDefaults()),
                ]);
            }

            // Los renglones que se borran o vuelven a esperar cambian las horas del CSV de respaldo (HC-08, tarea 1.50).
            TeachingHoursChanged::dispatchFor($selection->term_id, $teacherIds);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_reset_to_draft')
                ->withProperties(['from' => $from->value, ...$counts, 'empty_queue' => $emptyQueue])
                ->log("Regresó a borrador la selección ({$from->label()}): quitó {$counts['entries']} renglones, {$counts['allowances']} autorizaciones de horas (conservó {$counts['kept_allowances']}) y {$counts['notifications']} avisos");

            return $counts;
        });
    }

    /**
     * Los docentes de la cola que también están en la cola de otra selección no cancelada del mismo periodo, de cualquier
     * departamento o modalidad.
     *
     * @param  list<string>  $teacherIds
     * @return list<string>
     */
    private function teachersInOtherSelections(Selection $selection, array $teacherIds): array
    {
        return SelectionEntry::query()
            ->whereIn('teacher_id', $teacherIds)
            ->whereHas('selection', fn ($query) => $query
                ->where('term_id', $selection->term_id)
                ->whereKeyNot($selection->getKey())
                ->where('status', '!=', SelectionStatus::Cancelled->value))
            ->distinct()
            ->pluck('teacher_id')
            ->all();
    }

    /**
     * @param  list<string>  $teacherIds
     * @param  list<string>  $shared  los que también están en otra selección del periodo: sus horas se conservan
     * @return array{0: int, 1: int} las quitadas y las conservadas
     */
    private function revokeAllowances(Selection $selection, array $teacherIds, array $shared, User $actor): array
    {
        $allowances = TeacherHourAllowance::query()
            ->where('term_id', $selection->term_id)
            ->whereIn('teacher_id', $teacherIds)
            ->where('granted_at', '>=', $selection->published_at)
            ->orderBy('teacher_id')
            ->get();
        [$kept, $revoked] = $allowances->partition(fn (TeacherHourAllowance $allowance): bool => in_array($allowance->teacher_id, $shared, true));

        foreach ($revoked as $allowance) {
            $this->revoke->handle($allowance, self::REVOKE_REASON, $actor);
        }

        return [$revoked->count(), $kept->count()];
    }

    /**
     * @param  list<string>  $exclusiveTeacherIds  los docentes de la cola que no están en otra selección del periodo
     */
    private function deleteNotifications(Selection $selection, array $exclusiveTeacherIds): int
    {
        $userIds = Teacher::withTrashed()->whereIn('id', $exclusiveTeacherIds)->whereNotNull('user_id')->pluck('user_id')->all();
        $id = (string) $selection->getKey();

        return DB::table('notifications')
            ->where('created_at', '>=', $selection->published_at)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $tagged) => $tagged
                    ->whereIn('type', [...self::TEACHER_NOTICES, SelectionFinishedWithPending::class])
                    ->where('data->selection_id', $id))
                ->orWhere(fn (Builder $heads) => $heads
                    ->where('type', SelectionFinishedWithPending::class)
                    ->where('data->parameters->seleccion', $id))
                ->orWhere(fn (Builder $untagged) => $untagged
                    ->whereIn('type', self::TEACHER_NOTICES)
                    ->whereNull('data->selection_id')
                    ->whereIn('notifiable_id', $userIds)
                    ->where('notifiable_type', (new User)->getMorphClass())
                    ->where('data->term_id', $selection->term_id)
                    ->where('data->modality_id', $selection->modality_id)))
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

    /**
     * Como la crea CreateSelection: orden por criterios, sin inicio y con la ventana por omisión y la duración del turno que ya tenía (SEL-08).
     *
     * @return array<string, mixed>
     */
    private static function criteriaDefaults(): array
    {
        return [
            'order_mode' => SelectionOrderMode::Criteria,
            'starts_at' => null,
            'first_round_ends_at' => null,
            'window_starts' => '09:00',
            'window_ends' => '14:00',
            'weekdays' => [1, 2, 3, 4, 5],
        ];
    }

    /**
     * SEL-22: los renglones del orden fijo conservan lugar y turno; se borran los de elección previa.
     */
    private function resetFixedEntries(Selection $selection): int
    {
        $deleted = $selection->entries()->whereNotNull('prior_choice_at')->delete();

        $selection->entries()->update([
            'status' => SelectionEntryStatus::Waiting,
            'extra_slot_starts_at' => null,
            'extra_slot_ends_at' => null,
            'closed_at' => null,
            'closed_hours' => null,
            'out_of_band_acknowledged_at' => null,
            'notified_soon_at' => null,
            'notified_start_at' => null,
            'notified_extra_at' => null,
            'prior_choice_confirm_required_at' => null,
        ]);

        return $deleted;
    }
}
