<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\DisableTeacher;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Inhabilitar» y «Fallecido» en la revisión de docentes (CV19, tarea 1.95, confirmado el 2 de diciembre de 2026): el
 * jefe deja al docente inactivo en todo el Tec con DisableTeacher, aunque esté en otro departamento (conserva sus
 * adscripciones, así que la revisión lo sigue mostrando con «Inactivos», CV14). Como en DischargeReviewTeacher, se le
 * quita la marca (CV-S7) y la revisión pasa a en revisión (StartReview, CV-S4). Quién puede lo deciden
 * CatalogReviewPolicy::correct y TeacherPolicy::disable (CV-S8) antes de llamarla.
 *
 * En una transacción relee la revisión con bloqueo, exige que no esté validada, que el docente sea suyo y que siga
 * activo (CV14).
 */
final class DisableReviewTeacher
{
    public function __construct(
        private readonly CatalogReviewRules $rules,
        private readonly DisableTeacher $disable,
        private readonly StartReview $startReview,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(CatalogReview $review, Teacher $teacher, User $actor, TeacherDeactivationReason $reason): Teacher
    {
        return DB::transaction(function () use ($review, $teacher, $actor, $reason): Teacher {
            $review->setRawAttributes($review->newQuery()->lockForUpdate()->findOrFail($review->getKey())->getAttributes(), sync: true);

            $this->rules->ensureOpen($review);
            $this->rules->ensureContains($review, $teacher);
            $this->rules->ensureNoInactiveTeachers($review, [$teacher->getKey()]); // CV14

            $this->disable->handle($teacher, $reason, $actor, ['department_id' => $review->department_id, 'review_id' => $review->getKey()]);
            $review->marks()->where('record_id', $teacher->getKey())->delete();

            $this->startReview->handle($review, $actor);

            return $teacher;
        });
    }
}
