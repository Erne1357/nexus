<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La envoltura de toda edición de la retícula de un plan desde la revisión de Planes (tarea 1.166; RE6, CV23, RE11). La
 * corrección de una materia (CorrectPlanSubject) y, en las tareas que siguen, las ediciones de lugar, seriación,
 * especialidades y pendientes pasan por aquí con su Action de Academic como `$change`. Quién puede lo decide
 * CatalogReviewPolicy::correct antes de llamarla.
 *
 * En una transacción relee la revisión con bloqueo (así no se cruza con ValidateReview, y una corrección que llega con la
 * pantalla abierta después de validar se rechaza antes de escribir), exige que sea la revisión de Planes y que no esté
 * validada (RE6) y que el plan sea de ella (CV23), ejecuta el cambio y pasa la revisión a en revisión (StartReview,
 * CV-S4). No marca ni desmarca el plan: editar su retícula conserva su marca (RE11).
 */
final class EditPlanFromReview
{
    public function __construct(
        private readonly CatalogReviewRules $rules,
        private readonly StartReview $startReview,
    ) {}

    /**
     * @template T
     *
     * @param  callable(): T  $change  la Action de Academic que cambia la retícula
     * @return T
     *
     * @throws ValidationException en `status` o `record`
     */
    public function handle(CatalogReview $review, StudyPlan $plan, User $actor, callable $change): mixed
    {
        return DB::transaction(function () use ($review, $plan, $actor, $change): mixed {
            $review->setRawAttributes($review->newQuery()->lockForUpdate()->findOrFail($review->getKey())->getAttributes(), sync: true);

            $this->rules->ensureGridEditable($review);
            $this->rules->ensureContains($review, $plan);

            $result = $change();

            $this->startReview->handle($review, $actor);

            return $result;
        });
    }
}
