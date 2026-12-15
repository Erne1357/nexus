<?php

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\LoadSnapshot;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Actions\SyncScheduleConflicts;
use App\Modules\Scheduling\Events\ScheduleConflictsSynced;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Models\ScheduleConflict;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
| SyncScheduleConflicts: deja schedule_conflicts igual a lo que encuentra el validador en la carga de una modalidad
| (tarea 3.2; M1: los grupos de todos sus campus), conservando lo vigente, agregando lo nuevo y marcando como resuelto
| lo que ya no aparece.
*/

beforeEach(function () {
    $this->term = Term::factory()->create(['code' => '20271']);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->modality = Modality::query()->where('code', 'PRES')->sole();
    $this->room = Room::factory()->capacity(20)->create(['building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
});

function syncGroup(array $attributes = []): Group
{
    return Group::factory()->create(['term_id' => test()->term->id, 'campus_id' => test()->campus->id, 'capacity' => 35, ...$attributes]);
}

function syncConflicts(): array
{
    return app(SyncScheduleConflicts::class)->handle(test()->term, test()->modality);
}

it('guarda los choques nuevos con su grupo, departamento y carrera dueña', function () {
    $group = syncGroup();
    GroupSession::factory()->for($group)->inRoom($this->room)->on(1, '07:00', '12:00')->create();

    $counts = syncConflicts();
    $capacity = ScheduleConflict::query()->where('rule', 'HC-05')->sole();

    expect($counts['opened'])->toBeGreaterThan(0)
        ->and($capacity)
        ->group_id->toBe($group->id)
        ->department_id->toBe($group->department_id)
        ->career_id->toBe($group->owner_career_id)
        ->subject_type->toBe('room')
        ->subject_id->toBe($this->room->id)
        ->and($capacity->related)->toMatchArray(['room_capacity' => 20, 'group_capacity' => 35]);
});

it('cada choque nace con la modalidad que se recalcula y el campus de su grupo, de C1 y de C2', function () {
    $c1 = Campus::factory()->create(['code' => 'C1']);
    $c1Room = Room::factory()->capacity(20)->create(['building_id' => Building::factory()->create(['campus_id' => $c1->id])->id]);
    GroupSession::factory()->for(syncGroup())->inRoom($this->room)->on(1, '07:00', '12:00')->create();
    GroupSession::factory()->for(syncGroup(['campus_id' => $c1->id]))->inRoom($c1Room)->on(1, '07:00', '12:00')->create();

    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-05')->pluck('campus_id')->all())->toEqualCanonicalizing([$this->campus->id, $c1->id])
        ->and(ScheduleConflict::query()->pluck('modality_id')->unique()->all())->toBe([$this->modality->id]);
});

it('un choque que sigue toma el campus de ahora de su grupo', function () {
    $c1 = Campus::factory()->create(['code' => 'C1']);
    $group = syncGroup();
    GroupSession::factory()->for($group)->on(1, '07:00', '11:00')->create();
    syncConflicts();
    $hours = ScheduleConflict::query()->where('rule', 'HC-12')->sole();
    DB::table('groups')->where('id', $group->id)->update(['campus_id' => $c1->id]);

    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-12')->sole())
        ->id->toBe($hours->id)
        ->campus_id->toBe($c1->id);
});

it('no guarda ni resuelve los choques de otra modalidad', function () {
    $ead = Modality::query()->where('code', 'EAD')->sole();
    $other = syncGroup(['modality_id' => $ead->id]);
    GroupSession::factory()->for($other)->inRoom($this->room)->on(1, '07:00', '12:00')->create();
    $theirs = ScheduleConflict::factory()->create(['term_id' => $this->term->id, 'group_id' => $other->id, 'modality_id' => $ead->id, 'campus_id' => $this->campus->id]);

    syncConflicts();

    expect(ScheduleConflict::query()->where('modality_id', $this->modality->id)->count())->toBe(0)
        ->and($theirs->fresh()->resolved_at)->toBeNull();
});

it('conserva lo vigente y marca resuelto lo que ya no aparece', function () {
    $group = syncGroup();
    GroupSession::factory()->for($group)->inRoom($this->room)->on(1, '07:00', '12:00')->create();
    syncConflicts();
    $before = ScheduleConflict::query()->where('rule', 'HC-05')->sole();

    $again = syncConflicts();

    expect($again['opened'])->toBe(0)
        ->and(ScheduleConflict::query()->where('rule', 'HC-05')->sole()->id)->toBe($before->id);

    $group->update(['capacity' => 20]);
    syncConflicts();

    expect($before->fresh()->resolved_at)->not->toBeNull()
        ->and(ScheduleConflict::query()->open()->where('rule', 'HC-05')->exists())->toBeFalse();
});

it('solo guarda el lado de su modalidad de un empalme de docente entre modalidades', function () {
    $teacher = Teacher::factory()->create();
    $here = syncGroup(['teacher_id' => $teacher->id]);
    $there = Group::factory()->create(['term_id' => $this->term->id, 'modality_id' => Modality::query()->where('code', 'EAD')->value('id')]);
    GroupSession::factory()->for($here)->on(2, '07:00', '09:00')->create();
    GroupSession::factory()->for($there)->on(2, '08:00', '09:00')->create();
    DB::statement('set constraints group_sessions_teacher_no_overlap deferred');
    DB::table('groups')->where('id', $there->id)->update(['teacher_id' => $teacher->id]);

    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-01')->pluck('group_id')->all())->toBe([$here->id]);
});

it('avisa con ScheduleConflictsSynced y no toca otro periodo', function () {
    Event::fake([ScheduleConflictsSynced::class]);
    $other = ScheduleConflict::factory()->create();

    syncConflicts();

    expect($other->fresh()->resolved_at)->toBeNull();
    Event::assertDispatched(ScheduleConflictsSynced::class, fn (ScheduleConflictsSynced $event): bool => $event->termId === $this->term->id && $event->modalityId === $this->modality->id);
});

it('el comando recalcula las modalidades con grupos del periodo', function () {
    $group = syncGroup();
    GroupSession::factory()->for($group)->inRoom($this->room)->on(1, '07:00', '12:00')->create();

    expect(Artisan::call('scheduling:recompute-conflicts', ['term' => '20271']))->toBe(0)
        ->and(Artisan::output())->toContain('PRES:')
        ->and(ScheduleConflict::query()->where('rule', 'HC-05')->exists())->toBeTrue()
        ->and(Artisan::call('scheduling:recompute-conflicts', ['term' => '19991']))->toBe(1);
});

it('schedule_conflicts.campus_id admite nulo: es el campus del grupo, un filtro del tablero, no la carga', function () {
    $nullable = DB::table('information_schema.columns')
        ->where('table_name', 'schedule_conflicts')->where('column_name', 'campus_id')
        ->value('is_nullable');

    expect($nullable)->toBe('YES');
});

it('la hora del último recálculo se guarda al confirmar: si la transacción que lo envuelve se revierte, no queda', function () {
    $key = SyncScheduleConflicts::stampKey($this->term->id, $this->modality->id);

    try {
        DB::transaction(function () use ($key): void {
            syncConflicts();

            expect(Cache::has($key))->toBeFalse();

            throw new RuntimeException('se revierte');
        });
    } catch (RuntimeException) {
    }

    expect(Cache::has($key))->toBeFalse();

    syncConflicts();

    expect(Cache::has($key))->toBeTrue();
});

/** Una carga del grupo en el estado dado; con foto de configuración si es publicada y se da. */
function loadOfGroup(Group $group, LoadStatus $status, ?array $ruleConfig = null): AcademicLoad
{
    $load = AcademicLoad::factory()->create([
        'term_id' => test()->term->id, 'modality_id' => test()->modality->id, 'department_id' => $group->teachingDepartmentId(),
        'status' => $status, 'current_version' => 1,
    ]);

    if ($ruleConfig !== null) {
        LoadSnapshot::factory()->create(['academic_load_id' => $load->id, 'version' => 1, 'rule_config' => $ruleConfig]);
    }

    return $load;
}

function hoursGroup(): Group
{
    $group = syncGroup();
    GroupSession::factory()->for($group)->on(1, '07:00', '11:00')->create();

    return $group;
}

function openHoursConflict(Group $group): ScheduleConflict
{
    return ScheduleConflict::factory()->create(['term_id' => test()->term->id, 'group_id' => $group->id, 'modality_id' => test()->modality->id, 'campus_id' => test()->campus->id, 'rule' => 'HC-12', 'department_id' => $group->teachingDepartmentId()]);
}

it('RC-01, C7: HC-12 de fábrica se guarda como aviso y al apagarla se resuelve en las cargas vivas', function () {
    hoursGroup();
    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-12')->sole()->severity->value)->toBe('soft');

    RuleSetting::factory()->create(['rule' => 'HC-12', 'department_id' => null, 'state' => RuleState::Off]);
    app()->forgetInstance(RuleConfig::class);
    $counts = syncConflicts();

    expect($counts['resolved'])->toBeGreaterThan(0)
        ->and(ScheduleConflict::query()->where('rule', 'HC-12')->sole()->resolved_at)->not->toBeNull();
});

it('RC-01: una fila abierta de antes con severidad dura se actualiza a aviso con el estado de fábrica', function () {
    $group = hoursGroup();
    syncConflicts();
    DB::table('schedule_conflicts')->where('rule', 'HC-12')->update(['severity' => 'hard']);

    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-12')->sole())->severity->value->toBe('soft')->resolved_at->toBeNull();
});

it('RC-05: no toca las filas de una carga publicada y sí recalcula las de una viva', function () {
    $published = hoursGroup();
    loadOfGroup($published, LoadStatus::Published, RuleConfig::factory()->snapshot());
    $frozenRow = openHoursConflict($published);
    $related = $frozenRow->related;
    $severity = $frozenRow->severity;

    RuleSetting::factory()->create(['rule' => 'HC-12', 'department_id' => null, 'state' => RuleState::Off]);
    app()->forgetInstance(RuleConfig::class);
    // La foto sigue con HC-12 en aviso; la fila viva de otro departamento se resuelve con la configuración nueva.
    $live = syncGroup(['teaching_department_id' => Department::factory()->create()->id]);
    GroupSession::factory()->for($live)->on(2, '07:00', '11:00')->create();
    openHoursConflict($live);
    loadOfGroup($live, LoadStatus::Staffing);

    syncConflicts();

    expect($frozenRow->fresh())->resolved_at->toBeNull()->related->toBe($related)->severity->toBe($severity)
        ->and(ScheduleConflict::query()->where('group_id', $published->id)->count())->toBe(1)
        ->and(ScheduleConflict::query()->where('group_id', $live->id)->where('rule', 'HC-12')->whereNull('resolved_at')->count())->toBe(0);
});

it('RC-05: un grupo de una carga publicada sin fila previa no abre filas nuevas aunque la configuración viva difiera de la foto', function () {
    $published = hoursGroup();
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base']['HC-12'] = RuleState::Blocks->value;
    loadOfGroup($published, LoadStatus::Published, $snapshot);
    RuleSetting::factory()->create(['rule' => 'HC-12', 'department_id' => null, 'state' => RuleState::Off]);
    app()->forgetInstance(RuleConfig::class);

    $counts = syncConflicts();

    expect($counts['opened'])->toBe(0)
        ->and(ScheduleConflict::query()->where('group_id', $published->id)->count())->toBe(0);
});

it('RC-05, C12: una carga publicada que se reabre se recalcula con la configuración viva', function () {
    $group = hoursGroup();
    $load = loadOfGroup($group, LoadStatus::Published, RuleConfig::factory()->snapshot());
    openHoursConflict($group);
    RuleSetting::factory()->create(['rule' => 'HC-12', 'department_id' => null, 'state' => RuleState::Off]);
    app()->forgetInstance(RuleConfig::class);
    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-12')->sole()->resolved_at)->toBeNull();

    $load->update(['status' => LoadStatus::Adjusting]);
    syncConflicts();

    expect(ScheduleConflict::query()->where('rule', 'HC-12')->sole()->resolved_at)->not->toBeNull();
});

it('HC-24: SyncScheduleConflicts guarda el aviso de las cuatro materias distintas como aviso y, con la regla en Bloquea, como choque duro', function () {
    $teacher = Teacher::factory()->create();
    TeacherPosition::factory()->for($teacher)->tiempoCompleto()->create();
    collect(range(1, 4))->each(fn () => syncGroup(['teacher_id' => $teacher->id]));

    syncConflicts();
    $warned = ScheduleConflict::query()->where('rule', 'HC-24')->whereNull('resolved_at')->get();

    RuleSetting::factory()->create(['rule' => 'HC-24', 'state' => RuleState::Blocks, 'department_id' => null]);
    app()->forgetInstance(RuleConfig::class);
    syncConflicts();
    $blocked = ScheduleConflict::query()->where('rule', 'HC-24')->whereNull('resolved_at')->get();

    expect($warned)->toHaveCount(4)
        ->and($warned->pluck('severity.value')->unique()->all())->toBe(['soft'])
        ->and($blocked)->toHaveCount(4)
        ->and($blocked->pluck('severity.value')->unique()->all())->toBe(['hard']);
});
