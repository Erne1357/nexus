<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Enums\SiiDifference;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Queries\SiiComparison;
use App\Modules\Scheduling\Queries\SiiComparisonQuery;
use Livewire\Livewire;

/*
| «Carga contra el SII» (tarea 1.233): cada grupo de Nexus contra el padre de su materia y letra en la oferta del SII, con
| las carreras del padre y de sus paralelos.
*/

require_once __DIR__.'/../AcademicLoad/OfferTestHelpers.php';

beforeEach(function () {
    $this->term = Term::factory()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->subject = Subject::factory()->create(['name' => 'Redes de Prueba']);
    $this->career = Career::factory()->create(['code' => 'AAA', 'name' => 'Carrera A']);
    $this->other = Career::factory()->create(['code' => 'BBB', 'name' => 'Carrera B']);
    $this->plan = StudyPlan::factory()->create(['career_id' => $this->career->id]);
    $this->place = placeInPlan($this->plan, $this->subject, 1);
    $this->otherPlace = placeInPlan(StudyPlan::factory()->create(['career_id' => $this->other->id]), $this->subject, 1);
    $this->teacher = Teacher::factory()->create(['rfc' => 'XAXX010101AAA', 'name' => 'Docente Uno']);
    $this->room = Room::factory()->create(['code' => '203']);
    $this->upload = appliedOffer($this->term);
});

/** Un grupo de Nexus de 37 lugares para la Carrera A, los lunes de 7 a 8 en el 203, con el Docente Uno. */
function comparedLoadGroup(string $code, array $attributes = [], bool $scheduled = true): Group
{
    $group = Group::factory()->create([
        'term_id' => test()->term->id, 'subject_id' => test()->subject->id, 'owner_career_id' => test()->career->id,
        'study_plan_id' => test()->plan->id, 'teacher_id' => test()->teacher->id, 'code' => $code, 'campus_id' => test()->room->campus_id, 'capacity' => 37, ...$attributes,
    ]);
    GroupQuota::factory()->create(['group_id' => $group->id, 'career_id' => test()->career->id, 'max_seats' => $group->capacity]);

    if ($scheduled) {
        GroupSession::factory()->create(['group_id' => $group->id, 'day' => 1, 'starts_at' => '07:00', 'ends_at' => '08:00', 'room_id' => test()->room->id]);
    }

    return $group;
}

function comparedSiiClass(string $code, array $sessions = [[1, '07:00', '08:00', '203']], ?string $rfc = 'XAXX010101AAA'): OfferGroup
{
    return offeredGroup(test()->upload, test()->place, $code, $sessions, $rfc);
}

function siiComparison(): SiiComparison
{
    return app(SiiComparisonQuery::class)->compare(test()->term, test()->subject->department);
}

it('un grupo igual en los dos lados no sale, y uno cancelado no cuenta', function () {
    comparedLoadGroup('A');
    comparedLoadGroup('B', ['status' => GroupStatus::Cancelled]);
    comparedSiiClass('A');

    $result = siiComparison();

    expect($result->groups)->toBe(1)->and($result->same())->toBe(1)->and(array_filter($result->rows))->toBe([]);
});

it('dice lo de Nexus y lo del SII en horario, salón, cupo y docente', function () {
    comparedLoadGroup('A', ['capacity' => 30, 'teacher_id' => null]);
    comparedSiiClass('A', [[1, '07:00', '08:00', '204'], [2, '07:00', '08:00', '204']]);

    $rows = siiComparison()->rows;
    $pair = fn (SiiDifference $difference): array => [$rows[$difference->value][0]['nexus'], $rows[$difference->value][0]['sii']];

    expect($pair(SiiDifference::Schedule))->toBe(['Lun 7:00–8:00', 'Lun y mar 7:00–8:00'])
        ->and($pair(SiiDifference::Room))->toBe(['203', '204'])
        ->and($pair(SiiDifference::Capacity))->toBe(['30', '37'])
        ->and($pair(SiiDifference::Teacher))->toBe(['Por asignar', 'Docente Uno'])
        ->and($rows[SiiDifference::Careers->value])->toBe([])
        ->and(siiComparison()->different)->toBe(1);
});

it('compara las carreras con las del padre y sus paralelos, y el paralelo no sale como otro grupo', function () {
    comparedLoadGroup('A');
    $parent = comparedSiiClass('A');
    $parallel = offeredGroup($this->upload, $this->otherPlace, 'Z', [[1, '07:00', '08:00', '203']]);
    $parallel->forceFill(['parent_id' => $parent->id, 'sii_code' => 'OTRA'])->save();

    $result = siiComparison();

    expect($result->rows[SiiDifference::Careers->value][0])->toMatchArray(['nexus' => 'Carrera A', 'sii' => 'Carrera A, Carrera B'])
        ->and($result->count(SiiDifference::OnlyInSii))->toBe(0);
});

it('separa lo que falta en el SII, lo que no tiene horario y lo que solo está en el SII', function () {
    comparedLoadGroup('A');
    comparedLoadGroup('1', scheduled: false);
    comparedSiiClass('C');
    comparedSiiClass('D')->forceFill(['removed_at' => now()])->save();

    $result = siiComparison();

    expect(array_column($result->rows[SiiDifference::Missing->value], 'code'))->toBe(['A'])
        ->and(array_column($result->rows[SiiDifference::Unscheduled->value], 'code'))->toBe(['1'])
        ->and(array_column($result->rows[SiiDifference::OnlyInSii->value], 'code'))->toBe(['C']);
});

it('avisa cuando la misma persona está con otro RFC', function () {
    Teacher::factory()->create(['rfc' => 'XAXX010101BBB', 'name' => 'Docente Uno']);
    comparedLoadGroup('A');
    comparedSiiClass('A', rfc: 'XAXX010101BBB');

    expect(siiComparison()->rows[SiiDifference::Teacher->value][0]['sii'])->toBe('Docente Uno, con otro RFC');
});

it('la pantalla abre en el primer tipo con diferencias y cambia de tipo', function () {
    comparedLoadGroup('A', ['capacity' => 30]);
    comparedSiiClass('A');

    Livewire::actingAs(User::factory()->admin()->create())->withQueryParams(['periodo' => '20271'])->test('scheduling::pages.sii-comparison')
        ->assertSee('Redes de Prueba')->assertSeeHtml('data-testid="comparison-rows"')
        ->set('difference', 'missing')->assertSee('Sin diferencias de este tipo.')
        ->set('difference', 'otro')->assertSee('Redes de Prueba');
});

it('abre con el departamento que tiene más grupos en Nexus', function () {
    Group::factory()->create(['term_id' => $this->term->id]);
    comparedLoadGroup('A');
    comparedLoadGroup('B', scheduled: false);

    expect(app(SiiComparisonQuery::class)->departments($this->term)->first()->id)->toBe($this->subject->department_id);
});

it('sin oferta aplicada lo dice', function () {
    Term::factory()->create(['code' => '20273', 'name' => 'Ago-Dic 2027']);

    Livewire::actingAs(User::factory()->admin()->create())->withQueryParams(['periodo' => '20273'])->test('scheduling::pages.sii-comparison')
        ->assertSee('Todavía no se ha aplicado la oferta del SII de este periodo.');
});

it('solo entra el administrador', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get(route('scheduling.sii-comparison'))->assertForbidden();
})->with([Role::Subdireccion, Role::Directivo, Role::Docente]);
