<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Events\SubjectEquivalenceChanged;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Declara dos materias equivalentes para la experiencia académica (EXP-03) o veta un par que su nombre casa (EXP-04).
 * Quién puede lo decide SubjectEquivalencePolicy antes de llamarla. El par se guarda en orden canónico y una sola vez:
 * si ya había renglón (activo o revocado), lo reusa con el tipo, la nota y el autor nuevos. En una transacción, con
 * bitácora; después del commit avisa con SubjectEquivalenceChanged.
 */
final class DeclareSubjectEquivalence
{
    /**
     * @throws ValidationException si es la misma materia
     */
    public function handle(Subject $a, Subject $b, SubjectEquivalenceKind $kind, ?User $by, ?string $notes = null): SubjectEquivalence
    {
        if ($a->is($b)) {
            throw ValidationException::withMessages(['equivalent_subject_id' => 'Una materia no se declara equivalente de sí misma.']);
        }

        [$first, $second] = strcmp($a->id, $b->id) < 0 ? [$a, $b] : [$b, $a];
        $notes = $notes === null || trim($notes) === '' ? null : trim($notes);

        return DB::transaction(function () use ($a, $b, $first, $second, $kind, $by, $notes): SubjectEquivalence {
            $equivalence = SubjectEquivalence::query()->withTrashed()->lockForUpdate()
                ->where('subject_id', $first->id)->where('equivalent_subject_id', $second->id)->first()
                ?? new SubjectEquivalence(['subject_id' => $first->id, 'equivalent_subject_id' => $second->id]);
            $old = $equivalence->exists ? $equivalence->only(['kind', 'is_active', 'notes']) : null;

            $equivalence->fill(['kind' => $kind, 'declared_by' => $by?->id, 'notes' => $notes, 'is_active' => true]);
            $equivalence->deleted_at = null;
            $equivalence->save();

            activity()
                ->performedOn($equivalence)
                ->event($old === null ? ActivityEvent::Created : ActivityEvent::Updated)
                ->withChanges(array_filter(['attributes' => $equivalence->only(['kind', 'is_active', 'notes']), 'old' => $old]))
                ->log($kind === SubjectEquivalenceKind::Equivalent
                    ? "Declaró equivalentes {$a->code} y {$b->code}"
                    : "Marcó que {$a->code} y {$b->code} no son equivalentes");

            SubjectEquivalenceChanged::dispatch([$first->id, $second->id]);

            return $equivalence;
        });
    }
}
