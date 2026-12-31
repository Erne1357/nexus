<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherEmploymentRecord;
use App\Modules\Staffing\Exports\WorkScheduleSheet;
use App\Modules\Staffing\Queries\WorkScheduleQuery;
use Carbon\CarbonImmutable;

/*
| El horario de trabajo del docente en la hoja del SII (tarea 1.235, HT-02 y HT-03). Datos inventados.
*/

require_once __DIR__.'/../AcademicLoad/OfferTestHelpers.php';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'America/Ciudad_Juarez'));
    $this->upload = null;
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-25', 'ends_on' => '2027-05-28']);
    $this->subject = Subject::factory()->create(['name' => 'Diseño (Básico)', 'theory_hours' => 3, 'practice_hours' => 0]);
    $this->place = placeInPlan(StudyPlan::factory()->create(['career_id' => Career::factory()->create(['code' => 'AAA', 'name' => 'Carrera A'])->id]), $this->subject, 1);
    $this->user = User::factory()->withRole(Role::Docente)->create();
    $this->me = Teacher::factory()->create(['rfc' => 'XAXX010101AAA', 'name' => 'Docente Uno', 'user_id' => $this->user->id, 'hired_on' => '2002-03-04']);
    TeacherDepartment::factory()->create(['teacher_id' => $this->me->id, 'department_id' => Department::factory()->create(['name' => 'Pruebas'])->id, 'is_primary' => true]);
});

function sheetClass(array $sessions, string $code = 'A', string $rfc = 'XAXX010101AAA'): OfferGroup
{
    return offeredGroup(test()->upload ??= appliedOffer(test()->term), test()->place, $code, $sessions, $rfc);
}

/** El texto de la hoja: junta lo que se escribe en cada página. */
function sheetText(string $pdf): string
{
    preg_match_all('/<<\/Filter\/FlateDecode\/Length \d+>>\nstream\n(.*?)\nendstream/s', $pdf, $streams);

    return mb_convert_encoding(implode("\n", array_map(gzuncompress(...), $streams[1])), 'UTF-8', 'Windows-1252');
}

it('HT-02: el docente abre su horario en PDF con sus datos y sus clases', function () {
    TeacherEmploymentRecord::query()->create(['teacher_id' => $this->me->id, 'plaza_keys' => '1403 E381700.0100001', 'appointment_type' => '10', 'appointment_hours' => 40, 'control_card' => '901', 'sep_joined_on' => '2001-02-03', 'studies_level' => 'J', 'studies_name' => 'PRUEBAS', 'studies_status' => 'TL']);
    sheetClass([[1, '07:00', '08:00', '203'], [2, '07:00', '08:00', '203']]);

    $response = $this->actingAs($this->user)->get(route('staffing.my-load.schedule'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toBe('inline; filename="horario-ene-jun-2027.pdf"')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    $text = sheetText($response->getContent());

    foreach (['DOCENTE UNO', 'XAXX010101AAA', 'MAESTRIA EN PRUEBAS', 'DEPARTAMENTO DE PRUEBAS', 'ENE-JUN/2027', '1403 E381700.0100001', '901', '03/02/2001', '04/03/2002', '01 Febrero Del 2027', 'DISEÑO \\(BÁSICO\\)', '07:00-08:00', 'AAA'] as $expected) {
        expect($text)->toContain($expected);
    }
    expect($text)->not->toContain('{');
});

it('HT-02: la hoja en blanco es la del SII: sin datos de nadie y con todas sus líneas', function () {
    $template = file_get_contents(app_path('Modules/Staffing/Resources/horario-de-trabajo.pdf'));

    expect(hash('sha256', $template))->toBe('7c3fce4522fba0c1c4c937c71a4b7b2504a6219c342133d43ab33632a88641cc')
        ->and(preg_match('/[A-ZÑ&]{4}\d{6}[A-Z\d]{3}/', $template))->toBe(0);
});

it('HT-02: pone un renglón por salón y otro si un día tiene dos bloques, y junta las horas seguidas', function () {
    sheetClass([[1, '07:00', '08:00', '203'], [1, '08:00', '09:00', '203'], [1, '12:00', '13:00', '203'], [2, '07:00', '08:00', 'LAB1']]);

    $rows = app(WorkScheduleQuery::class)->forTeacher($this->me, $this->term)['classes'];

    expect(array_map(fn (array $row): array => [$row['room'], $row['days']], $rows))->toBe([
        ['203', [1 => ['07:00', '09:00']]],
        ['LAB1', [2 => ['07:00', '08:00']]],
        ['203', [1 => ['12:00', '13:00']]],
    ])->and($rows[0]['students'])->toBe(29);
});

it('HT-02: con más de siete renglones sigue en otra hoja', function () {
    foreach (range('A', 'H') as $code) {
        sheetClass([[1, '07:00', '08:00', '203']], $code);
    }

    $pdf = app(WorkScheduleSheet::class)->render(app(WorkScheduleQuery::class)->forTeacher($this->me, $this->term));

    expect($pdf)->toContain('/Count 2/')->and(substr_count(sheetText($pdf), '(RFC: ) Tj (XAXX010101AAA)'))->toBe(2);
});

it('HT-03: lo que Nexus no tiene sale en blanco', function () {
    sheetClass([[1, '07:00', '08:00', '203']]);
    $data = app(WorkScheduleQuery::class)->forTeacher($this->me, $this->term);

    expect($data['fields'])->toMatchArray(['plazas' => '', 'tarjeta' => '', 'ingreso_sep' => '', 'titulado' => '', 'escolaridad' => ''])
        ->and(sheetText(app(WorkScheduleSheet::class)->render($data)))->not->toContain('{');
});

it('HT-02: nadie ve el de otro docente, y sin oferta del SII no hay hoja', function () {
    $this->actingAs($this->user)->get(route('staffing.my-load.schedule'))->assertNotFound();

    sheetClass([[1, '07:00', '08:00', '203']], 'B', 'XAXX010101BBB');
    $text = sheetText($this->actingAs($this->user)->get(route('staffing.my-load.schedule'))->assertOk()->getContent());
    expect($text)->not->toContain('07:00-08:00');

    $this->actingAs(User::factory()->withRole(Role::Alumno)->create())->get(route('staffing.my-load.schedule'))->assertForbidden();
    auth()->logout();
    $this->get(route('staffing.my-load.schedule'))->assertRedirect(route('login'));
});

it('HT-02: «Imprimir horario» sale en su carga solo si el periodo tiene oferta', function () {
    $this->actingAs($this->user)->get(route('staffing.my-load'))->assertOk()->assertDontSee('Imprimir horario');
    sheetClass([[1, '07:00', '08:00', '203']]);
    $this->actingAs($this->user)->get(route('staffing.my-load'))->assertOk()->assertSee('Imprimir horario');
});

it('HT-01: la ficha del docente muestra sus datos laborales a quien puede editarlo, no a los demás', function () {
    TeacherEmploymentRecord::query()->create(['teacher_id' => $this->me->id, 'control_card' => '90817']);

    $this->actingAs(User::factory()->admin()->create())->get(route('faculty.teachers.show', $this->me))->assertOk()->assertSee('90817')->assertSee('Sin dato del SII');

    $other = $this->actingAs(User::factory()->withRole(Role::Docente)->create())->get(route('faculty.teachers.show', $this->me));
    $other->assertDontSee('90817');
});

/** Lo escrito en un renglón de la hoja, por su x. */
function sheetRow(string $pdf, string $y): array
{
    preg_match_all('/Tf (\S+) '.preg_quote($y, '/').' Td \((.*?)\) Tj/', sheetText($pdf), $cells);
    $row = array_combine($cells[1], $cells[2]);
    ksort($row, SORT_NUMERIC);

    return array_values($row);
}

it('HT-03: el subtotal y los totales suman las horas de clase por día y por semana', function () {
    sheetClass([[1, '07:00', '09:00', '203'], [2, '07:00', '08:30', '203']]);
    $pdf = app(WorkScheduleSheet::class)->render(app(WorkScheduleQuery::class)->forTeacher($this->me, $this->term));

    expect(sheetRow($pdf, '287.15'))->toBe(['2', '1.5', '0', '0', '0', '0', '3.5'])
        ->and(sheetRow($pdf, '190.78'))->toBe(['2', '1.5', '0', '0', '0', '0', '3.5'])
        ->and(sheetRow($pdf, '100.07'))->toBe(['2', '1.5', '0', '0', '0', '3.5'])
        ->and(sheetRow($pdf, '198.71'))->toBe([])
        ->and(sheetRow($pdf, '107.15'))->toBe([]);
});

it('HT-03: con preparación, apoyo y actividades administrativas, las escribe y las suma', function () {
    sheetClass([[1, '12:00', '13:00', '203'], [5, '12:00', '13:00', '203']]);
    $pdf = app(WorkScheduleSheet::class)->render([
        ...app(WorkScheduleQuery::class)->forTeacher($this->me, $this->term),
        'preparation' => [5 => ['07:00', '12:00']],
        'support' => [1 => [5 => ['13:00', '15:00']]],
        'admin' => [['position' => 'Coordinador', 'unit' => 'Centro de Cómputo', 'days' => [1 => ['07:00', '10:00']]]],
    ]);

    expect(sheetRow($pdf, '297.64'))->toContain('07:00-12:00')
        ->and(sheetRow($pdf, '287.15'))->toBe(['1', '0', '0', '0', '6', '0', '7'])
        ->and(sheetRow($pdf, '198.71'))->toBe(['0', '0', '0', '0', '2', '2'])
        ->and(sheetRow($pdf, '190.78'))->toBe(['1', '0', '0', '0', '8', '0', '9'])
        ->and(sheetRow($pdf, '148.26'))->toBe(['COORDINADOR', 'CENTRO DE CÓMPUTO', '07:00-10:00', '3'])
        ->and(sheetRow($pdf, '100.07'))->toBe(['4', '0', '0', '0', '8', '12']);
});
