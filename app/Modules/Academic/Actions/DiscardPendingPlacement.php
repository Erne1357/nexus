<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanPrerequisitePending;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * «No es de este plan» (CV24): Servicios Escolares descarta un lugar pendiente de la migración del SII que no pertenece a
 * la retícula del plan. El pendiente queda resuelto sin lugar (`resolved_at`, `resolved_by` y `discarded_at`), con
 * bitácora sobre él (quién, cuándo y el estado anterior). No toca el catálogo: la materia sigue en él y, si no tiene otro
 * lugar ni pendiente, queda suelta (CV21). Sin CurriculumChanged: la retícula no cambia. Quién puede lo decide la revisión
 * (EditPlanFromReview) antes de llamarla.
 *
 * Bloquea primero el plan, para escribir (`FOR UPDATE`), y luego el pendiente, en el mismo orden que ResolvePendingPlacement.
 * Un pendiente ya resuelto no se descarta, y uno de un plan borrado es un error sobre `pending` (R23).
 *
 * Los requisitos de la seriación del SII que el plan tenía esperando por esa materia (como materia o como requisito) no
 * pueden quedar esperando para siempre: se cierran en la misma transacción, con `applied_at` y la nota que lo dice, y
 * la bitácora del plan registra cuántos (supuesto por confirmar; el diseño no lo precisa).
 */
final class DiscardPendingPlacement
{
    public const string WAITING_NOTE = 'No entró: la materia se descartó de este plan.';

    /**
     * @throws ValidationException sobre `pending`
     */
    public function handle(StudyPlanSubjectPending $pending, User $user): StudyPlanSubjectPending
    {
        return DB::transaction(function () use ($pending, $user): StudyPlanSubjectPending {
            $plan = StudyPlan::withTrashed()->lockForUpdate()->findOrFail($pending->study_plan_id);

            if ($plan->trashed()) {
                throw ValidationException::withMessages(['pending' => "El plan {$plan->code} ya no existe."]);
            }

            $pending = StudyPlanSubjectPending::query()->with(['subject' => fn ($query) => $query->withTrashed()])->lockForUpdate()->findOrFail($pending->getKey());

            if ($pending->resolved_at !== null) {
                throw ValidationException::withMessages(['pending' => 'Este pendiente ya se resolvió.']);
            }

            $now = now();
            $pending->forceFill(['resolved_at' => $now, 'resolved_by' => $user->getKey(), 'discarded_at' => $now])->save();

            activity()
                ->performedOn($pending)
                ->causedBy($user)
                ->event(ActivityEvent::Updated)
                ->withChanges([
                    'attributes' => ['discarded_at' => $now->toIso8601String(), 'resolved_at' => $now->toIso8601String(), 'resolved_by' => $user->getKey()],
                    'old' => ['discarded_at' => null, 'resolved_at' => null, 'resolved_by' => null],
                ])
                ->log("Descartó el pendiente de la materia {$pending->subject->code} del plan {$plan->code}: no es de este plan");

            $this->closeWaiting($plan, $pending, $user);

            return $pending;
        });
    }

    /**
     * Cierra la seriación del SII que esperaba la materia descartada y lo deja en la bitácora del plan.
     */
    private function closeWaiting(StudyPlan $plan, StudyPlanSubjectPending $pending, User $user): void
    {
        $closed = StudyPlanPrerequisitePending::query()
            ->where('study_plan_id', $plan->getKey())
            ->whereNull('applied_at')
            ->where(fn ($query) => $query->where('subject_id', $pending->subject_id)->orWhere('prerequisite_subject_id', $pending->subject_id))
            ->lockForUpdate()
            ->get();

        if ($closed->isEmpty()) {
            return;
        }

        StudyPlanPrerequisitePending::query()->whereKey($closed->modelKeys())->update(['applied_at' => now(), 'note' => self::WAITING_NOTE]);

        $count = $closed->count();
        $what = $count === 1 ? '1 requisito de seriación que esperaba' : "{$count} requisitos de seriación que esperaban";

        activity()
            ->performedOn($plan)
            ->causedBy($user)
            ->event(ActivityEvent::Updated)
            ->withProperties(['subject_id' => $pending->subject_id, 'waiting_prerequisite_ids' => $closed->modelKeys()])
            ->log("Cerró {$what} la materia descartada {$pending->subject->code} del plan {$plan->code}");
    }
}
