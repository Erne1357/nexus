<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * «Inhabilitar N» en la revisión de docentes (CV19, en bloque; confirmado el 4 de diciembre de 2026): los docentes que el
 * jefe eligió quedan inactivos en todo el Tec, cada uno como con «Inhabilitar» de su fila (DisableReviewTeacher, motivo
 * `unknown`, con su bitácora, su marca quitada y la revisión en revisión). Cada uno va en su propia transacción: el que ya
 * no se puede inhabilitar (otra sesión lo inhabilitó, la revisión se validó) se omite y se avisa, y los demás quedan.
 * Quién puede lo decide TeacherPolicy::disable, docente por docente, antes de llamarla.
 */
final class DisableReviewTeachers
{
    public function __construct(private readonly DisableReviewTeacher $disable) {}

    /**
     * @param  iterable<Teacher>  $teachers
     * @return array{disabled: list<string>, skipped: list<string>} los ids inhabilitados y «RFC: por qué» de los omitidos
     */
    public function handle(CatalogReview $review, iterable $teachers, User $actor): array
    {
        $result = ['disabled' => [], 'skipped' => []];

        foreach ($teachers as $teacher) {
            try {
                $this->disable->handle($review, $teacher, $actor, TeacherDeactivationReason::Unknown);
                $result['disabled'][] = $teacher->getKey();
            } catch (ValidationException $exception) {
                $result['skipped'][] = "{$teacher->rfc}: ".implode(' ', Arr::flatten($exception->errors()));
            }
        }

        return $result;
    }
}
