<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Actions\DataPackages\ApplyDataPackage;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\DataOperations\GroupTeachingDepartment;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| `scheduling.group_teaching_department` (paquetes de datos, ADR-0042): el departamento que imparte un grupo (GD-01), por
| su código, con SetGroupTeachingDepartment y sus guardas. Un grupo con docente y salón se cambia en el mismo paquete
| quitándolos antes y poniéndolos después. Claves y nombres ficticios.
*/

beforeEach(function () {
    Notification::fake();
    $this->actor = User::factory()->create();
    $pres = modalityOf('PRES');
    $this->campus = Campus::factory()->create(['code' => 'C9']);
    $this->term = Term::factory()->create(['code' => '20271']);
    $this->own = Department::factory()->create(['code' => '990600', 'name' => 'Departamento Propio']);
    $this->other = Department::factory()->create(['code' => '990700', 'name' => 'Departamento de la Materia']);
    foreach ([$this->own, $this->other] as $department) {
        AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create(['term_id' => $this->term->id, 'modality_id' => $pres->id, 'department_id' => $department->id]);
    }
    $career = Career::factory()->create(['code' => 'XCAR', 'department_id' => $this->own->id]);
    $this->group = Group::factory()->create([
        'term_id' => $this->term->id,
        'campus_id' => $this->campus->id,
        'modality_id' => $pres->id,
        'subject_id' => Subject::factory()->create(['code' => 'XYZ-2307', 'department_id' => $this->other->id])->id,
        'owner_career_id' => $career->id,
        'study_plan_id' => StudyPlan::factory()->create(['career_id' => $career->id])->id,
        'code' => 'G',
        'capacity' => 30,
    ]);
    $this->room = Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id, 'code' => '705', 'capacity' => 40, 'department_id' => $this->own->id]);
});

function groupTeachingApply(string $department): OperationOutcome
{
    return app(GroupTeachingDepartment::class)
        ->prepare(['periodo' => '20271', 'grupo' => ['materia' => 'XYZ-2307', 'codigo' => 'G'], 'departamento' => $department])
        ->apply(test()->actor);
}

it('GD-01: pasa el grupo al departamento que lo imparte y deja la bitácora', function () {
    $outcome = groupTeachingApply('990600');

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('El grupo XYZ-2307 G lo imparte ahora Departamento Propio (antes Departamento de la Materia)')
        ->and($this->group->fresh()->teachingDepartmentId())->toBe($this->own->id)
        ->and(Activity::query()->where('subject_id', $this->group->id)->where('causer_id', $this->actor->id)->exists())->toBeTrue();
});

it('repetirla no cambia nada y volver al de la materia guarda la omisión', function () {
    groupTeachingApply('990600');

    expect(groupTeachingApply('990600')->changed)->toBeFalse();

    $back = groupTeachingApply('990700');

    expect($back->changed)->toBeTrue()
        ->and($this->group->fresh()->teaching_department_id)->toBeNull();
});

it('GD-01: con docente la Action la bloquea', function () {
    $this->group->update(['teacher_id' => Teacher::factory()->create()->id]);

    expect(fn () => groupTeachingApply('990600'))->toThrow(ValidationException::class, 'Ya tiene docente');
});

it('un departamento que no existe falla al resolver', function () {
    expect(fn () => groupTeachingApply('000000'))->toThrow(InvalidDataPackage::class, 'no existe el departamento 000000');
});

it('en un paquete quita el docente y el salón, cambia el departamento y los vuelve a poner', function () {
    $teacher = Teacher::factory()->create(['rfc' => 'XAXX010101000']);
    $this->group->update(['teacher_id' => $teacher->id]);
    GroupSession::factory()->for($this->group)->inRoom($this->room)->on(1, '13:00', '14:00')->create();
    GroupSession::factory()->for($this->group)->inRoom($this->room)->on(2, '13:00', '14:00')->create();

    $yaml = implode("\n", [
        'motivo: El grupo lo imparte el departamento propio',
        'operaciones:',
        '  - {tipo: scheduling.group_room, periodo: "20271", grupo: {materia: XYZ-2307, codigo: G}, salon: null}',
        '  - {tipo: staffing.group_teacher, periodo: "20271", grupo: {materia: XYZ-2307, codigo: G}, docente: null, motivo: Cambio del departamento que lo imparte}',
        '  - {tipo: scheduling.group_teaching_department, periodo: "20271", grupo: {materia: XYZ-2307, codigo: G}, departamento: "990600"}',
        '  - {tipo: staffing.group_teacher, periodo: "20271", grupo: {materia: XYZ-2307, codigo: G}, docente: XAXX010101000, motivo: Cambio del departamento que lo imparte}',
        '  - {tipo: scheduling.group_room, periodo: "20271", grupo: {materia: XYZ-2307, codigo: G}, salon: "705"}',
        '',
    ]);
    $path = sys_get_temp_dir().'/nexus-paquete-imparte-'.bin2hex(random_bytes(6)).'.yaml';
    file_put_contents($path, $yaml);

    try {
        $dry = app(ApplyDataPackage::class)->handle($path, $this->actor, dryRun: true);

        expect(array_map(fn ($outcome): bool => $outcome->changed, $dry->outcomes))->toBe([true, true, true, true, true])
            ->and($this->group->fresh()->teaching_department_id)->toBeNull();

        app(ApplyDataPackage::class)->handle($path, $this->actor, dryRun: false);
        $fresh = $this->group->fresh();

        expect($fresh->teachingDepartmentId())->toBe($this->own->id)
            ->and($fresh->teacher_id)->toBe($teacher->id)
            ->and($fresh->sessions()->pluck('room_id')->unique()->all())->toBe([$this->room->id]);

        $again = app(ApplyDataPackage::class)->handle($path, $this->actor, dryRun: false);

        expect(array_map(fn ($outcome): bool => $outcome->changed, $again->outcomes))->toBe([true, true, false, true, true]);
    } finally {
        @unlink($path);
    }
});
