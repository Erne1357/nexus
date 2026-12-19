<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\LoadSnapshot;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Models\ScheduleConflict;
use App\Modules\Staffing\Queries\CurrentLoadQuery;
use App\Modules\Staffing\Queries\TeacherSearchQuery;
use App\Modules\Staffing\Rules\SessionChips;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Staffing\AssignmentWorld;

/*
| CurrentLoadQuery (tarea 1.57, SEL-18): los grupos del departamento por materia, con sus cuentas y filtros.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $isc = $this->isc = $this->world->career('ISC');
    $icbs = $this->world->career('ICBS');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->redes = $this->world->subject('SCD-1021', 'Redes de Computadoras');
    $this->poo->update(['required_space' => RequiredSpace::Aula]);

    $this->g1 = $this->world->group($this->poo, $isc, 'G', 4, [[2, '13:00', '15:00']]);
    $this->g2 = $this->world->group($this->poo, $isc, 'D', 2, [[1, '10:00', '11:00']]);
    $this->g3 = $this->world->group($this->redes, $icbs, 'H', 1, []);
    $this->g1->update(['teacher_id' => $this->world->teacher('Ana Ruiz')->id]);
    ScheduleConflict::factory()->forGroup($this->g2)->create(['rule' => 'HC-01']);
    ScheduleConflict::factory()->forGroup($this->g1)->soft()->create();

    $this->board = fn (?string $campus = null) => app(CurrentLoadQuery::class)->board($this->world->term->id, modalityOf('PRES')->id, $this->world->department->id, $campus);
});

it('SEL-18: agrupa por materia ordenada por su semestre más bajo y sus grupos por semestre y clave', function () {
    $board = ($this->board)();

    expect(array_map(fn ($subject) => $subject->subject->code, $board->subjects))->toBe(['SCD-1021', 'SCC-1013'])
        ->and(array_map(fn ($row) => $row->group->code, $board->subjects[1]->groups))->toBe(['D', 'G'])
        ->and($board->total())->toBe(3)
        ->and($board->withTeacher())->toBe(1);
});

it('cuenta cada filtro rápido sobre los grupos de la carga; el choque suave no cuenta', function () {
    $board = ($this->board)();

    expect($board->count('todos'))->toBe(3)
        ->and($board->count('sin_docente'))->toBe(2)
        ->and($board->count('sin_salon'))->toBe(2)
        ->and($board->count('choque'))->toBe(1)
        ->and($board->count('sin_espacio'))->toBe(1);
});

it('filtra por estado, carrera y búsqueda (sin acentos) y omite las materias sin grupos a la vista', function () {
    $board = ($this->board)();
    $codes = fn (array $subjects) => array_map(fn ($subject) => array_map(fn ($row) => $row->group->code, $subject->groups), $subjects);

    expect($codes($board->filtered('choque', '', '')))->toBe([['D']])
        ->and($codes($board->filtered('todos', 'ICBS', '')))->toBe([['H']])
        ->and($codes($board->filtered('todos', '', 'programacion')))->toBe([['D', 'G']])
        ->and($codes($board->filtered('todos', '', 'ANA ruiz')))->toBe([['G']])
        ->and($board->filtered('choque', '', 'redes'))->toBe([]);
});

it('SEL-18: los choques duros resueltos no se listan y los grupos cancelados no cuentan', function () {
    ScheduleConflict::query()->where('group_id', $this->g2->id)->update(['resolved_at' => now()]);
    $this->g3->update(['status' => GroupStatus::Cancelled]);

    $board = ($this->board)();

    expect($board->count('choque'))->toBe(0)
        ->and($board->total())->toBe(2);
});

it('SessionChips junta días seguidos con las mismas horas y salón, y separa los distintos', function () {
    $session = fn (int $day, string $room = '703', bool $virtual = false) => ['day' => $day, 'starts_at' => '10:00:00', 'ends_at' => '11:00:00', 'room' => $room, 'virtual' => $virtual];

    expect(array_column(SessionChips::of([$session(1), $session(2), $session(3), $session(4), $session(5)]), 'label'))->toBe(['Lu–Vi 10–11'])
        ->and(array_column(SessionChips::of([$session(1), $session(3)]), 'label'))->toBe(['Lu/Mi 10–11'])
        ->and(SessionChips::of([$session(1), $session(2, '704')]))->toHaveCount(2);
});

it('SEL-18: el cajón lee por la Query: la sesión es del grupo (404 si no), la retícula es la de su modalidad y la carga la de su departamento', function () {
    $query = app(CurrentLoadQuery::class);
    $session = $this->g1->sessions()->first();

    expect($query->sessionOrFail($this->g1, $session->id)->is($session))->toBeTrue()
        ->and($query->gridOf($this->g1)->blocks)->not->toBeEmpty()
        ->and($query->loadOf($this->g1)?->department_id)->toBe($this->world->department->id);

    expect(fn () => $query->sessionOrFail($this->g2, $session->id))->toThrow(ModelNotFoundException::class);
});

it('HC-21: la búsqueda de docente resuelve el grupo por la Query', function () {
    expect(app(TeacherSearchQuery::class)->groupOrFail($this->g1->id)->is($this->g1))->toBeTrue();
});

it('HC-23: marca «Salones distintos» al grupo con más de un salón entre sus sesiones y no cuenta sin salón ni virtuales', function () {
    $building = Building::factory()->create(['campus_id' => $this->world->campus->id]);
    [$a, $b] = [Room::factory()->for($building)->create(['code' => '704']), Room::factory()->for($building)->create(['code' => '705'])];
    $one = $this->world->group($this->redes, $this->isc, 'U', 3, []);
    $two = $this->world->group($this->redes, $this->isc, 'W', 3, []);
    $partial = $this->world->group($this->redes, $this->isc, 'X', 3, []);
    foreach ([[$one, [$a, $a]], [$two, [$a, $b]], [$partial, [$a, null]]] as $i => [$group, $rooms]) {
        foreach ($rooms as $day => $room) {
            $session = GroupSession::factory()->for($group)->on($day + 1, sprintf('%02d:00', 8 + $i), sprintf('%02d:50', 8 + $i));
            ($room === null ? $session : $session->inRoom($room))->create();
        }
    }
    GroupSession::factory()->for($partial)->virtual()->on(5, '08:00', '09:00')->create();

    $rows = collect(($this->board)()->subjects)->flatMap(fn ($subject) => $subject->groups)->keyBy(fn ($row) => $row->group->code);

    expect($rows['U']->mixedRooms)->toBeFalse()
        ->and($rows['W']->mixedRooms)->toBeTrue()
        ->and($rows['X']->mixedRooms)->toBeFalse()
        ->and($rows['D']->mixedRooms)->toBeFalse();
});

it('HC-23: «Carga actual» usa el mismo límite de salones distintos que el tablero', function () {
    $building = Building::factory()->create(['campus_id' => $this->world->campus->id]);
    $rooms = collect(['704', '705', '706'])->map(fn (string $code) => Room::factory()->for($building)->create(['code' => $code]));
    $two = $this->world->group($this->redes, $this->isc, 'U', 3, []);
    $three = $this->world->group($this->redes, $this->isc, 'W', 3, []);
    foreach ([[$two, 2, 8], [$three, 3, 9]] as [$group, $count, $hour]) {
        foreach ($rooms->take($count)->values() as $day => $room) {
            GroupSession::factory()->for($group)->on($day + 1, sprintf('%02d:00', $hour), sprintf('%02d:50', $hour))->inRoom($room)->create();
        }
    }
    Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => 'scheduling.distinct_rooms_allowed', 'value' => 2]);
    app()->forgetInstance(RuleConfig::class);

    $rows = collect(($this->board)()->subjects)->flatMap(fn ($subject) => $subject->groups)->keyBy(fn ($row) => $row->group->code);

    expect($rows['U']->mixedRooms)->toBeFalse()
        ->and($rows['W']->mixedRooms)->toBeTrue();
});

it('HC-23 (RC-05, C9): una carga publicada se lee con su foto congelada, no con la configuración viva', function () {
    $building = Building::factory()->create(['campus_id' => $this->world->campus->id]);
    $group = $this->world->group($this->redes, $this->isc, 'U', 3, []);
    foreach (['704', '705'] as $day => $code) {
        GroupSession::factory()->for($group)->on($day + 1, '08:00', '08:50')->inRoom(Room::factory()->for($building)->create(['code' => $code]))->create();
    }
    $load = AcademicLoad::query()->where('term_id', $this->world->term->id)->where('department_id', $this->world->department->id)->first()
        ?? AcademicLoad::factory()->create(['term_id' => $this->world->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->world->department->id]);
    $load->update(['status' => LoadStatus::Published, 'current_version' => 1]);
    LoadSnapshot::factory()->create(['academic_load_id' => $load->id, 'version' => 1, 'rule_config' => RuleConfig::factory()->snapshot()]);
    RuleSetting::factory()->create(['rule' => 'HC-23', 'state' => RuleState::Off, 'department_id' => null]);
    app()->forgetInstance(RuleConfig::class);
    $mixed = fn (): bool => collect(($this->board)()->subjects)->flatMap(fn ($subject) => $subject->groups)->firstWhere(fn ($row) => $row->group->code === 'U')->mixedRooms;

    expect($mixed())->toBeTrue();

    $load->update(['status' => LoadStatus::Reanalysis]);

    expect($mixed())->toBeFalse();
});

it('HC-23: una modalidad que no usa salones no avisa de salones distintos', function () {
    $building = Building::factory()->create(['campus_id' => $this->world->campus->id]);
    $group = $this->world->group($this->redes, $this->isc, 'W', 3, []);
    GroupSession::factory()->for($group)->inRoom(Room::factory()->for($building)->create())->on(1, '08:00', '09:00')->create();
    GroupSession::factory()->for($group)->inRoom(Room::factory()->for($building)->create())->on(2, '08:00', '09:00')->create();
    modalityOf('PRES')->update(['settings' => [...ModalityProfile::DEFAULTS, 'uses_rooms' => false]]);

    $rows = collect(($this->board)()->subjects)->flatMap(fn ($subject) => $subject->groups)->keyBy(fn ($row) => $row->group->code);

    expect($rows['W']->mixedRooms)->toBeFalse();
});
