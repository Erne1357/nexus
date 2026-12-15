<?php

use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\AcademicLoad\Models\LoadSnapshot;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Models\RoomBlock;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherAvailability;
use App\Modules\Faculty\Models\TeacherExternalLoad;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Queries\ScheduleStateQuery;
use App\Modules\Scheduling\Rules\Constraints\QuotasWithinCapacity;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;

/*
| ScheduleStateQuery: la foto del periodo vista desde una modalidad, con los grupos de todos sus campus (M1), que leen
| las reglas del validador (tarea 3.2).
*/

beforeEach(function () {
    $this->term = Term::factory()->create(['starts_on' => '2027-01-18']);
    $this->modality = Modality::query()->where('code', 'PRES')->sole();
    $this->ead = Modality::query()->where('code', 'EAD')->sole();
    $this->campus = Campus::factory()->create();
    $this->other = Campus::factory()->create();
});

function inOtherModality(array $attributes = []): Group
{
    return Group::factory()->create(['term_id' => test()->term->id, 'campus_id' => test()->campus->id, 'modality_id' => test()->ead->id, ...$attributes]);
}

it('trae los grupos de la modalidad en todos sus campus, aun cancelados, y de otras modalidades solo los activos con docente o con salón', function () {
    $this->modality->update(['settings' => [...ModalityProfile::DEFAULTS, 'days' => [1, 2, 3, 4, 5, 6]]]);
    $teacher = Teacher::factory()->create();
    $room = Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
    $here = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
    $there = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->other->id]);
    $cancelled = Group::factory()->cancelled()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
    $taught = inOtherModality(['teacher_id' => $teacher->id]);
    $roomed = inOtherModality();
    inOtherModality();
    Group::factory()->create(['campus_id' => $this->campus->id]);
    GroupSession::factory()->for($taught)->on(2, '07:00', '09:00')->create();
    GroupSession::factory()->for($roomed)->inRoom($room)->on(3, '07:00', '09:00')->create();
    GroupQuota::factory()->for($here)->create(['max_seats' => 5]);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect(array_keys($state->groups()))->toEqualCanonicalizing([$here->id, $there->id, $cancelled->id, $taught->id, $roomed->id])
        ->and($state->group($cancelled->id)->isActive)->toBeFalse()
        ->and($state->group($there->id)->modalityId)->toBe($this->modality->id)
        ->and($state->teacherSessions($teacher->id))->toHaveCount(1)
        ->and($state->roomSessions($room->id))->toHaveCount(1)
        ->and($state->quotasOf($here->id)[0]->maxSeats)->toBe(5)
        ->and($state->subject($here->subject_id)->weeklyHours())->toBe(5)
        ->and($state->profile($this->modality->id)->days)->toBe([1, 2, 3, 4, 5, 6])
        ->and($state->profile($this->ead->id)->usesRooms)->toBe($this->ead->profile->usesRooms);
});

it('un grupo cancelado conserva sus cupos de historia, pero la foto no los trae y el validador no lo revisa (HC-07)', function () {
    $cancelled = Group::factory()->cancelled()->withQuota()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect(GroupQuota::query()->where('group_id', $cancelled->id)->count())->toBe(1)
        ->and($state->quotasOf($cancelled->id))->toBe([])
        ->and(iterator_to_array((new QuotasWithinCapacity)->check($state, ValidationScope::groups($cancelled->id)), false))->toBe([]);
});

it('trae del docente sus horas base, externas, bloques no disponibles y si es de honorarios', function () {
    $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
    TeacherPosition::factory()->for($teacher)->tiempoCompleto()->create();
    TeacherPosition::factory()->for($teacher)->honorarios()->create();
    TeacherExternalLoad::factory()->for($teacher)->create(['term_id' => $this->term->id, 'hours' => 6]);
    TeacherAvailability::factory()->for($teacher)->create(['term_id' => $this->term->id, 'day' => 3, 'starts_at' => '07:00', 'ends_at' => '09:00']);
    TeacherAvailability::factory()->for($teacher)->preferred()->create(['term_id' => $this->term->id]);
    Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'teacher_id' => $teacher->id]);

    $loaded = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id)->teacher($teacher->id);

    expect($loaded)
        ->name->toBe('Ana Pérez')
        ->baseHours->toBe(40 + TeacherPosition::query()->where('kind', 'honorarios')->value('base_hours'))
        ->externalHours->toBe(6)
        ->unavailable->toBe([[3, 420, 540]])
        ->isHonorarios->toBeTrue();
});

it('HC-24: la foto marca a quien tiene plaza de carrera o de asignatura y no a honorarios ni apoyo', function () {
    $make = function (string $name, callable $positions): string {
        $teacher = Teacher::factory()->create(['name' => $name]);
        $positions(TeacherPosition::factory()->for($teacher));
        Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'teacher_id' => $teacher->id]);

        return $teacher->id;
    };
    $career = $make('Carrera', fn ($factory) => $factory->tiempoCompleto()->create());
    $assignment = $make('Asignatura', fn ($factory) => $factory->asignatura(10)->create());
    $fees = $make('Honorarios', fn ($factory) => $factory->honorarios()->create());
    $none = $make('Sin plaza', fn () => null);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect($state->teacher($career)->limitsDistinctSubjects)->toBeTrue()
        ->and($state->teacher($assignment)->limitsDistinctSubjects)->toBeTrue()
        ->and($state->teacher($fees)->limitsDistinctSubjects)->toBeFalse()
        ->and($state->teacher($none)->limitsDistinctSubjects)->toBeFalse();
});

it('HC-08: trae las horas frente a grupo del docente (PL-01) y, sin plazas que las den, las del CSV de la selección del periodo como la banda de la selección (tarea 1.50)', function () {
    $career = Teacher::factory()->create();
    TeacherPosition::factory()->for($career)->tiempoCompleto()->create();
    $csvOnly = Teacher::factory()->create();
    $honorarios = Teacher::factory()->create();
    TeacherPosition::factory()->for($honorarios)->honorarios()->create();
    $twoSelections = Teacher::factory()->create();
    $cancelledOnly = Teacher::factory()->create();
    $nowhere = Teacher::factory()->create();
    $mixedLow = Teacher::factory()->create();
    $mixedHigh = Teacher::factory()->create();
    $live = Selection::factory()->create(['term_id' => $this->term->id]);
    $other = Selection::factory()->create(['term_id' => $this->term->id]);
    $cancelled = Selection::factory()->create(['term_id' => $this->term->id, 'status' => SelectionStatus::Cancelled]);
    $elsewhere = Selection::factory()->create(['term_id' => Term::factory()->create()->id]);
    SelectionEntry::factory()->for($live)->create(['teacher_id' => $career->id, 'base_hours' => 40]);
    SelectionEntry::factory()->for($live)->create(['teacher_id' => $csvOnly->id, 'base_hours' => 30]);
    SelectionEntry::factory()->for($live)->create(['teacher_id' => $honorarios->id, 'base_hours' => 20]);
    SelectionEntry::factory()->for($live)->create(['teacher_id' => $twoSelections->id, 'base_hours' => 40]);
    SelectionEntry::factory()->for($other)->create(['teacher_id' => $twoSelections->id, 'base_hours' => 30]);
    SelectionEntry::factory()->for($other)->create(['teacher_id' => $cancelledOnly->id, 'base_hours' => 0]);
    SelectionEntry::factory()->for($cancelled)->create(['teacher_id' => $cancelledOnly->id, 'base_hours' => 40]);
    SelectionEntry::factory()->for($elsewhere)->create(['teacher_id' => $nowhere->id, 'base_hours' => 40]);
    SelectionEntry::factory()->for($live)->create(['teacher_id' => $mixedLow->id, 'base_hours' => 25]);
    SelectionEntry::factory()->for($other)->create(['teacher_id' => $mixedLow->id, 'base_hours' => 30]);
    SelectionEntry::factory()->for($live)->create(['teacher_id' => $mixedHigh->id, 'base_hours' => 35]);
    SelectionEntry::factory()->for($other)->create(['teacher_id' => $mixedHigh->id, 'base_hours' => 40]);

    $teachers = collect(app(ScheduleStateQuery::class)->teachers($this->term, [$career->id, $csvOnly->id, $honorarios->id, $twoSelections->id, $cancelledOnly->id, $nowhere->id, $mixedLow->id, $mixedHigh->id]))->keyBy('id');

    // Tiempo completo titular: 22 (sus plazas mandan aunque venga en el CSV); 30 en el CSV es 16, 20 es 12; con dos
    // selecciones, cada renglón se convierte y cuenta el menor (25 y 30 → 25 y 16 → 16; 35 y 40 → 35 y 22 → 22); un
    // renglón en 0, una selección cancelada o de otro periodo no cuentan.
    expect($teachers[$career->id]->teachingHours)->toBe(22)
        ->and($teachers[$csvOnly->id]->teachingHours)->toBe(16)
        ->and($teachers[$honorarios->id])->teachingHours->toBe(12)->isHonorarios->toBeTrue()
        ->and($teachers[$twoSelections->id]->teachingHours)->toBe(16)
        ->and($teachers[$cancelledOnly->id]->teachingHours)->toBe(0)
        ->and($teachers[$nowhere->id]->teachingHours)->toBe(0)
        ->and($teachers[$mixedLow->id]->teachingHours)->toBe(16)
        ->and($teachers[$mixedHigh->id]->teachingHours)->toBe(22)
        ->and($teachers[$career->id]->engineLimit)->toBeNull();
});

it('un perfil guardado inválido de otra modalidad, aun borrada, no rompe la foto: esa modalidad toma el perfil por omisión', function () {
    $this->modality->update(['settings' => [...ModalityProfile::DEFAULTS, 'days' => [1, 2, 3, 4, 5, 6]]]);
    $broken = Modality::factory()->create();
    $broken->forceFill(['settings' => ['block_minutes' => 45]])->save();
    $trashed = Modality::factory()->create();
    $trashed->forceFill(['settings' => ['day_end' => '06:00']])->save();
    $trashed->delete();

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect($state->profile($this->modality->id)->days)->toBe([1, 2, 3, 4, 5, 6])
        ->and($state->profile($broken->id)->toArray())->toBe(ModalityProfile::DEFAULTS)
        ->and($state->profile($trashed->id)->toArray())->toBe(ModalityProfile::DEFAULTS);
});

it('trae los salones de los campus donde la modalidad tiene grupos, con sus bloqueos del periodo o de todos los periodos', function () {
    Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
    $room = Room::factory()->ofType(RoomType::Laboratorio)->create(['building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
    $elsewhere = Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $this->other->id])->id]);
    RoomBlock::factory()->for($room)->create(['term_id' => null, 'day' => 1]);
    RoomBlock::factory()->for($room)->create(['term_id' => $this->term->id, 'day' => 2]);
    RoomBlock::factory()->for($room)->create(['term_id' => Term::factory()->create()->id, 'day' => 3]);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect($state->room($room->id)->type)->toBe(RoomType::Laboratorio)
        ->and($state->room($elsewhere->id))->toBeNull()
        ->and(array_map(fn ($block) => $block->day, $state->blocksOf($room->id)))->toEqualCanonicalizing([1, 2]);
});

it('trae las carreras ofrecidas, los planes activos y los parámetros del validador', function () {
    $group = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
    CareerCampus::factory()->create(['career_id' => $group->owner_career_id, 'campus_id' => $this->campus->id]);
    Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => 'staffing.extra_hours_tolerance', 'value' => 2]);
    Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => 'demand.target_group_size', 'value' => ['default' => 35]]);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect($state->isOffered($group->owner_career_id, $this->campus->id))->toBeTrue()
        ->and($state->isOffered($group->owner_career_id, $this->other->id))->toBeFalse()
        ->and($state->isPlanActive($group->study_plan_id))->toBeTrue()
        ->and($state->setting('staffing.extra_hours_tolerance'))->toBe(2)
        ->and($state->setting('demand.target_group_size'))->toBeNull();
});

it('sin modalidad trae solo los grupos activos con docente del periodo, y los docentes que se le piden', function () {
    $teacher = Teacher::factory()->create();
    $taught = Group::factory()->create(['term_id' => $this->term->id, 'teacher_id' => $teacher->id]);
    Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
    $subject = Subject::query()->find($taught->subject_id);

    $query = app(ScheduleStateQuery::class);
    $state = $query->forModality($this->term);

    expect(array_keys($state->groups()))->toBe([$taught->id])
        ->and($state->subject($subject->id)->name)->toBe($subject->name)
        ->and($query->teachers($this->term, []))->toBe([])
        ->and($query->teachers($this->term, [$teacher->id])[0]->id)->toBe($teacher->id);
});

it('trae los préstamos de salón vivos de los campus de la modalidad, aceptados o propuestos (HC-10)', function () {
    $group = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
    $accepted = InterdepartmentalAgreement::factory()->accepted()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'group_id' => $group->id, 'day' => 2]);
    InterdepartmentalAgreement::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'group_id' => $group->id, 'day' => 3]);
    InterdepartmentalAgreement::factory()->rejected()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'group_id' => $group->id, 'day' => 4]);

    $loans = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id)->loansOf($group->id);

    expect($loans)->toHaveCount(2)
        ->and(collect($loans)->firstWhere('day', 2))->roomId->toBe($accepted->room_id)->start->toBe(540)->end->toBe(660)->isAccepted->toBeTrue()
        ->and(collect($loans)->firstWhere('day', 3)->isAccepted)->toBeFalse();
});

/** Un grupo del periodo con su carga en el estado dado; devuelve [carga, grupo]. */
function loadWithGroup(LoadStatus $status, ?array $ruleConfig = null, int $version = 1): array
{
    $group = Group::factory()->create(['term_id' => test()->term->id, 'campus_id' => test()->campus->id, 'modality_id' => test()->modality->id]);
    $load = AcademicLoad::factory()->create([
        'term_id' => test()->term->id, 'modality_id' => test()->modality->id, 'department_id' => $group->teachingDepartmentId(),
        'status' => $status, 'current_version' => $version,
    ]);

    if ($ruleConfig !== null) {
        LoadSnapshot::factory()->create(['academic_load_id' => $load->id, 'version' => $version, 'rule_config' => $ruleConfig]);
    }

    return [$load, $group];
}

function offSnapshot(string $rule): array
{
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base'][$rule] = 'off';

    return $snapshot;
}

it('RC-05: la foto trae la configuración congelada de las cargas publicadas y la viva de las demás', function () {
    RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => null, 'state' => RuleState::Blocks]);
    [$published] = loadWithGroup(LoadStatus::Published, offSnapshot('HC-03'));
    [$staffing] = loadWithGroup(LoadStatus::Staffing);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect($state->ruleConfigFor($published->id)->stateFor('HC-03'))->toBe(RuleState::Off)
        ->and($state->ruleConfigFor($staffing->id)->stateFor('HC-03'))->toBe(RuleState::Blocks);
});

it('C12: una carga publicada que se reabre toma la configuración viva', function () {
    RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => null, 'state' => RuleState::Blocks]);
    [$load, $group] = loadWithGroup(LoadStatus::Published, offSnapshot('HC-03'));
    $query = app(ScheduleStateQuery::class);

    expect($query->forModality($this->term, $this->modality->id)->isFrozen($group->id))->toBeTrue();

    $load->update(['status' => LoadStatus::Adjusting]);
    $state = $query->forModality($this->term, $this->modality->id);

    expect($state->isFrozen($group->id))->toBeFalse()
        ->and($state->ruleConfigFor($load->id)->stateFor('HC-03'))->toBe(RuleState::Blocks)
        ->and($state->loadIdOf($group->id))->toBe($load->id);
});

it('S9: publicada con rule_config nulo usa la de fábrica', function () {
    RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => null, 'state' => RuleState::Blocks]);
    [$load] = loadWithGroup(LoadStatus::Published);
    LoadSnapshot::factory()->create(['academic_load_id' => $load->id, 'version' => 1, 'rule_config' => null]);

    $state = app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);

    expect($state->ruleConfigFor($load->id)->stateFor('HC-03'))->toBe(RuleState::Warns);
});

it('RC-05: lee las cargas y sus fotos en pocas consultas, sin una por grupo', function () {
    foreach (range(1, 3) as $ignored) {
        loadWithGroup(LoadStatus::Published, offSnapshot('HC-03'));
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    app(ScheduleStateQuery::class)->forModality($this->term, $this->modality->id);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->filter(fn (string $sql): bool => str_contains($sql, '"academic_loads"')))->toHaveCount(1)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, '"load_snapshots"')))->toHaveCount(1)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, '"rule_settings"')))->toHaveCount(1);
});
