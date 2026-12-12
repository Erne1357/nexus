<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\Concerns\ReschedulesSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SEL-28. El administrador le da más tiempo al turno de un docente: el fin de ese turno se recorre de 1 a 120 minutos y
 * nada más cambia. Los demás turnos se quedan a su hora aunque se encimen con el alargado: quien sigue empieza a su hora
 * mientras el otro termina (decisión del usuario del 8 de diciembre de 2026). A quien comparte el turno (empate) no se le
 * alarga. Mismas condiciones de estado que SEL-25 (MoveSelectionTurn::refusal): publicada o en curso, antes de la ronda
 * extra. El renglón espera (`waiting`) y su turno no ha terminado; uno vencido se reprograma con MoveSelectionTurn. Igual
 * con el orden fijo del departamento (SEL-22).
 *
 * En una transacción, bajo el candado de la selección, escribe el fin nuevo (las marcas de aviso se quedan: el inicio no
 * cambia), recalcula el fin de la primera ronda (RecomputeSelectionOrder::refreshFirstRoundEnd) y deja la bitácora
 * `selection_turn_extended` con los minutos y el fin anterior y el nuevo. Ya confirmada, le avisa su turno
 * (SelectionTurnPublished; su correo, con el envío `staffing.selection_turn_changed` encendido, CE-03).
 */
final class ExtendSelectionTurn
{
    use ReschedulesSelectionTurns;

    public const MAX_MINUTES = 120;

    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * Por qué no se le puede dar más tiempo a ese renglón, o null si se puede (sin mirar los minutos): las condiciones de
     * SEL-25 (MoveSelectionTurn::refusal) y que espere con su turno sin terminar. «Turnos del día» lo usa para ofrecer
     * «Dar más tiempo» solo donde cabe y decir por qué no.
     */
    public static function refusal(Selection $selection, SelectionEntry $entry, ?CarbonInterface $now = null): ?string
    {
        return MoveSelectionTurn::refusal($selection, $entry) ?? match (true) {
            $entry->slot_ends_at === null => 'No tiene turno.',
            $entry->status !== SelectionEntryStatus::Waiting || $entry->slot_ends_at->lessThanOrEqualTo($now ?? CarbonImmutable::now()) => 'Su turno ya terminó: para darle otro, usa «Cambiar turno».',
            default => null,
        };
    }

    /**
     * @return SelectionEntry el renglón con su fin nuevo (`slot_ends_at`)
     *
     * @throws AuthorizationException si quien actúa no administra la selección
     * @throws ValidationException con la clave `minutes`
     */
    public function handle(SelectionEntry $entry, int $minutes, User $actor): SelectionEntry
    {
        Gate::forUser($actor)->authorize('manage', $entry->selection);

        if ($minutes < 1 || $minutes > self::MAX_MINUTES) {
            throw ValidationException::withMessages(['minutes' => 'Los minutos de más van de 1 a '.self::MAX_MINUTES.'.']);
        }

        [$selection, $entry] = DB::transaction(function () use ($entry, $minutes, $actor): array {
            $selection = $this->lockSelectionTurns($entry->selection_id);
            $entry = SelectionEntry::query()->lockForUpdate()->findOrFail($entry->getKey())->load('teacher.user');

            $refusal = self::refusal($selection, $entry);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['minutes' => $refusal]);
            }

            $before = self::turn($entry->slot_starts_at, $entry->slot_ends_at);
            $from = $entry->slot_ends_at->toIso8601String();
            $endsAt = $entry->slot_ends_at->setTimezone(config('app.timezone'))->addMinutes($minutes);

            $entry->update(['slot_ends_at' => $endsAt]);
            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_turn_extended')
                ->withProperties(['entry_id' => $entry->getKey(), 'teacher_id' => $entry->teacher_id, 'minutes' => $minutes, 'from' => ['ends_at' => $from], 'to' => ['ends_at' => $endsAt->toIso8601String()]])
                ->log("Dio {$minutes} minutos más al turno de {$entry->teacher?->name}: del {$before} al ".self::turn($entry->slot_starts_at, $endsAt).' (SEL-28)');

            return [$selection, $entry];
        });

        $this->announceTurns($selection, [$entry]);

        return $entry;
    }
}
