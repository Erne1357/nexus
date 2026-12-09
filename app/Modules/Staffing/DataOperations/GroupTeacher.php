<?php

namespace App\Modules\Staffing\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Actions\UnassignTeacher;
use Closure;

/**
 * `staffing.group_teacher` (paquetes de datos, ADR-0042): que un grupo tenga a un docente (por RFC) o a ninguno
 * (`docente: null`). Asigna con AssignTeacher (la carga en asignación, ajustes o re-análisis, HC-01 y HC-09 duros, el
 * motivo cubre HC-16) y quita con UnassignTeacher; las dos dejan su bitácora con el motivo.
 */
final class GroupTeacher implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly AssignTeacher $assign, private readonly UnassignTeacher $unassign) {}

    public static function type(): string
    {
        return 'staffing.group_teacher';
    }

    public static function summary(): string
    {
        return 'Asigna el docente de un grupo por su RFC, o lo quita con null; el motivo queda en el historial.';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            ...self::groupRules('grupo'),
            'docente' => ['present', 'nullable', 'string'],
            'motivo' => ['required', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $group = $this->group($this->term($fields['periodo']), $fields['grupo']);
        $rfc = $fields['docente'];
        // Un docente que da de alta una operación anterior del mismo paquete (faculty.teacher) todavía no existe al
        // preparar: se busca otra vez al aplicar, y si sigue sin existir el paquete falla completo, también en el simulacro.
        $known = $rfc === null ? null : Teacher::withTrashed()->where('rfc', mb_strtoupper(trim($rfc)))->first();
        $resolve = fn (): ?Teacher => $rfc === null ? null : ($known ?? $this->teacher($rfc));

        return new readonly class($this->assign, $this->unassign, $group, $resolve, $fields['motivo'], self::groupLabel($group)) implements PreparedOperation
        {
            public function __construct(
                private AssignTeacher $assign,
                private UnassignTeacher $unassign,
                private Group $group,
                private Closure $resolve,
                private string $reason,
                private string $label,
            ) {}

            public function apply(User $actor): OperationOutcome
            {
                $teacher = ($this->resolve)();
                $current = $this->group->fresh()->teacher_id;

                if ($current === $teacher?->getKey()) {
                    return OperationOutcome::unchanged($teacher === null
                        ? "El grupo {$this->label} ya no tiene docente"
                        : "El grupo {$this->label} ya es de {$teacher->name} ({$teacher->rfc})");
                }

                if ($teacher === null) {
                    $previous = Teacher::withTrashed()->whereKey($current)->first();
                    $this->unassign->handle($this->group, $actor, $this->reason, notify: false);

                    return OperationOutcome::changed("Quita a {$previous?->name} ({$previous?->rfc}) del grupo {$this->label}");
                }

                $this->assign->handle($this->group, $teacher, $actor, $this->reason, notify: false);

                return OperationOutcome::changed("Asigna a {$teacher->name} ({$teacher->rfc}) al grupo {$this->label}");
            }
        };
    }
}
