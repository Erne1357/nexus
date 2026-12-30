<?php

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\Stage;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermStage;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\UnavailablePageQuery;
use App\Modules\Core\Settings\SettingRegistry;

/*
| MN-02 y MN-06 (tarea 1.204): una pantalla del menú cerrada por el periodo o por la etapa responde 403 con su página dentro del
| shell (nombre, motivo y ayuda); un 403 de permiso conserva la página de siempre. Supuesto por confirmar.
*/

beforeEach(function () {
    departmentHeadFocus(false);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sistemas = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->scope = ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id];
});

function jpdWithLoadIn(LoadStatus $status): User
{
    CatalogReview::factory()->for(test()->term)->create();
    AcademicLoad::factory()->for(test()->term)->inStatus($status)->create(['department_id' => test()->sistemas->id]);

    return User::factory()->withRole(Role::JefeProyectoDocente, test()->scope)->create();
}

it('una pantalla cerrada por la etapa muestra su nombre, su motivo y la ayuda dentro del shell, con 403', function () {
    actingAsRole(jpdWithLoadIn(LoadStatus::Closed), Role::JefeProyectoDocente);

    $response = $this->get(route('scheduling.editor'))->assertForbidden();
    $page = domOf($response);

    expect($page->getElementById('nexus-menu'))->not->toBeNull()
        ->and(textOf($page->querySelector('[data-testid="unavailable-page"]')))->toContain('Editor de horarios', UnavailablePageQuery::STAGE_REASON, 'ya está cerrada');
});

it('una pantalla cerrada por el periodo muestra el motivo de whyUnavailable', function () {
    actingAsRole(jpdWithLoadIn(LoadStatus::Published), Role::JefeProyectoDocente);

    $page = app(UnavailablePageQuery::class)->for('scheduling.editor', app(Actor::class));

    expect($page)->not->toBeNull()
        ->and($page['title'])->toBe('Editor de horarios')
        ->and($page['reason'])->toBe('No hay carga en curso en Ene-Jun 2027')
        ->and($page['hint'])->toContain('ya está publicada');
});

it('un 403 de permiso sin motivo de periodo ni etapa conserva la página de siempre', function () {
    actingAsRole(User::factory()->withRole(Role::Alumno)->create(), Role::Alumno);

    $response = $this->get(route('scheduling.editor'))->assertForbidden();

    expect(domOf($response)->querySelector('[data-testid="unavailable-page"]'))->toBeNull();
    expect($response->getContent())->toContain('403');

    auth()->logout();
    expect(app(UnavailablePageQuery::class)->for('scheduling.editor', app(Actor::class)))->toBeNull();
});

it('Horarios antes de su etapa dice cuándo abre', function () {
    $opens = now()->addDays(10)->startOfDay();
    TermStage::factory()->create(['term_id' => $this->term->id, 'modality_id' => null, 'stage' => Stage::Scheduling, 'starts_on' => $opens, 'ends_on' => $opens->copy()->addDays(5)]);
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);

    $page = app(UnavailablePageQuery::class)->for('scheduling.editor', app(Actor::class));

    expect($page['hint'])->toContain('El editor de horarios abre en la etapa Horarios y cupos, el '.$opens->locale('es')->translatedFormat('j \d\e F \d\e Y'), 'revisa la carga de tu departamento en «Validar la carga»');
});

it('Horarios dice cuándo abre con la ventana propia de la modalidad del puesto, no la general ni la de otra', function () {
    modalityOf('EAD')->update(['is_active' => true]);
    $ead = modalityOf('EAD');
    $opens = now()->addDays(20)->startOfDay();
    TermStage::factory()->create(['term_id' => $this->term->id, 'modality_id' => null, 'stage' => Stage::Scheduling, 'starts_on' => now()->addDays(10)->startOfDay(), 'ends_on' => now()->addDays(30)]);
    TermStage::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'stage' => Stage::Scheduling, 'starts_on' => now()->addDays(5)->startOfDay(), 'ends_on' => now()->addDays(30)]);
    TermStage::factory()->create(['term_id' => $this->term->id, 'modality_id' => $ead->id, 'stage' => Stage::Scheduling, 'starts_on' => $opens, 'ends_on' => now()->addDays(40)]);
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope + ['modality_id' => $ead->id])->create(), Role::JefeProyectoDocente);

    $page = app(UnavailablePageQuery::class)->for('scheduling.editor', app(Actor::class));

    expect($page['hint'])->toContain('el '.$opens->locale('es')->translatedFormat('j \d\e F \d\e Y'));
});

it('MN-05: con la carga oculta, quien no tiene permiso de la pantalla no recibe su nombre: la página de siempre', function (Role $role) {
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(AcademicLoadVisibility::SETTING), false);
    actingAsRole(User::factory()->withRole($role, ['campus_id' => $this->campus->id])->create(), $role);

    $response = $this->get(route('scheduling.editor'))->assertForbidden();

    expect(domOf($response)->querySelector('[data-testid="unavailable-page"]'))->toBeNull()
        ->and(app(UnavailablePageQuery::class)->for('scheduling.editor', app(Actor::class)))->toBeNull();
})->with([Role::Alumno, Role::Docente]);

it('MN-06: la JPD sin permiso de cerrar la carga no recibe el nombre de «Cierre» fuera de su etapa', function () {
    actingAsRole(jpdWithLoadIn(LoadStatus::Proposed), Role::JefeProyectoDocente);

    expect(app(UnavailablePageQuery::class)->for('staffing.closing', app(Actor::class)))->toBeNull();
});

it('MN-06: la JPD, sin permiso sobre las corridas del motor, no recibe su nombre', function () {
    actingAsRole(jpdWithLoadIn(LoadStatus::Proposed), Role::JefeProyectoDocente);

    expect(app(UnavailablePageQuery::class)->for('solver.runs', app(Actor::class)))->toBeNull();
});
