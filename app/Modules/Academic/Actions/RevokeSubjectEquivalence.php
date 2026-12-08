<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Events\SubjectEquivalenceChanged;
use App\Modules\Academic\Models\SubjectEquivalence;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Revoca una equivalencia declarada (EXP-03) o quita un veto (EXP-04): desactiva el renglón, nunca lo borra. Quién puede
 * lo decide SubjectEquivalencePolicy. Si ya estaba revocado no hace nada; si no, deja bitácora y, después del commit,
 * avisa con SubjectEquivalenceChanged.
 */
final class RevokeSubjectEquivalence
{
    public function handle(SubjectEquivalence $equivalence): SubjectEquivalence
    {
        return DB::transaction(function () use ($equivalence): SubjectEquivalence {
            $equivalence->setRawAttributes($equivalence->newQuery()->lockForUpdate()->findOrFail($equivalence->getKey())->getAttributes(), sync: true);

            if (! $equivalence->is_active) {
                return $equivalence;
            }

            $equivalence->is_active = false;
            $equivalence->save();
            $equivalence->loadMissing(['subject:id,code', 'equivalentSubject:id,code']);
            $pair = "{$equivalence->subject?->code} y {$equivalence->equivalentSubject?->code}";

            activity()
                ->performedOn($equivalence)
                ->event(ActivityEvent::Updated)
                ->withChanges(['attributes' => ['is_active' => false], 'old' => ['is_active' => true]])
                ->log($equivalence->kind === SubjectEquivalenceKind::Equivalent ? "Quitó la equivalencia de {$pair}" : "Quitó el veto de {$pair}");

            SubjectEquivalenceChanged::dispatch([$equivalence->subject_id, $equivalence->equivalent_subject_id]);

            return $equivalence;
        });
    }
}
