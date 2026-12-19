<?php

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Actions\DataPackages\ApplyDataPackage;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\DataOperations\GroupTeacher;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| `staffing.group_teacher` (paquetes de datos, ADR-0042): que un grupo tenga a un docente por su RFC, o a ninguno. Asigna
| con AssignTeacher y quita con UnassignTeacher, con sus reglas y su bitácora. Nombres y RFC ficticios.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
    $this->teacher = $this->world->teacher(name: 'Docente Ficticio', entry: []);
    $this->teacher->update(['rfc' => 'XAXX010101000']);
    $this->group = $this->world->group('C');
});

function groupTeacherApply(Group $group, ?string $rfc, string $reason = 'Corrección de datos'): OperationOutcome
{
    return app(GroupTeacher::class)->prepare([
        'periodo' => test()->world->term->code,
        'grupo' => ['materia' => $group->subject->code, 'codigo' => $group->code],
        'docente' => $rfc,
        'motivo' => $reason,
    ])->apply(test()->world->admin);
}

it('asigna al docente con el motivo en el historial y la bitácora a nombre de quien corre el paquete', function () {
    $outcome = groupTeacherApply($this->group, 'XAXX010101000', 'Reversión de la prueba');

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe("Asigna a Docente Ficticio (XAXX010101000) al grupo {$this->group->subject->code} C")
        ->and($this->group->fresh()->teacher_id)->toBe($this->teacher->id)
        ->and(GroupTeacherAssignment::query()->current()->where('group_id', $this->group->id)->sole()->reason)->toBe('Reversión de la prueba')
        ->and(Activity::query()->where('event', 'teacher_assigned')->sole()->causer_id)->toBe($this->world->admin->id);
});

it('repetirla no cambia nada', function () {
    groupTeacherApply($this->group, 'XAXX010101000');
    $activities = Activity::query()->count();

    $outcome = groupTeacherApply($this->group, 'xaxx010101000');

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toContain('ya es de Docente Ficticio')
        ->and(Activity::query()->count())->toBe($activities);
});

it('con null quita al docente, y repetirla no cambia nada', function () {
    groupTeacherApply($this->group, 'XAXX010101000');

    $outcome = groupTeacherApply($this->group, null, 'Reversión de la prueba');
    $again = groupTeacherApply($this->group, null);

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe("Quita a Docente Ficticio (XAXX010101000) del grupo {$this->group->subject->code} C")
        ->and($this->group->fresh()->teacher_id)->toBeNull()
        ->and(Activity::query()->where('event', 'teacher_unassigned')->sole()->properties['reason'])->toBe('Reversión de la prueba')
        ->and($again->changed)->toBeFalse()
        ->and($again->line)->toContain('ya no tiene docente');
});

it('un RFC que no existe falla al resolver', function () {
    expect(fn () => groupTeacherApply($this->group, 'XEXX010101000'))
        ->toThrow(InvalidDataPackage::class, 'no existe el docente XEXX010101000');
});

it('la regla de la carga bloquea: con la carga en borrador no se asignan docentes', function () {
    $this->world->load->update(['status' => LoadStatus::Draft]);

    expect(fn () => groupTeacherApply($this->group, 'XAXX010101000'))->toThrow(ValidationException::class, 'los docentes se asignan en');

    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('HC-01: no asigna a un docente que se empalma consigo mismo', function () {
    $other = $this->world->group('D');
    groupTeacherApply($other, 'XAXX010101000');

    expect(fn () => groupTeacherApply($this->group, 'XAXX010101000'))->toThrow(ValidationException::class, 'Docente Ficticio ya da');

    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('asigna y quita sin avisar al docente (los paquetes no mandan avisos uno por uno)', function () {
    Notification::fake();

    groupTeacherApply($this->group, $this->teacher->rfc);
    groupTeacherApply($this->group, null);

    Notification::assertNothingSent();
});

it('asigna a un docente que da de alta una operación anterior del mismo paquete, también en el simulacro', function () {
    $term = $this->world->term->code;
    $department = $this->world->department->code;
    $subject = $this->group->subject->code;
    $path = sys_get_temp_dir().'/nexus-paquete-alta-'.bin2hex(random_bytes(6)).'.yaml';
    file_put_contents($path, <<<YAML
        motivo: Alta y asignación en un solo paquete
        operaciones:
          - tipo: faculty.teacher
            rfc: XBXX010101000
            nombre: Docente Nuevo
            departamento: "{$department}"
          - tipo: staffing.group_teacher
            periodo: "{$term}"
            grupo: {materia: {$subject}, codigo: C}
            docente: XBXX010101000
            motivo: Asignada por la jefatura
        YAML);

    try {
        $dry = app(ApplyDataPackage::class)->handle($path, $this->world->admin, dryRun: true);
        $real = app(ApplyDataPackage::class)->handle($path, $this->world->admin, dryRun: false);
    } finally {
        @unlink($path);
    }

    expect(array_map(fn ($outcome): bool => $outcome->changed, $dry->outcomes))->toBe([true, true])
        ->and(array_map(fn ($outcome): bool => $outcome->changed, $real->outcomes))->toBe([true, true])
        ->and($this->group->fresh()->teacher?->rfc)->toBe('XBXX010101000');
});
