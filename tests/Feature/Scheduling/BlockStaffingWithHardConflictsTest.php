<?php

use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Events\LoadTransitioning;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Rules\ClosingWaivedRules;
use App\Modules\Staffing\Queries\StaffingBlockersQuery;

/*
| La carga pasa a asignación de docentes (proposed → staffing, o adjusting → staffing) solo con grupos y sesiones sin
| choques duros (proceso-propuesto.md). Scheduling lo veta con LoadTransitioning.
*/

beforeEach(function () {
    $this->load = AcademicLoad::factory()->create(['status' => LoadStatus::Proposed, 'department_id' => departmentKey(10)]);
    $this->subject = Subject::factory()->create(['department_id' => departmentKey(10), 'theory_hours' => 2, 'practice_hours' => 0]);
});

/**
 * Un grupo de la carga, de una carrera que se ofrece en el campus (HC-13), de 2 h semanales.
 */
function loadGroup(array $attributes = []): Group
{
    $group = Group::factory()->create(['term_id' => test()->load->term_id, 'campus_id' => loadCampus()->id, 'subject_id' => test()->subject->id, 'capacity' => 30, ...$attributes]);
    CareerCampus::query()->where(['career_id' => $group->owner_career_id, 'campus_id' => $group->campus_id])->existsOr(fn () => CareerCampus::factory()->create(['career_id' => $group->owner_career_id, 'campus_id' => $group->campus_id]));

    return $group;
}

function staffingVeto(LoadStatus $from = LoadStatus::Proposed, LoadStatus $to = LoadStatus::Staffing): LoadTransitioning
{
    $event = new LoadTransitioning(test()->load, $from, $to);
    event($event);

    return $event;
}

it('veta pasar a asignación con grupos sin horario', function () {
    loadGroup();

    expect(staffingVeto()->reasons())->toBe(['1 grupo no tiene horario: acomódalos en el editor antes de asignar docentes.']);
});

it('HC-15: veta pasar a asignación con choques duros, también de vuelta desde ajustes', function () {
    $room = Room::factory()->capacity(20)->create(['building_id' => Building::factory()->create(['campus_id' => loadCampus()->id])->id]);
    GroupSession::factory()->for(loadGroup())->inRoom($room)->on(1, '07:00', '09:00')->create();

    expect(staffingVeto()->reasons()[0])->toContain('1 grupo tiene choques duros')
        ->and(staffingVeto(LoadStatus::Adjusting)->blocked())->toBeTrue();
});

it('deja pasar una carga sin choques duros y no mira otras transiciones ni otros departamentos', function () {
    GroupSession::factory()->for(loadGroup())->on(1, '07:00', '09:00')->create();
    Group::factory()->create(['term_id' => $this->load->term_id, 'campus_id' => loadCampus()->id]);

    expect(staffingVeto()->blocked())->toBeFalse()
        ->and(array_filter(staffingVeto(LoadStatus::Staffing, LoadStatus::Closed)->reasons(), fn (string $reason): bool => str_contains($reason, 'antes de asignar docentes')))->toBe([]);
});

it('sin bloques de tiempo no pide horario', function () {
    $this->load->modality->update(['settings' => [...ModalityProfile::DEFAULTS, 'uses_time_blocks' => false]]);
    loadGroup();

    expect(staffingVeto()->blocked())->toBeFalse();
});

/** Un grupo de 2 h con 3 h de sesión: solo choca HC-12 (horas semanales). */
function hc12Group(): Group
{
    $group = loadGroup();
    GroupSession::factory()->for($group)->on(1, '07:00', '10:00')->create();

    return $group;
}

/** Dos grupos del mismo plan y semestre que se empalman: solo choca HC-03 (alumno tipo). */
function hc03Groups(): void
{
    $plan = StudyPlan::factory()->create();
    $shared = ['owner_career_id' => $plan->career_id, 'study_plan_id' => $plan->id, 'semester' => 1];
    $other = Subject::factory()->create(['department_id' => departmentKey(10), 'theory_hours' => 2, 'practice_hours' => 0]);
    GroupSession::factory()->for(loadGroup($shared))->on(1, '07:00', '09:00')->create();
    GroupSession::factory()->for(loadGroup([...$shared, 'subject_id' => $other->id]))->on(1, '08:00', '10:00')->create();
}

it('HC-15 (8 de diciembre de 2026): HC-03 y HC-12 no vetan pasar ni volver a asignación con el parámetro encendido; apagado, sí', function (string $rule, LoadStatus $from) {
    $rule === 'HC-03' ? hc03Groups() : hc12Group();

    expect(staffingVeto($from)->blocked())->toBeFalse()
        ->and(app(StaffingBlockersQuery::class)->of($this->load)['conflicted'])->toBe(0);

    Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => ClosingWaivedRules::SETTING, 'value' => false]);
    RuleSetting::factory()->create(['rule' => $rule, 'state' => RuleState::Blocks]); // C7: de fábrica HC-03 y HC-12 solo avisan
    app()->forgetInstance(RuleConfig::class);

    expect(staffingVeto($from)->reasons()[0])->toContain('choques duros')
        ->and(app(StaffingBlockersQuery::class)->of($this->load)['conflicted'])->toBeGreaterThan(0);
})->with(['HC-03', 'HC-12'])->with([LoadStatus::Proposed, LoadStatus::Adjusting]);

it('HC-15: veta aunque HC-12 esté tolerado si el grupo tiene además otro choque duro', function (LoadStatus $from) {
    $room = Room::factory()->capacity(20)->create(['building_id' => Building::factory()->create(['campus_id' => loadCampus()->id])->id]);
    GroupSession::factory()->for(loadGroup())->inRoom($room)->on(1, '07:00', '10:00')->create();

    expect(staffingVeto($from)->reasons()[0])->toContain('1 grupo tiene choques duros');
})->with([LoadStatus::Proposed, LoadStatus::Adjusting]);
