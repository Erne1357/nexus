<?php

namespace App\Modules\Faculty\Actions;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Inhabilitar» y «Fallecido» (CV19, tarea 1.95, confirmado el 2 de diciembre de 2026): el docente queda inactivo en
 * todo el Tec y su cuenta se inhabilita (SetTeacherActive, que sincroniza su acceso), aunque esté adscrito a otro
 * departamento. Sus adscripciones se conservan, así que la revisión de docentes lo sigue mostrando con «Inactivos».
 * Solo el admin o la Subdirección lo reactivan. Quién puede lo decide TeacherPolicy::disable antes de llamarla.
 *
 * En una transacción relee al docente con bloqueo; si ya está inactivo se rechaza (CV14). Deja en su bitácora el
 * evento `disabled` con el motivo y, si vino de la validación, el departamento y la revisión.
 */
final class DisableTeacher
{
    public function __construct(private readonly SetTeacherActive $setTeacherActive) {}

    /**
     * @param  array{department_id?: ?string, review_id?: ?string}  $context  de dónde se hizo, para la bitácora
     *
     * @throws ValidationException
     */
    public function handle(Teacher $teacher, TeacherDeactivationReason $reason, ?User $actor = null, array $context = []): Teacher
    {
        return DB::transaction(function () use ($teacher, $reason, $actor, $context): Teacher {
            $teacher->setRawAttributes($teacher->newQuery()->lockForUpdate()->findOrFail($teacher->getKey())->getAttributes(), sync: true);

            if (! $teacher->is_active) {
                throw ValidationException::withMessages(['teacher' => 'El docente ya está inactivo.']);
            }

            $this->setTeacherActive->handle($teacher, false, $reason);

            activity()
                ->performedOn($teacher)
                ->causedBy($actor)
                ->event('disabled')
                ->withProperties(['reason' => $reason->value, ...array_filter($context, filled(...))])
                ->log(match ($reason) {
                    TeacherDeactivationReason::Deceased => "Registró que el docente {$teacher->rfc} falleció",
                    TeacherDeactivationReason::Unknown => "Inhabilitó al docente {$teacher->rfc}",
                });

            return $teacher;
        });
    }
}
