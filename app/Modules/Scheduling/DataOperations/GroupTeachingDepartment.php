<?php

namespace App\Modules\Scheduling\DataOperations;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Actions\TeachingDepartment\SetGroupTeachingDepartment;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Scheduling\Models\Group;

/**
 * `scheduling.group_teaching_department` (paquetes de datos, ADR-0042): el departamento que imparte un grupo (GD-01),
 * por su código. Pasa por SetGroupTeachingDepartment con sus guardas: el grupo sin docente y sin salón, las cargas
 * editables y sin grupo compartido vivo. Un grupo que ya tiene docente o salón se cambia en el mismo paquete quitándolos
 * antes (`staffing.group_teacher` y `scheduling.group_room` con null) y poniéndolos después.
 */
final class GroupTeachingDepartment implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly SetGroupTeachingDepartment $set) {}

    public static function type(): string
    {
        return 'scheduling.group_teaching_department';
    }

    public static function summary(): string
    {
        return 'Cambia el departamento que imparte un grupo (GD-01), por su código; el grupo debe estar sin docente y sin salón.';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            ...self::groupRules('grupo'),
            'departamento' => ['required', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $group = $this->group($this->term($fields['periodo']), $fields['grupo']);
        $department = $this->department($fields['departamento']);

        return new readonly class($this->set, $group, $department, self::groupLabel($group)) implements PreparedOperation
        {
            public function __construct(private SetGroupTeachingDepartment $set, private Group $group, private Department $department, private string $label) {}

            public function apply(User $actor): OperationOutcome
            {
                $group = $this->group->fresh();

                if ($group->teachingDepartmentId() === $this->department->getKey()) {
                    return OperationOutcome::unchanged("El grupo {$this->label} ya lo imparte {$this->department->name}");
                }

                $before = Department::withTrashed()->whereKey($group->teachingDepartmentId())->value('name');
                $this->set->handle($group, $this->department, $actor);

                return OperationOutcome::changed("El grupo {$this->label} lo imparte ahora {$this->department->name} (antes {$before})");
            }
        };
    }
}
