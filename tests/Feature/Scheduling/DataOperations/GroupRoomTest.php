<?php

use App\Modules\Academic\Models\Department;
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
use App\Modules\Scheduling\DataOperations\GroupRoom;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| `scheduling.group_room` (paquetes de datos, ADR-0042): que las sesiones presenciales de un grupo estén en un salón del
| campus del grupo, o sin salón. Pasa por AssignSessionRoom con sus guardas y su bitácora. Claves ficticias.
*/

beforeEach(function () {
    $this->actor = User::factory()->create();
    $this->term = Term::factory()->create(['code' => '20271']);
    $this->campus = Campus::factory()->create(['code' => 'C9']);
    $department = Department::factory()->create();
    AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $department->id]);
    $this->subject = Subject::factory()->create(['code' => 'XYZ-1001', 'department_id' => $department->id]);
    $this->group = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $this->subject->id, 'department_id' => $department->id, 'code' => 'F', 'capacity' => 30]);
    $building = Building::factory()->create(['campus_id' => $this->campus->id]);
    $this->room = Room::factory()->create(['building_id' => $building->id, 'code' => '101', 'capacity' => 40, 'department_id' => $department->id]);
    GroupSession::factory()->for($this->group)->on(1, '09:00', '11:00')->create();
    GroupSession::factory()->for($this->group)->on(3, '09:00', '11:00')->create();
});

function groupRoomApply(?string $room, array $group = ['materia' => 'XYZ-1001', 'codigo' => 'F']): OperationOutcome
{
    return app(GroupRoom::class)->prepare(['periodo' => '20271', 'grupo' => $group, 'salon' => $room])->apply(test()->actor);
}

it('pone el salón en todas las sesiones presenciales y deja la bitácora de cada una', function () {
    $outcome = groupRoomApply('101');

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('El grupo XYZ-1001 F queda en el salón 101 (2 sesiones)')
        ->and($this->group->sessions()->pluck('room_id')->unique()->all())->toBe([$this->room->id])
        ->and(Activity::query()->where('event', 'session_room_assigned')->where('causer_id', $this->actor->id)->count())->toBe(2);
});

it('repetirla no cambia nada', function () {
    groupRoomApply('101');
    $activities = Activity::query()->count();

    $outcome = groupRoomApply('101');

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toBe('El grupo XYZ-1001 F ya está en el salón 101')
        ->and(Activity::query()->count())->toBe($activities);
});

it('con null quita el salón', function () {
    groupRoomApply('101');

    $outcome = groupRoomApply(null);

    expect($outcome->changed)->toBeTrue()
        ->and($this->group->sessions()->whereNotNull('room_id')->exists())->toBeFalse();
});

it('una clave que no existe falla al resolver', function (?string $room, array $group, string $message) {
    expect(fn () => app(GroupRoom::class)->prepare(['periodo' => '20271', 'grupo' => $group, 'salon' => $room]))
        ->toThrow(InvalidDataPackage::class, $message);
})->with([
    'salón' => ['999', ['materia' => 'XYZ-1001', 'codigo' => 'F'], 'no existe el salón 999'],
    'materia' => ['101', ['materia' => 'NOP-0000', 'codigo' => 'F'], 'no existe la materia NOP-0000'],
    'grupo' => ['101', ['materia' => 'XYZ-1001', 'codigo' => 'Z'], 'no existe el grupo XYZ-1001 Z en 20271'],
    'campus que no es el del grupo' => ['101', ['materia' => 'XYZ-1001', 'codigo' => 'F', 'campus' => 'C1'], 'no es del campus C1'],
]);

it('una errata en las llaves del grupo hace fallar el paquete y la nombra', function () {
    $path = sys_get_temp_dir().'/nexus-paquete-'.bin2hex(random_bytes(6)).'.yaml';
    file_put_contents($path, "motivo: Prueba\noperaciones:\n  - {tipo: scheduling.group_room, periodo: \"20271\", grupo: {materia: XYZ-1001, codgo: F}, salon: \"101\"}\n");

    try {
        expect(fn () => app(ApplyDataPackage::class)->handle($path, $this->actor, dryRun: true))
            ->toThrow(InvalidDataPackage::class, 'operación 1 (scheduling.group_room): campo desconocido «grupo.codgo»');
    } finally {
        @unlink($path);
    }
});

it('HC-02: un salón que otro grupo ocupa a esa hora bloquea la operación con el mensaje del validador', function () {
    $other = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $this->subject->id, 'department_id' => $this->subject->department_id, 'code' => 'G']);
    GroupSession::factory()->for($other)->inRoom($this->room)->on(1, '10:00', '12:00')->create();

    expect(fn () => groupRoomApply('101'))->toThrow(ValidationException::class, 'ya está ocupado');

    expect($this->group->sessions()->whereNotNull('room_id')->exists())->toBeFalse();
});
