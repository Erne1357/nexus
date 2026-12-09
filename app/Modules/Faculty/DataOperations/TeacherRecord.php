<?php

namespace App\Modules\Faculty\DataOperations;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\CreateTeacher;
use App\Modules\Faculty\Models\Teacher;

/**
 * `faculty.teacher` (paquetes de datos, ADR-0042; tarea 1.142): da de alta un docente con su RFC, su nombre y su
 * departamento de adscripción, sin plazas (CreateTeacher: adscripción principal y usuario sin acceso). Si el RFC ya
 * existe, aunque esté borrado, no cambia nada: los cambios a un docente existente van por su ficha.
 */
final class TeacherRecord implements DataOperation
{
    public function __construct(private readonly CreateTeacher $create) {}

    public static function type(): string
    {
        return 'faculty.teacher';
    }

    public static function summary(): string
    {
        return 'Da de alta un docente (RFC, nombre y departamento), sin plazas; si el RFC ya existe no lo toca.';
    }

    public static function rules(): array
    {
        return [
            'rfc' => ['required', 'string', 'max:20'],
            'nombre' => ['required', 'string', 'max:255'],
            'departamento' => ['required', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $department = Department::query()->where('code', $fields['departamento'])->first()
            ?? throw new InvalidDataPackage("no existe el departamento {$fields['departamento']}");
        $rfc = mb_strtoupper(trim($fields['rfc']));

        return new readonly class($this->create, $department, $rfc, trim($fields['nombre'])) implements PreparedOperation
        {
            public function __construct(private CreateTeacher $create, private Department $department, private string $rfc, private string $name) {}

            public function apply(User $actor): OperationOutcome
            {
                $existing = Teacher::withTrashed()->where('rfc', $this->rfc)->first();

                if ($existing !== null) {
                    return OperationOutcome::unchanged("El docente {$this->rfc} ya existe ({$existing->name})");
                }

                $this->create->handle(['rfc' => $this->rfc, 'name' => $this->name], $this->department, $actor);

                return OperationOutcome::changed("Alta del docente {$this->name} ({$this->rfc}) en {$this->department->code}, sin plazas");
            }
        };
    }
}
