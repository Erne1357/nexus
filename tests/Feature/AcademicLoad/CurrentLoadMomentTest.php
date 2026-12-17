<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\CurrentLoadMoment;
use App\Modules\Core\Authorization\LoadMoment;
use App\Modules\Core\Authorization\LoadStages;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\Stage;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermStage;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;

/*
| MN-10 (menú por puesto, tarea 1.201): en qué etapa va la carga del jefe de departamento y del JPD, con el mismo alcance
| que sus etapas (MN-06): los grupos del menú que van arriba y el cierre de la ventana del calendario (supuesto por confirmar).
*/

beforeEach(function () {
    departmentHeadFocus(false);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sistemas = Department::factory()->create(['code' => 'SC']);
    $this->basicas = Department::factory()->create(['code' => 'CB']);
    $this->jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id])->create();
});

function momentOf(User $user): ?LoadMoment
{
    test()->actingAs($user);
    app(Actor::class)->refresh();

    return app(CurrentLoadMoment::class)->of(app(Actor::class));
}

function loadIn(LoadStatus $status, Department $department, Term $term, ?string $modalityId = null): AcademicLoad
{
    return AcademicLoad::factory()->for($term)->inStatus($status)->create(array_filter(['department_id' => $department->id, 'modality_id' => $modalityId]));
}

it('MN-10: la JPD con su carga en asignación ve Asignación arriba y el cierre de la ventana de asignación', function () {
    $this->travelTo('2026-12-20 10:00');
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term);
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Staffing, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-22']);
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Closing, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-12']);

    $moment = momentOf($this->jpd);

    expect($moment->topGroups)->toBe([NavigationGroup::Asignacion])
        ->and($moment->statusLabels)->toBe(['Asignación'])
        ->and($moment->closesAt->toDateString())->toBe('2027-01-22');
});

it('MN-10: dos cargas en estados distintos juntan los grupos y nombran primero el estado menos avanzado', function () {
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term);
    modalityOf('EAD')->update(['is_active' => true]);
    loadIn(LoadStatus::Proposed, $this->sistemas, $this->term, modalityOf('EAD')->id);
    $this->jpd = User::factory()
        ->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id])
        ->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id, 'modality_id' => modalityOf('EAD')->id])
        ->create();

    $moment = momentOf($this->jpd);

    expect($moment->topGroups)->toBe([NavigationGroup::Propuesta, NavigationGroup::Asignacion])
        ->and($moment->statusLabels)->toBe(['Propuesta', 'Asignación']);
});

it('MN-10: sin ventana en el calendario no hay fecha de cierre', function () {
    loadIn(LoadStatus::Reanalysis, $this->sistemas, $this->term);

    $moment = momentOf($this->jpd);

    expect($moment->topGroups)->toBe([NavigationGroup::Horarios])->and($moment->closesAt)->toBeNull();
});

it('MN-10: el coordinador no tiene momento de carga', function () {
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term);
    $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => Career::factory()->create()->id])->create();

    expect(momentOf($coordinador))->toBeNull();
});

it('MN-10: sin periodo de carga no hay momento', function () {
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term);
    $this->term->forceFill(['is_current' => false])->save();

    expect(momentOf($this->jpd))->toBeNull();
});

it('MN-10 y MN-06: no ve cargas de otro departamento, y sin cargas no hay momento', function () {
    loadIn(LoadStatus::Staffing, $this->basicas, $this->term);

    expect(momentOf($this->jpd))->toBeNull();
});

it('MN-10: una ventana que ya terminó no da fecha de cierre', function () {
    $this->travelTo('2027-01-25 10:00');
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term);
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Staffing, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-22']);

    expect(momentOf($this->jpd)->closesAt)->toBeNull();
});

it('MN-10: la ventana propia de la modalidad reemplaza a la general, y la de otra modalidad no cuenta', function () {
    $this->travelTo('2026-12-20 10:00');
    modalityOf('EAD')->update(['is_active' => true]);
    $ead = modalityOf('EAD');
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term, $ead->id);
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Staffing, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-10']);
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Staffing, 'modality_id' => modalityOf('PRES')->id, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']);
    TermStage::factory()->for($this->term)->create(['stage' => Stage::Staffing, 'modality_id' => $ead->id, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-22']);
    $jpdEad = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id, 'modality_id' => $ead->id])->create();

    expect(momentOf($jpdEad)->closesAt->toDateString())->toBe('2027-01-22');
});

it('MN-10: el momento se calcula una vez por petición y reutiliza los estados que ya leyeron las etapas del menú', function () {
    loadIn(LoadStatus::Staffing, $this->sistemas, $this->term);
    test()->actingAs($this->jpd);
    app(Actor::class)->refresh();
    $actor = app(Actor::class);

    DB::enableQueryLog();
    app(LoadStages::class)->of($actor);
    $afterStages = count(DB::getQueryLog());
    app(CurrentLoadMoment::class)->of($actor);
    $afterMoment = count(DB::getQueryLog());
    app(CurrentLoadMoment::class)->of($actor);
    $afterAgain = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Solo la ventana del calendario: los estados salen del caché de LoadStagesQuery.
    expect($afterMoment - $afterStages)->toBe(1)->and($afterAgain)->toBe($afterMoment);
});
