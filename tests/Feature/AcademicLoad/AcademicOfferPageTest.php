<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Queries\OfferQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Students\Models\Student;

/*
| «Oferta académica» del alumno (tarea 1.232): pública, con los grupos del SII de un plan. Lo que pasa en el navegador (los
| filtros y los posibles horarios) se prueba en tests/Browser/AcademicLoad/AcademicOfferTest.php.
*/

require_once __DIR__.'/OfferTestHelpers.php';

beforeEach(function () {
    $this->term = Term::factory()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->plan = StudyPlan::factory()->for(Career::factory()->create(['name' => 'Ingeniería de Prueba']))->create(['code' => 'IPRU-2010-001']);
    $this->other = StudyPlan::factory()->for(Career::factory()->create(['name' => 'Licenciatura de Prueba']))->create(['code' => 'LPRU-2010-002']);
    $this->place = StudyPlanSubject::factory()->for($this->plan)->for(Subject::factory()->create(['code' => 'AAA-0001', 'name' => 'Materia Uno', 'credits' => 5]))->create(['semester' => 3]);
    $this->foreign = StudyPlanSubject::factory()->for($this->other)->for(Subject::factory()->create(['code' => 'BBB-0002', 'name' => 'Materia Ajena']))->create(['semester' => 1]);
    $this->teacher = Teacher::factory()->create(['name' => 'Docente Ficticio Uno']);
});

function offerFixture(): void
{
    $upload = appliedOffer(test()->term);
    offeredGroup($upload, test()->place, 'A', [[2, '13:00', '14:00', '203'], [1, '13:00', '14:00', '203']], test()->teacher->rfc);
    offeredGroup($upload, test()->foreign, 'B', [[1, '07:00', '08:00', null]]);
}

it('sin oferta aplicada lo dice', function () {
    $this->get('/oferta')->assertOk()->assertSee('Todavía no hay oferta académica.');
});

it('OF-2: sin sesión se elige la carrera y se ven solo los grupos de su plan', function () {
    offerFixture();

    $this->get('/oferta')->assertOk()->assertSee('Elija su carrera')->assertSee('Licenciatura de Prueba')->assertDontSee('Materia Uno');
    $this->get('/oferta?plan=IPRU-2010-001')->assertOk()->assertSee('Materia Uno')->assertDontSee('Materia Ajena');
    $this->get('/oferta?plan=NO-EXISTE')->assertOk()->assertSee('Elija su carrera');
});

it('OF-2: con sesión el alumno abre en su plan y su semestre', function () {
    offerFixture();
    $user = User::factory()->withRole(Role::Alumno)->create();
    Student::factory()->create(['study_plan_id' => $this->plan->id, 'current_semester' => 3])->forceFill(['user_id' => $user->id])->save();

    $this->actingAs($user)->get('/oferta')->assertOk()->assertSee('Materia Uno')->assertSee('\u0022semester\u0022:3', false);
    $this->actingAs($user)->get('/oferta?plan=LPRU-2010-002')->assertOk()->assertSee('Materia Ajena')->assertSee('\u0022semester\u0022:null', false);
});

it('entrega los grupos en el orden de la retícula, con sus sesiones por día', function () {
    offerFixture();

    expect(app(OfferQuery::class)->subjects($this->term, $this->plan))->toBe([[
        'c' => 'SAAA-0001', 'n' => 'Materia Uno', 's' => 3, 'cr' => 5, 'e' => null,
        'g' => [['k' => 'A', 't' => 'Docente Ficticio Uno', 'h' => [[1, 780, 840, '203'], [2, 780, 840, '203']]]],
    ]]);
});

it('OF-3: no enseña cupos, inscritos ni el RFC del docente', function () {
    offerFixture();
    $html = $this->get('/oferta?plan=IPRU-2010-001')->assertOk()->assertSee('Docente Ficticio Uno')->assertDontSee($this->teacher->rfc)->getContent();

    expect(array_keys(app(OfferQuery::class)->subjects($this->term, $this->plan)[0]['g'][0]))->toBe(['k', 't', 'h'])
        ->and($html)->not->toContain('capacity')->not->toContain('enrolled');
});

it('no enseña un grupo que el SII quitó ni uno sin horario', function () {
    offerFixture();
    $upload = appliedOffer($this->term);
    offeredGroup($upload, $this->place, 'Q', [[1, '09:00', '10:00', '203']])->forceFill(['removed_at' => now()])->save();
    offeredGroup($upload, $this->place, 'S', []);

    expect(array_column(app(OfferQuery::class)->subjects($this->term, $this->plan)[0]['g'], 'k'))->toBe(['A']);
});

it('A1: solo el alumno la tiene en su menú', function (Role $role, bool $sees) {
    $this->actingAs(User::factory()->withRole($role)->create());
    $items = array_filter(app(Navigation::class)->visibleTo(app(Actor::class)), fn (NavigationItem $item): bool => $item->route === 'offer.index');

    expect($items)->toHaveCount($sees ? 1 : 0);
})->with([[Role::Alumno, true], [Role::Docente, false], [Role::Subdireccion, false]]);
