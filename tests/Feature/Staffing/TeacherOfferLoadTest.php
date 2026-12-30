<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Actions\SetGroupCode;
use App\Modules\Scheduling\Actions\SetGroupTeacher;
use App\Modules\Scheduling\Events\GroupCancelled;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupOfferEdit;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Staffing\Queries\MyLoadQuery;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| La carga del docente con la oferta del SII (tarea 1.234, OF-03 y OF-04): sus clases salen del SII; lo que alguien edita
| después en Nexus se le refleja, hasta que el SII cambie esa clase; y ve los inscritos de la clase completa y por carrera.
*/

require_once __DIR__.'/../AcademicLoad/OfferTestHelpers.php';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'America/Ciudad_Juarez'));
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-25', 'ends_on' => '2027-05-28']);
    $this->subject = Subject::factory()->create(['name' => 'Redes de Prueba', 'theory_hours' => 3, 'practice_hours' => 0]);
    $this->place = placeInPlan(StudyPlan::factory()->create(['career_id' => Career::factory()->create(['code' => 'AAA', 'name' => 'Carrera A'])->id]), $this->subject, 1);
    $this->otherPlace = placeInPlan(StudyPlan::factory()->create(['career_id' => Career::factory()->create(['code' => 'BBB', 'name' => 'Carrera B'])->id]), $this->subject, 1);
    $this->user = User::factory()->withRole(Role::Docente)->create();
    $this->me = Teacher::factory()->create(['rfc' => 'XAXX010101AAA', 'name' => 'Docente Uno', 'user_id' => $this->user->id]);
    $this->colleague = Teacher::factory()->create(['rfc' => 'XAXX010101BBB', 'name' => 'Docente Dos']);
    $this->room = Room::factory()->create(['code' => '203']);
    $this->upload = appliedOffer($this->term);
});

function offeredClass(string $code = 'A', ?string $rfc = 'XAXX010101AAA', string $start = '07:00', string $end = '08:00'): OfferGroup
{
    return offeredGroup(test()->upload, test()->place, $code, [[1, $start, $end, '203'], [2, $start, $end, '203']], $rfc);
}

function nexusTwin(string $code = 'A', string $start = '09:00', string $end = '10:00'): Group
{
    $group = Group::factory()->create(['term_id' => test()->term->id, 'subject_id' => test()->subject->id, 'teacher_id' => test()->me->id, 'code' => $code, 'campus_id' => test()->room->campus_id]);
    GroupSession::factory()->create(['group_id' => $group->id, 'day' => 1, 'starts_at' => $start, 'ends_at' => $end, 'room_id' => test()->room->id]);

    return $group;
}

/** @return list<array<string, mixed>> */
function teacherRows(?Teacher $teacher = null): array
{
    return app(MyLoadQuery::class)->forTeacher(($teacher ?? test()->me)->refresh(), test()->term)['groups'];
}

it('OF-03: con oferta del SII ve sus clases de ahí, no los grupos de Nexus que nadie ha editado después', function () {
    nexusTwin();
    offeredClass();
    offeredClass('B', 'XAXX010101BBB');

    expect(teacherRows())->toHaveCount(1)
        ->and(teacherRows()[0])->toMatchArray(['code' => 'A', 'summary' => 'Lun y mar 7:00–8:00', 'hours' => 3, 'campus_code' => $this->room->campus->code])
        ->and(teacherRows()[0]['rooms'])->toBe([['id' => $this->room->id, 'code' => '203']]);
});

it('OF-03: cambiar en Nexus el horario se refleja al docente, y el SII vuelve a valer cuando cambia esa clase', function () {
    $group = nexusTwin();
    $class = offeredClass();
    GroupScheduleChanged::dispatch($group);

    expect(teacherRows()[0])->toMatchArray(['id' => $group->id, 'summary' => 'Lun 9:00–10:00'])
        ->and(teacherRows()[0]['enrollment']['total'])->toBe(29);

    // Que cambien los inscritos no es un cambio de la clase.
    $class->forceFill(['enrolled' => 31])->save();
    expect(teacherRows()[0]['id'])->toBe($group->id)->and(teacherRows()[0]['enrollment']['total'])->toBe(31);

    $class->sessions()->where('day', 2)->update(['day' => 3]);
    expect(teacherRows()[0])->toMatchArray(['id' => $class->id, 'summary' => 'Lun y mié 7:00–8:00']);
});

it('OF-03: un cambio solo de lugares no reemplaza lo del SII', function () {
    $group = nexusTwin();
    $class = offeredClass();
    GroupScheduleChanged::dispatch($group, false, true);

    expect(teacherRows()[0]['id'])->toBe($class->id)->and(GroupOfferEdit::query()->count())->toBe(0);
});

it('OF-03: dar el grupo a otro docente en Nexus se lo quita a uno y se lo muestra al otro', function () {
    $group = nexusTwin();
    offeredClass();
    app(SetGroupTeacher::class)->handle($group, $this->colleague, User::factory()->admin()->create());

    expect(teacherRows())->toBe([])
        ->and(array_column(teacherRows($this->colleague), 'id'))->toBe([$group->id]);
});

it('OF-03: cancelar el grupo en Nexus lo quita de su carga', function () {
    $group = nexusTwin();
    offeredClass();
    $group->update(['status' => 'cancelled']);
    GroupCancelled::dispatch($group);

    expect(teacherRows())->toBe([]);
});

it('OF-03: cambiar la clave en Nexus se refleja y no duplica la clase', function () {
    $group = nexusTwin();
    offeredClass();
    app(SetGroupCode::class)->handle($group, 'Z9');

    expect(array_column(teacherRows(), 'code'))->toBe(['Z9']);
});

it('OF-03: un grupo que solo está en Nexus se ve si se editó, y sin inscritos', function () {
    offeredClass();
    $group = nexusTwin('X');
    GroupScheduleChanged::dispatch($group);

    // Al cambiar su horario, la clave del grupo sigue la hora de inicio: se busca por id.
    $rows = collect(teacherRows())->keyBy('id');

    expect($rows)->toHaveCount(2)->and($rows[$group->id]['enrollment'])->toBeNull();
});

it('OF-03: sin oferta en el periodo, editar un grupo no deja marca', function () {
    OfferGroup::query()->delete();
    GroupScheduleChanged::dispatch(nexusTwin());

    expect(GroupOfferEdit::query()->count())->toBe(0);
});

it('OF-04: los inscritos son los de la clase con sus paralelos, y se abren por carrera con la principal primero', function () {
    $class = offeredClass();
    $parallel = offeredGroup($this->upload, $this->otherPlace, 'P', [], 'XAXX010101AAA');
    $parallel->forceFill(['parent_id' => $class->id, 'enrolled' => 40, 'sii_code' => 'OTRA'])->save();

    expect(teacherRows())->toHaveCount(1)
        ->and(teacherRows()[0]['enrollment'])->toBe(['total' => 69, 'careers' => [['name' => 'Carrera A', 'enrolled' => 29, 'main' => true], ['name' => 'Carrera B', 'enrolled' => 40, 'main' => false]]]);

    Livewire::actingAs($this->user)->test('staffing::pages.my-load')
        ->assertSee('Carga de Ene-Jun 2027')
        ->assertSee('Inscritos al 1 de febrero, 10:00, según el SII.')
        ->assertSeeInOrder(['Sus grupos', 'Redes de Prueba', '69', 'Carrera A y 1 paralelo', 'Inscritos en Redes de Prueba, grupo', 'Principal', 'Carrera A', '29', 'Paralelos', 'Carrera B', '40', 'Su semana'])
        ->assertDontSeeHtml('data-testid="request-change"');
});

it('OF-04: antes de la inscripción lo dice y los grupos van por hora de inicio', function () {
    offeredClass('T', start: '14:00', end: '15:00');
    offeredClass('M');
    OfferGroup::query()->update(['enrolled' => 0]);

    $page = Livewire::actingAs($this->user)->test('staffing::pages.my-load')->assertSee('La inscripción todavía no abre en el SII.');

    expect(array_column($page->viewData('rows'), 'code'))->toBe(['M', 'T']);
});

it('OF-03: con oferta del SII no se piden cambios, tampoco llamando a la acción', function () {
    $group = nexusTwin();
    offeredClass();

    Livewire::actingAs($this->user)->test('staffing::pages.my-load')->call('openRequest', $group->id)->assertForbidden();
});

it('OF-03: otro docente no ve sus grupos ni sus inscritos', function () {
    offeredClass();
    $other = User::factory()->withRole(Role::Docente)->create();
    $this->colleague->update(['user_id' => $other->id]);

    Livewire::actingAs($other)->test('staffing::pages.my-load')->assertDontSee('Redes de Prueba')->assertSee('Todavía no tiene grupos asignados');
});

it('OF-03: entre semestres abre el que sigue, también con la carga oculta, y se puede volver al que terminó', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00', 'America/Ciudad_Juarez'));
    $ended = Term::factory()->create(['code' => '20263', 'name' => 'Ago-Dic 2026', 'starts_on' => '2026-08-17', 'ends_on' => '2026-12-11']);
    offeredClass();
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(AcademicLoadVisibility::SETTING), false);
    app(Actor::class)->refresh();

    Livewire::actingAs($this->user)->test('staffing::pages.my-load')
        ->assertSee('Carga de Ene-Jun 2027')
        ->assertSeeHtml('data-testid="my-load-term-picker"')
        ->set('period', $ended->id)
        ->assertSee('Carga de Ago-Dic 2026');
});
