<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\Academic\Actions\UpdateSubject;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;

/**
 * Corrige una materia desde la página de su plan en la revisión de Planes (tarea 1.166; CV22, RE10): con UpdateSubject, con
 * sus mismas reglas y vetos (desactivar una materia que los alumnos necesitan lo veta SubjectDeactivating), solo los campos
 * de FIELDS: la clave y el departamento no cambian (CV-S3). El cambio vale en todos los planes de la materia. No marca nada:
 * las materias colocadas se revisan con su plan. Todo dentro de EditPlanFromReview. Quién puede lo decide
 * CatalogReviewPolicy::correct antes de llamarla.
 */
final class CorrectPlanSubject
{
    /** Lo que se corrige desde el drawer del plan. */
    public const array FIELDS = ['name', 'theory_hours', 'practice_hours', 'credits', 'kind', 'needs_lab', 'is_active'];

    public function __construct(
        private readonly EditPlanFromReview $editPlan,
        private readonly UpdateSubject $updateSubject,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException si la materia no tiene lugar visible en el plan
     */
    public function handle(CatalogReview $review, StudyPlan $plan, Subject $subject, array $data, User $actor): Subject
    {
        return $this->editPlan->handle($review, $plan, $actor, function () use ($plan, $subject, $data): Subject {
            $placed = StudyPlanSubject::query()
                ->where('study_plan_id', $plan->getKey())
                ->where('subject_id', $subject->getKey())
                ->whereHas('subject')
                ->exists();

            if (! $placed) {
                throw (new ModelNotFoundException)->setModel(StudyPlanSubject::class, [$subject->getKey()]);
            }

            return $this->updateSubject->handle($subject, Arr::only($data, self::FIELDS));
        });
    }
}
