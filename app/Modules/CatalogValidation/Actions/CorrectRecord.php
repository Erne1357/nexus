<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\Academic\Actions\UpdateCareer;
use App\Modules\Academic\Actions\UpdateStudyPlan;
use App\Modules\Academic\Actions\UpdateSubject;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\UpdateRoom;
use App\Modules\Faculty\Actions\AddPosition;
use App\Modules\Faculty\Actions\UpdatePosition;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El jefe corrige un registro de su revisión mientras no está validada (reglas-de-negocio.md, "Validación de
 * catálogos"): materias, carreras y planes de su departamento y el correo institucional de sus docentes (CV1, con
 * UpdateTeacher y las reglas de AC-06) y sus salones en cualquier campus (CV2, confirmado el 12 de noviembre de 2026),
 * con la Action de actualización del módulo dueño, que hace cumplir sus reglas y sus vetos (desactivar una materia que
 * los alumnos necesitan, por ejemplo) y deja su propia bitácora y su evento. Lo demás del docente se corrige en
 * Faculty; darlo de baja o agregarlo son DischargeReviewTeacher y AddReviewTeacher. Dar de alta sigue siendo del admin.
 *
 * CV17 (confirmado el 26 de noviembre de 2026): de un docente el jefe corrige casi todo, con UpdateTeacher (nombre,
 * grado, correo, correo institucional y fecha de ingreso) y con AddPosition y UpdatePosition (`positions`: plazas con
 * su tipo, horas y vigencia; una con `id` se cambia, una sin `id` se agrega y cerrarla es ponerle fin de vigencia), todo
 * con la bitácora de esas Actions. El RFC no se cambia: se ignora.
 * Quién puede lo decide CatalogReviewPolicy::correct antes de llamarla (y, en docentes,
 * TeacherPolicy::updateInstitutionalEmail).
 *
 * Quita lo que ata el registro al SII o a su departamento (CV-S3, supuesto por confirmar): la clave, el
 * departamento, la carrera dueña de un plan y el campus de un salón, que sigue a su edificio (UpdateRoom, CV-S10); de un
 * docente solo pasa el correo institucional. Tampoco activa ni desactiva carreras ni planes con esta Action: Servicios
 * Escolares lo hace con SetRecordActive (CV20), que avisa los alumnos activos del plan. Las materias sí se
 * desactivan aquí, porque SubjectDeactivating las veta. Todo en una transacción con
 * la revisión bloqueada (así no se cruza con ValidateReview): exige que no esté validada y que el registro sea
 * suyo, delega y marca el registro como revisado (MarkRecordsReviewed, CV7), también si no cambió nada: guardar sin
 * cambios es decir que está bien (CV-S7, D9, confirmado el 14 de noviembre de 2026); salvo un plan con materias por
 * colocar, que se guarda sin marcarlo (RE5). Si algo cambió, pasa la revisión a
 * en revisión (StartReview, CV-S4); marcar uno nuevo también la pasa.
 */
final class CorrectRecord
{
    public function __construct(
        private readonly CatalogReviewRules $rules,
        private readonly StartReview $startReview,
        private readonly MarkRecordsReviewed $markRecords,
        private readonly StudyPlanFactsQuery $facts,
        private readonly UpdateSubject $updateSubject,
        private readonly UpdateCareer $updateCareer,
        private readonly UpdateStudyPlan $updateStudyPlan,
        private readonly UpdateRoom $updateRoom,
        private readonly UpdateTeacher $updateTeacher,
        private readonly AddPosition $addPosition,
        private readonly UpdatePosition $updatePosition,
    ) {}

    /**
     * @param  array<string, mixed>  $data  lo que acepta la Action del módulo dueño
     *
     * @throws ValidationException
     */
    public function handle(CatalogReview $review, Model $record, array $data, User $actor): Model
    {
        $data = $review->catalog === Catalog::Teachers
            ? Arr::only($data, [...UpdateTeacher::FIELDS, 'positions'])
            : Arr::except($data, self::lockedFields($review->catalog));

        $positions = $review->catalog === Catalog::Teachers ? Arr::pull($data, 'positions') : null;

        return DB::transaction(function () use ($review, $record, $data, $positions, $actor): Model {
            $review->setRawAttributes($review->newQuery()->lockForUpdate()->findOrFail($review->getKey())->getAttributes(), sync: true);

            $this->rules->ensureOpen($review);
            $this->rules->ensureContains($review, $record);
            $this->rules->ensureNoInactiveTeachers($review, [$record->getKey()]); // CV14

            $record->discardChanges();
            $record->syncChanges();

            match ($review->catalog) {
                Catalog::Subjects => $this->updateSubject->handle($record, $data),
                Catalog::Careers => $this->updateCareer->handle($record, $data),
                Catalog::StudyPlans => $this->updateStudyPlan->handle($record, $data),
                Catalog::Rooms => $this->updateRoom->handle($record, $data),
                Catalog::Teachers => $this->updateTeacher->handle($record, $data, $actor),
            };

            if ($record instanceof Teacher && $positions !== null && $this->correctPositions($record, $positions)) {
                // Sin cambios en el docente pero con plazas nuevas: el modelo lo dice para que la revisión pase a en revisión.
                $record->wasChanged() || $record->touch();
            }

            // RE5: un plan con materias por colocar se guarda sin marcarlo: queda por revisar (review.php lo dice).
            if ($review->catalog !== Catalog::StudyPlans || $this->facts->pendingPlacements([$record->getKey()]) === []) {
                $this->markRecords->handle($review, [$record->getKey()], $actor);
            }

            if ($record->wasChanged()) {
                $this->startReview->handle($review, $actor);
            }

            return $record;
        });
    }

    /**
     * Aplica las plazas que llegan (CV16) y dice si algo cambió. Una con `id` que no cambia no se toca, así una plaza
     * importada que ya no cumple PositionRules no estorba. Los errores salen en `positions.<fila>.<campo>`.
     *
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws ValidationException
     */
    private function correctPositions(Teacher $teacher, array $rows): bool
    {
        $current = $teacher->positions()->get()->keyBy(fn (TeacherPosition $position): string => (string) $position->getKey());
        $changed = false;
        $errors = [];

        foreach (array_values($rows) as $index => $row) {
            $id = $row['id'] ?? null;
            $values = Arr::only($row, ['kind', 'category', 'base_hours', 'valid_from', 'valid_to']);

            try {
                if ($id === null || $id === '') {
                    $this->addPosition->handle($teacher, $values);
                    $changed = true;

                    continue;
                }

                $position = $current->get((string) $id)
                    ?? throw ValidationException::withMessages(['position' => 'Esa plaza no es de este docente.']);

                if (! $this->samePosition($position, $values)) {
                    $this->updatePosition->handle($position, $values);
                    $changed = true;
                }
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $errors["positions.{$index}.{$field}"] = $messages;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function samePosition(TeacherPosition $position, array $values): bool
    {
        return (string) ($values['kind'] ?? '') === $position->kind->value
            && (string) ($values['category'] ?? '') === (string) $position->category
            && (string) ($values['base_hours'] ?? '') === (string) $position->base_hours
            && (string) ($values['valid_from'] ?? '') === (string) $position->valid_from?->toDateString()
            && (string) ($values['valid_to'] ?? '') === (string) $position->valid_to?->toDateString();
    }

    /**
     * Lo que el jefe no cambia al corregir (CV-S3).
     *
     * @return list<string>
     */
    private static function lockedFields(Catalog $catalog): array
    {
        return match ($catalog) {
            Catalog::Subjects => ['code', 'department_id'],
            Catalog::Careers => ['code', 'department_id', 'is_active'],
            Catalog::StudyPlans => ['code', 'career_id', 'is_active'],
            Catalog::Rooms => ['code', 'department_id', 'campus_id'],
            Catalog::Teachers => [],
        };
    }
}
