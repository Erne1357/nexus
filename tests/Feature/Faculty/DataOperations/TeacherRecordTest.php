<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\DataOperations\TeacherRecord;
use App\Modules\Faculty\Models\Teacher;
use Spatie\Activitylog\Models\Activity;

/*
| `faculty.teacher` (paquetes de datos, ADR-0042; tarea 1.142): da de alta un docente sin plazas con CreateTeacher, a
| nombre de quien aplica; un RFC que ya existe no se toca. Claves ficticias.
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    $this->department = Department::factory()->create(['code' => '990600']);
});

function teacherRecordApply(array $fields = []): OperationOutcome
{
    return app(TeacherRecord::class)
        ->prepare([...['rfc' => 'xaxx010101ab9', 'nombre' => 'Docente Nuevo', 'departamento' => '990600'], ...$fields])
        ->apply(test()->actor);
}

it('da de alta al docente con su adscripción principal y usuario sin acceso, a nombre de quien aplica', function () {
    $outcome = teacherRecordApply();

    $teacher = Teacher::query()->where('rfc', 'XAXX010101AB9')->sole();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('Alta del docente Docente Nuevo (XAXX010101AB9) en 990600, sin plazas')
        ->and($teacher->name)->toBe('Docente Nuevo')
        ->and($teacher->adscriptions()->where('is_primary', true)->pluck('department_id')->all())->toBe([$this->department->id])
        ->and($teacher->user?->password)->toBeNull()
        ->and(Activity::query()->where('subject_id', $teacher->id)->where('event', 'created')->sole()->causer_id)->toBe($this->actor->id);
});

it('si el RFC ya existe no cambia nada', function () {
    teacherRecordApply();

    $outcome = teacherRecordApply(['nombre' => 'Otro Nombre']);

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toBe('El docente XAXX010101AB9 ya existe (Docente Nuevo)')
        ->and(Teacher::query()->count())->toBe(1);
});

it('rechaza un departamento que no existe', function () {
    expect(fn () => teacherRecordApply(['departamento' => '000000']))->toThrow(InvalidDataPackage::class, 'no existe el departamento 000000');
});
