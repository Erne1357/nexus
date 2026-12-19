<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\Academic\Actions\UpdateCareer;
use App\Modules\Academic\Actions\UpdateStudyPlan;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CV20: el jefe de Servicios Escolares activa o desactiva una carrera o un plan desde la revisión, con aviso pero sin
 * veto. Desactivar una carrera solo cierra el nuevo ingreso: no desactiva sus planes (RE9) y se puede con alumnos
 * activos (RE7); lo que el modal advierte lo dice la pantalla. No marca el registro como revisado: cambiar el estado no
 * es decir que está bien (CV7); sí pasa la revisión a en revisión (StartReview, CV-S4).
 *
 * En una transacción con la revisión bloqueada (así no se cruza con ValidateReview) exige que no esté validada y que el
 * registro sea suyo (CatalogReviewRules), delega en UpdateCareer o UpdateStudyPlan y, si el estado cambió, lo deja en la
 * bitácora de la revisión con los alumnos activos que tenía. Activar lo que ya está activo no escribe. Quién puede lo
 * decide CatalogReviewPolicy::correct antes de llamarla.
 */
final class SetRecordActive
{
    public function __construct(
        private readonly CatalogReviewRules $rules,
        private readonly StartReview $startReview,
        private readonly UpdateCareer $updateCareer,
        private readonly UpdateStudyPlan $updateStudyPlan,
        private readonly StudyPlanFactsQuery $facts,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(CatalogReview $review, Model $record, bool $active, User $actor): Model
    {
        if (! in_array($review->catalog, [Catalog::Careers, Catalog::StudyPlans], true)) {
            throw ValidationException::withMessages(['record' => 'Solo las carreras y los planes se activan o desactivan desde la revisión.']);
        }

        return DB::transaction(function () use ($review, $record, $active, $actor): Model {
            $review->setRawAttributes($review->newQuery()->lockForUpdate()->findOrFail($review->getKey())->getAttributes(), sync: true);

            $this->rules->ensureOpen($review);
            $this->rules->ensureContains($review, $record);

            $record->discardChanges();
            $record->syncChanges();

            $record instanceof Career
                ? $this->updateCareer->handle($record, ['is_active' => $active])
                : $this->updateStudyPlan->handle($record, ['is_active' => $active]);

            if (! $record->wasChanged('is_active')) {
                return $record;
            }

            $students = $record instanceof Career
                ? ($this->facts->activeStudentsByCareer()[$record->getKey()] ?? 0)
                : ($this->facts->activeStudents()[$record->getKey()] ?? 0);
            $what = $record instanceof StudyPlan ? 'el plan' : 'la carrera';

            activity()
                ->performedOn($review)
                ->causedBy($actor)
                ->event($active ? 'activated' : 'deactivated')
                ->withProperties(['record' => $record->getKey(), 'code' => $record->code, 'active_students' => $students])
                ->log(($active ? 'Activó' : 'Desactivó')." {$what} {$record->code} en {$review->title}");

            $this->startReview->handle($review, $actor);

            return $record;
        });
    }
}
