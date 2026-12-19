<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Database\Factories\LoadSnapshotFactory;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\LoadSnapshot;
use App\Modules\AcademicLoad\Rules\PublishedThrottle;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Las páginas públicas de lo publicado (tarea 4.4, DESIGN.md, «Consulta publicada», variante A «Fichas por materia»):
| se ven sin sesión, leen solo de los snapshots y no enseñan cupos, versiones, RFC, justificaciones ni lo que falta por
| publicar; el personal con permiso sí ve la franja «Sin publicar» (P7).
*/

/**
 * La carga publicada de un departamento en la modalidad (M1; Presencial si no se da), con sus grupos en ese campus.
 *
 * @param  list<array<string, mixed>>  $groups
 */
function publishedPagesSnapshot(Term $term, Campus $campus, string $department, array $groups, string $at = '2026-12-12 10:30', LoadStatus $status = LoadStatus::Published, string $modality = 'PRES'): AcademicLoad
{
    $groups = array_map(fn (array $group): array => [...$group, 'campus' => ['id' => $campus->id, 'code' => $campus->code, 'name' => $campus->name]], $groups);

    $load = AcademicLoad::factory()
        ->for($term)
        ->state(['modality_id' => modalityOf($modality)->id])
        ->for(Department::query()->firstWhere('code', $department) ?? Department::factory()->create(['code' => $department, 'name' => 'Departamento '.$department]))
        ->inStatus($status)
        ->create();

    LoadSnapshot::factory()->for($load)->publishedAt(CarbonImmutable::parse($at))->withGroups($groups)->create();

    return $load;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function publishedPagesGroup(string $subject, string $name, string $code, array $overrides = []): array
{
    return LoadSnapshotFactory::group([
        'code' => $code,
        'subject' => ['id' => (string) Str::uuid7(), 'code' => $subject, 'name' => $name, 'credits' => 5, 'theory_hours' => 3, 'practice_hours' => 2, 'department_id' => (string) Str::uuid7()],
        ...$overrides,
    ]);
}

function publishedPagesIndex(): Testable
{
    return Livewire::withQueryParams(['periodo' => '20271', 'campus' => 'C2'])->test('academic-load::pages.published.index');
}

beforeEach(function () {
    $this->term = Term::factory()->create(['code' => '20271', 'name' => 'Enero–Junio 2027', 'starts_on' => '2027-01-25']);
    $this->c2 = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->c1 = Campus::factory()->create(['code' => 'C1', 'name' => 'Campus I']);

    $this->career = ['id' => (string) Str::uuid7(), 'code' => 'ISC', 'name' => 'Ingeniería en Sistemas Computacionales'];
    $this->plan = ['id' => (string) Str::uuid7(), 'code' => 'ISIC-2010-224'];
    $this->laura = ['id' => (string) Str::uuid7(), 'rfc' => 'RIML800101AB1', 'name' => 'Laura Ríos Medina'];
    $this->room = ['id' => (string) Str::uuid7(), 'code' => 'B-12', 'name' => 'Aula B-12', 'building' => ['id' => (string) Str::uuid7(), 'code' => 'B', 'name' => 'Edificio B'], 'owner_department_id' => null];
    $this->placement = fn (int $semester = 3) => LoadSnapshotFactory::placement(['career' => $this->career, 'study_plan' => $this->plan, 'semester' => $semester, 'seats' => 40]);

    $this->groupB = publishedPagesGroup('ACF-0904', 'Cálculo Vectorial', 'B', [
        'teacher' => $this->laura,
        'capacity' => 37,
        'justification' => 'Sin salón por causa de fuerza mayor',
        'placements' => [($this->placement)()],
        'sessions' => [
            LoadSnapshotFactory::session(['day' => 1, 'starts_at' => '07:00', 'ends_at' => '09:00', 'room' => $this->room]),
            LoadSnapshotFactory::session(['day' => 3, 'starts_at' => '08:00', 'ends_at' => '09:00', 'kind' => 'practica', 'kind_label' => 'Práctica', 'room' => null]),
        ],
    ]);
    $this->groupD = publishedPagesGroup('AED-1026', 'Estructura de Datos', 'D', [
        'teacher' => null,
        'placements' => [($this->placement)()],
        'sessions' => [LoadSnapshotFactory::session(['day' => 2, 'starts_at' => '10:00', 'ends_at' => '12:00', 'kind' => 'virtual', 'kind_label' => 'Virtual', 'room' => null])],
    ]);
    $this->basic = publishedPagesSnapshot($this->term, $this->c2, 'CB', [$this->groupB, $this->groupD]);
    publishedPagesSnapshot($this->term, $this->c1, 'CBI', [publishedPagesGroup('ACF-0000', 'Solo del Campus I', 'Z', ['placements' => [LoadSnapshotFactory::placement()]])], '2026-12-09 08:00');

    $this->semesterUrl = fn (array $query = []) => route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'carrera' => 'ISC', ...$query]);
    $this->indexUrl = route('published.index', ['periodo' => '20271', 'campus' => 'C2']);
});

describe('inicio', function () {
    it('responde sin sesión con las carreras publicadas y sus botones de semestre', function () {
        $this->get($this->indexUrl)
            ->assertOk()
            ->assertSee('Ingeniería en Sistemas Computacionales')
            ->assertSee('Actualizado el 12 de diciembre de 2026')
            ->assertSee('aria-label="ISC, semestre 3"', false)
            ->assertDontSee('Solo del Campus I');
    });

    it('sin parámetros toma el primer campus del primer periodo publicado y con ellos el que se pide', function () {
        $this->get(route('published.index'))->assertOk()->assertSee('Campus I');
        $this->get(route('published.index', ['periodo' => '20271', 'campus' => 'C1']))->assertOk()->assertSee('Campus I');
    });

    it('sin publicaciones en el campus dice que todavía no hay horarios', function () {
        Campus::factory()->create(['code' => 'EAD', 'name' => 'Campus Virtual']);
        $this->get(route('published.index', ['periodo' => '20271', 'campus' => 'EAD']))->assertOk()->assertSee('Todavía no hay horarios publicados para Campus Virtual en Enero–Junio 2027.');
        $this->get(route('published.index', ['periodo' => '29999', 'campus' => 'C2']))->assertNotFound();
    });

    it('lista el último periodo publicado y no mezcla la carga de otro periodo', function () {
        $old = Term::factory()->create(['code' => '20263', 'name' => 'Agosto–Diciembre 2026', 'starts_on' => '2026-08-17']);
        publishedPagesSnapshot($old, $this->c2, 'CB', [publishedPagesGroup('OLD-0001', 'Materia vieja', 'A', ['placements' => [($this->placement)(1)]])], '2026-06-01 08:00');

        $this->get($this->indexUrl)->assertOk()->assertSee('Enero–Junio 2027')->assertDontSee('OLD-0001');
        $this->get(route('published.index', ['periodo' => '20263', 'campus' => 'C2']))->assertOk()->assertSee('Agosto–Diciembre 2026');
    });

    it('busca docentes sin acentos y enlaza a su vista', function () {
        publishedPagesIndex()
            ->set('teacherSearch', 'rios')
            ->assertSee('Laura Ríos Medina')
            ->assertSeeHtml(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]))
            ->set('teacherSearch', 'zz-sin-coincidencia')
            ->assertSee('Ningún docente coincide');
    });

    it('busca salones y enlaza a su vista con el edificio', function () {
        publishedPagesIndex()
            ->set('roomSearch', 'b-12')
            ->assertSee('Edificio B')
            ->assertSeeHtml(route('published.room', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'salon' => $this->room['id']]));
    });

    it('ofrece una select de retícula cuando la carrera tiene varias, la de código mayor primero', function () {
        $newer = ['id' => (string) Str::uuid7(), 'code' => 'ISIC-2024-300'];
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [LoadSnapshotFactory::placement(['career' => $this->career, 'study_plan' => $newer, 'semester' => 1])]])]);

        $test = publishedPagesIndex();
        $test->assertSeeHtml('aria-label="Retícula de ISC"');
        expect(Str::before($test->html(), 'ISIC-2010-224'))->toContain('ISIC-2024-300');
        $test->set('plans.ISC', 'ISIC-2010-224')->assertSeeHtml('reticula=ISIC-2010-224&amp;semestre=3');
    });

    it('sin salones en el perfil no ofrece la búsqueda por salón', function () {
        modalityOf('PRES')->update(['settings' => [...ModalityProfile::DEFAULTS, 'uses_rooms' => false]]);
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [($this->placement)()]])], '2026-12-13 10:00');

        $this->get($this->indexUrl)->assertOk()->assertDontSee('Por salón');
    });
});

describe('semestre', function () {
    it('muestra una ficha por grupo del snapshot, agrupadas por materia, sin sesión', function () {
        $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 3]))
            ->assertOk()
            ->assertSee('Ingeniería en Sistemas Computacionales')
            ->assertSee('Semestre 3')
            ->assertSee('2 materias · 2 grupos')
            ->assertSee('ACF-0904')->assertSee('Cálculo Vectorial')->assertSee('5 créditos')->assertSee('1 grupo')
            ->assertSee('AED-1026')
            ->assertSee('Actualizado el 12 de diciembre de 2026')
            ->assertDontSee('Solo del Campus I');
    });

    it('pone por asignar al grupo sin docente y a la sesión presencial sin salón, y virtual a la virtual', function () {
        $html = $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 3]))->assertOk()->getContent();

        expect($html)->toContain('Por asignar')->toContain('Virtual')->toContain('Laura Ríos Medina')
            ->and(substr_count($html, 'Por asignar'))->toBeGreaterThanOrEqual(2)
            ->and($html)->not->toContain('alert-warning')->not->toContain('exclamation-triangle');
    });

    it('pinta la mini-semana con las horas, el salón y el enlace del docente y del salón', function () {
        $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 3]))
            ->assertSeeInOrder(['7:00', '9:00', 'B-12'])
            ->assertSeeHtml(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]))
            ->assertSeeHtml(route('published.room', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'salon' => $this->room['id']]))
            ->assertSee('Sin icono: teoría');
    });

    it('pinta en la mini-semana una sesión en un día fuera del perfil, como el sábado', function () {
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [($this->placement)(5)], 'sessions' => [LoadSnapshotFactory::session(['day' => 6, 'starts_at' => '09:00', 'ends_at' => '11:00'])]])], '2026-12-13 10:00');

        $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 5]))->assertOk()->assertSeeHtml('title="Sábado"')->assertSeeInOrder(['9:00', '11:00', 'A-101']);
    });

    it('pone el icono por sesión: un día con teoría y práctica muestra los dos', function () {
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [($this->placement)(5)], 'sessions' => [
            LoadSnapshotFactory::session(['day' => 2, 'starts_at' => '07:00', 'ends_at' => '08:00', 'kind' => 'practica', 'kind_label' => 'Práctica']),
            LoadSnapshotFactory::session(['day' => 2, 'starts_at' => '09:00', 'ends_at' => '10:00', 'kind' => 'virtual', 'kind_label' => 'Virtual', 'room' => null]),
        ]])], '2026-12-13 10:00');

        $html = $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 5]))->assertOk()->getContent();

        expect($html)->toContain('aria-label="Práctica"')->toContain('aria-label="Virtual"');
    });

    it('un semestre sin grupos lo dice y una carrera no publicada es 404', function () {
        $this->get(($this->semesterUrl)(['semestre' => 9]))->assertOk()->assertSee('No hay grupos publicados para este semestre.');
        $this->get(route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'carrera' => 'XXX']))->assertNotFound();
        $this->get(route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C1', 'carrera' => 'ISC']))->assertOk(); // C1 sí la publicó (placement de ejemplo)
    });

    it('cambiar la carrera lleva a su URL y cambiar el semestre actualiza el estado de la URL', function () {
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [LoadSnapshotFactory::placement(['career' => ['id' => (string) Str::uuid7(), 'code' => 'IEL', 'name' => 'Ingeniería Eléctrica'], 'study_plan' => ['id' => (string) Str::uuid7(), 'code' => 'IELE-2010-211'], 'semester' => 2])]])]);

        Livewire::test('academic-load::pages.published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'carrera' => 'ISC'])
            ->assertSet('plan', 'ISIC-2010-224')
            ->assertSet('semester', 3)
            ->set('carrera', 'IEL')
            ->assertRedirect(route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'carrera' => 'IEL', 'reticula' => 'IELE-2010-211', 'semestre' => 2]));
    });

    it('sin uses_time_blocks la mini-semana dice sin horario fijo', function () {
        modalityOf('PRES')->update(['settings' => [...ModalityProfile::DEFAULTS, 'uses_time_blocks' => false]]);
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [($this->placement)()], 'sessions' => []])], '2026-12-13 10:00');

        $this->get(($this->semesterUrl)(['semestre' => 3]))->assertOk()->assertSee('Sin horario fijo');
    });
});

describe('docente y salón', function () {
    it('el docente muestra sus grupos, las horas a la semana y su semana sin sesión', function () {
        $this->get(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]))
            ->assertOk()
            ->assertSee('Laura Ríos Medina')
            ->assertSee('1 grupo')
            ->assertSeeText('3 horas a la semana')
            ->assertSee('ACF-0904 · B')
            ->assertSee('Cálculo Vectorial')
            ->assertSee('Actualizado el 12 de diciembre de 2026')
            ->assertSee('ISC')
            ->assertDontSee('AED-1026');
    });

    it('el salón muestra sus grupos con el docente y el edificio', function () {
        $this->get(route('published.room', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'salon' => $this->room['id']]))
            ->assertOk()
            ->assertSee('B-12 · Aula B-12')
            ->assertSee('Edificio B')
            ->assertSeeText('2 horas a la semana')
            ->assertSee('ACF-0904 · B')
            ->assertSee('Laura Ríos Medina');
    });

    it('en celular elige el día con ?dia= y lista sus horas', function () {
        Livewire::withQueryParams(['dia' => 3])->test('academic-load::pages.published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']])
            ->assertSee('8:00')
            ->assertSeeHtml('aria-pressed="true" aria-label="Miércoles"')
            ->call('$set', 'day', 5)
            ->assertSee('Sin clases el viernes.');
    });

    it('lleva las sesiones que se empalman en carriles', function () {
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['teacher' => $this->laura, 'placements' => [($this->placement)()], 'sessions' => [LoadSnapshotFactory::session(['day' => 1, 'starts_at' => '08:00', 'ends_at' => '10:00', 'room' => null])]])], '2026-12-13 10:00');

        $this->get(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]))->assertOk()->assertSeeHtml('--lanes: 2');
    });

    it('da 404 con un uuid mal formado, uno que no es de lo publicado o la vista de salón sin salones', function () {
        $this->get('/horarios/20271/pres/docente/no-es-uuid')->assertNotFound();
        $this->get('/horarios/20271/pres/salon/123')->assertNotFound();
        $this->get(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => (string) Str::uuid7()]))->assertNotFound();
        $this->get(route('published.room', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'salon' => (string) Str::uuid7()]))->assertNotFound();

        modalityOf('PRES')->update(['settings' => [...ModalityProfile::DEFAULTS, 'uses_rooms' => false]]);
        publishedPagesSnapshot($this->term, $this->c2, 'EE', [publishedPagesGroup('EEX-0001', 'Circuitos', 'A', ['placements' => [($this->placement)()]])], '2026-12-13 10:00');
        $this->get(route('published.room', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'salon' => $this->room['id']]))->assertNotFound();
    });

    it('da 404 con un periodo, una modalidad o un campus que no existen', function () {
        $this->get('/horarios/29999/pres/docente/'.$this->laura['id'])->assertNotFound();
        $this->get('/horarios/20271/XX/docente/'.$this->laura['id'])->assertNotFound();
        $this->get('/horarios/29999/pres/carrera/ISC')->assertNotFound();
        $this->get('/horarios/20271/pres/docente/'.$this->laura['id'].'?campus=XX')->assertNotFound();
    });
});

describe('lo que el público no ve', function () {
    it('no enseña cupos, versiones, RFC, justificaciones ni estados en ninguna página', function () {
        $urls = [
            $this->indexUrl,
            ($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 3]),
            route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]),
            route('published.room', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'salon' => $this->room['id']]),
        ];

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            foreach (['RIML800101AB1', 'fuerza mayor', 'Capacidad', 'capacidad', 'cupo', 'versión', 'Versión', 'Publicada', 'Sin publicar', 'incompleto'] as $secret) {
                expect($html)->not->toContain($secret);
            }
        }
    });

    it('no avisa lo que falta por publicar aunque haya cargas sin publicar', function () {
        AcademicLoad::factory()->for($this->term)->state(['modality_id' => modalityOf('PRES')->id])->for(Department::factory()->create(['code' => 'II', 'name' => 'Industrial']))->inStatus(LoadStatus::Staffing)->create();

        $this->get($this->indexUrl)->assertOk()->assertDontSee('Sin publicar')->assertDontSee('Industrial');
    });

    it('al personal con permiso en el campus le dice qué cargas faltan por publicar y a otro rol no', function () {
        AcademicLoad::factory()->for($this->term)->state(['modality_id' => modalityOf('PRES')->id])->for(Department::factory()->create(['code' => 'II', 'name' => 'Industrial']))->inStatus(LoadStatus::Staffing)->create();

        $head = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->c2->id, 'department_id' => Department::query()->firstWhere('code', 'II')->id])->create();
        $this->actingAs($head)->get($this->indexUrl)->assertOk()->assertSee('Sin publicar')->assertSee('II · Industrial · Asignación');

        $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->c2->id, 'career_id' => Career::factory()->create()->id])->create();
        $this->actingAs($coordinator)->get($this->indexUrl)->assertOk()->assertDontSee('Sin publicar');

        $this->actingAs(User::factory()->withRole(Role::Subdireccion)->create())->get($this->indexUrl)->assertOk()->assertSee('II · Industrial · Asignación');

        $otherCampus = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->c1->id, 'department_id' => Department::factory()->create()->id])->create();
        $this->actingAs($otherCampus)->get($this->indexUrl)->assertOk()->assertDontSee('Sin publicar');
    });

    it('si no falta ninguna carga no sale la franja ni con permiso', function () {
        $head = User::factory()->admin()->create();

        $this->actingAs($head)->get($this->indexUrl)->assertOk()->assertDontSee('Sin publicar');
    });
});

describe('banda y límite', function () {
    it('el invitado ve «Iniciar sesión» y la banda lleva la liebre al inicio de la consulta', function () {
        $this->get(route('published.index'))
            ->assertOk()
            ->assertSee('Iniciar sesión')
            ->assertSeeHtml('href="'.route('login').'"')
            ->assertSeeHtml('href="'.route('published.index').'"')
            ->assertSee('Horarios oficiales del Instituto Tecnológico de Ciudad Juárez')
            ->assertDontSee('Ir a Nexus');
    });

    it('con sesión muestra el nombre y «Ir a Nexus»', function () {
        $user = User::factory()->create(['name' => 'Ana Pérez']);

        $this->actingAs($user)->get(route('published.index'))->assertOk()->assertSee('Ana Pérez')->assertSee('Ir a Nexus')->assertDontSee('Iniciar sesión');
    });

    it('cambiar el periodo o el campus lleva a /horarios con ese contexto', function () {
        $old = Term::factory()->create(['code' => '20263', 'name' => 'Agosto–Diciembre 2026', 'starts_on' => '2026-08-17']);
        publishedPagesSnapshot($old, $this->c1, 'CB', [publishedPagesGroup('OLD-0001', 'Materia vieja', 'A', ['placements' => [($this->placement)(1)]])], '2026-06-01 08:00');

        Livewire::test('academic-load::components.published-band', ['termCode' => '20271', 'modalityCode' => 'pres', 'campusCode' => 'C2'])
            ->assertSet('campus', 'C2')
            ->assertSet('modalidad', 'pres')
            ->set('campus', 'C1')
            ->assertRedirect(route('published.index', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C1']))
            ->set('periodo', '20263')
            ->assertSet('campus', 'C1')
            ->assertRedirect(route('published.index', ['periodo' => '20263', 'modalidad' => 'pres', 'campus' => 'C1']));
    });

    it('un campus desactivado da 404 y no sale en la banda', function () {
        $this->c1->update(['is_active' => false]);

        $this->get(route('published.index', ['periodo' => '20271', 'campus' => 'C1']))->assertNotFound();
        $this->get(route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C1', 'carrera' => 'ISC']))->assertNotFound();
        $this->get($this->indexUrl)->assertOk()->assertDontSeeHtml('value="C1"');
    });

    it('la banda usa el contexto de la página aunque no esté publicado y lo incluye elegido', function () {
        Campus::factory()->create(['code' => 'EAD', 'name' => 'Campus Virtual']);

        $this->get(route('published.index', ['periodo' => '20271', 'campus' => 'EAD']))->assertOk()->assertSeeHtml('<option value="EAD" selected>Campus Virtual</option>');
    });

    it('con solo el campus abre su periodo más reciente publicado', function () {
        $old = Term::factory()->create(['code' => '20263', 'name' => 'Agosto–Diciembre 2026', 'starts_on' => '2026-08-17']);
        $only = Campus::factory()->create(['code' => 'C3', 'name' => 'Campus III']);
        publishedPagesSnapshot($old, $only, 'CB', [publishedPagesGroup('OLD-0001', 'Materia vieja', 'A', ['placements' => [($this->placement)(1)]])], '2026-06-01 08:00');

        $this->get(route('published.index', ['campus' => 'C3']))->assertOk()->assertSee('Agosto–Diciembre 2026')->assertSee('Campus III');
        $this->get(route('published.index', ['campus' => 'XX']))->assertNotFound();
    });

    it('las actualizaciones de Livewire también pasan por el límite de 240 por minuto', function () {
        $key = PublishedThrottle::key();
        RateLimiter::clear($key);

        $test = publishedPagesIndex();
        for ($i = 0; $i < PublishedThrottle::PER_MINUTE; $i++) {
            RateLimiter::hit($key);
        }

        $test->set('teacherSearch', 'rios')->assertStatus(429);
        RateLimiter::clear($key);
    });

    it('la ruta pública lleva el limitador published-schedule de 240 por minuto', function () {
        foreach (['published.index', 'published.semester', 'published.teacher', 'published.room'] as $name) {
            expect(app('router')->getRoutes()->getByName($name)->gatherMiddleware())->toContain('throttle:published-schedule')->not->toContain('auth');
        }

        expect(RateLimiter::limiter('published-schedule')(request())->maxAttempts)->toBe(240);
    });
});

describe('entradas raras de la URL', function () {
    it('un semestre o un día que no son número no truenan: toman el primero', function () {
        $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 'abc']))->assertOk()->assertSee('ACF-0904');
        $this->get(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id'], 'dia' => 'abc']))->assertOk();
    });

    it('un periodo o campus con caracteres raros es 404 sin llegar a la base, nunca un error', function (string $periodo, string $campus) {
        $this->get('/horarios/'.$periodo.'/'.$campus.'/docente/'.$this->laura['id'])->assertNotFound();
        $this->get('/horarios/'.$periodo.'/pres/docente/'.$this->laura['id'].'?campus='.$campus)->assertNotFound();
        // En la consulta, TrimStrings ya le quita el byte nulo a la orilla: o se lee como «20271» o es 404, nunca 500.
        expect($this->get('/horarios?periodo='.$periodo.'&campus='.$campus)->status())->toBeIn([200, 404]);
    })->with([
        'byte nulo' => ['20271%00', 'pres'],
        'comilla' => ['20271', "C2'"],
        'muy largo' => [str_repeat('9', 20), 'pres'],
    ]);

    it('un campus inactivo es 404 también en la vista de docente', function () {
        $this->c2->update(['is_active' => false]);

        $this->get(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]))->assertNotFound();
    });
});

describe('personal con sesión', function () {
    it('ve la página pública de un docente y de un semestre igual que el público', function () {
        $this->actingAs(User::factory()->withRole(Role::Subdireccion)->create());

        $this->get(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'campus' => 'C2', 'docente' => $this->laura['id']]))
            ->assertOk()->assertSee('Laura Ríos Medina')->assertDontSee('RIML800101AB1')->assertSee('Ir a Nexus');
        $this->get(($this->semesterUrl)(['reticula' => 'ISIC-2010-224', 'semestre' => 3]))
            ->assertOk()->assertSee('ACF-0904')->assertDontSee('Sin salón por causa de fuerza mayor');
    });

    it('gasta el límite de la consulta en su propio cubo, no en el de la IP', function () {
        $user = User::factory()->withRole(Role::Subdireccion)->create();

        expect(PublishedThrottle::who(Request::create('/')))->toBe('127.0.0.1');

        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);

        expect(PublishedThrottle::who($request))->toBe((string) $user->getKey());
    });
});

describe('datos de la vista', function () {
    it('un invitado no puede llamar with() de una página pública para ver más de lo que pinta', function (string $component, Closure $parameters) {
        expect(fn () => Livewire::test($component, $parameters($this))->call('with'))
            ->toThrow(MethodNotFoundException::class);
    })->with([
        'inicio' => ['academic-load::pages.published.index', fn (): array => []],
        'semestre' => ['academic-load::pages.published.semester', fn ($test): array => ['periodo' => '20271', 'modalidad' => 'pres', 'carrera' => 'ISC']],
        'docente' => ['academic-load::pages.published.teacher', fn ($test): array => ['periodo' => '20271', 'modalidad' => 'pres', 'docente' => $test->laura['id']]],
    ]);
});

describe('modalidad, campus y fotos viejas (M1, MS13)', function () {
    it('la liga vieja por campus redirige a la de su modalidad con el campus como filtro', function () {
        $this->get('/horarios/20271/C2/carrera/ISC?reticula=ISIC-2010-224&semestre=3')
            ->assertRedirect(route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'carrera' => 'ISC', 'campus' => 'C2', 'reticula' => 'ISIC-2010-224', 'semestre' => '3']));
        $this->get('/horarios/20271/C1/docente/'.$this->laura['id'])
            ->assertRedirect(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'docente' => $this->laura['id'], 'campus' => 'C1']));
    });

    it('una consulta con arreglos en lugar de texto (?campus[]=) no truena: se ignora', function () {
        foreach (['campus', 'periodo', 'modalidad'] as $key) {
            expect($this->get('/horarios?'.$key.'[]=x')->status())->toBeIn([200, 404])
                ->and($this->get('/horarios/20271/pres/carrera/ISC?'.$key.'[]=x')->status())->toBeIn([200, 404]);
        }
    });

    it('MS16: con una sola modalidad publicada en el periodo la banda no tiene selector de modalidad', function () {
        $this->get($this->indexUrl)->assertOk()->assertDontSeeHtml('data-testid="published-modality"');
    });

    it('MS16: con dos modalidades publicadas en el periodo, la banda ofrece las dos y cambiar lleva a la otra, con el campus si ella lo tiene', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $ead = Campus::factory()->create(['code' => 'C9', 'name' => 'Campus de EAD']);
        publishedPagesSnapshot($this->term, $ead, 'SC', [publishedPagesGroup('EAD-0001', 'Materia a distancia', 'E', ['placements' => [($this->placement)(1)]])], modality: 'EAD');

        $band = Livewire::test('academic-load::components.published-band', ['termCode' => '20271', 'modalityCode' => 'pres', 'campusCode' => 'C2']);
        $options = iterator_to_array(domOf($band->html())->querySelectorAll('[data-testid="published-modality"] option'));

        expect(array_map(fn ($option): string => $option->getAttribute('value'), $options))->toBe(['ead', 'pres'])
            ->and(array_map(fn ($option): string => textOf($option), $options))->toBe(['EAD', 'Presencial']);

        $band->set('modalidad', 'ead')->assertRedirect(route('published.index', ['periodo' => '20271', 'modalidad' => 'ead']));
        Livewire::test('academic-load::components.published-band', ['termCode' => '20271', 'modalityCode' => 'ead', 'campusCode' => 'C9'])
            ->set('modalidad', 'pres')
            ->assertRedirect(route('published.index', ['periodo' => '20271', 'modalidad' => 'pres']));
    });

    it('cambiar de modalidad conserva el campus del filtro cuando la otra tiene grupos publicados ahí', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $load = AcademicLoad::factory()->for($this->term)->state(['modality_id' => modalityOf('EAD')->id])
            ->for(Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']))->inStatus(LoadStatus::Published)->create();
        LoadSnapshot::factory()->for($load)->publishedAt(CarbonImmutable::parse('2026-12-12 10:30'))->withGroups([
            [...publishedPagesGroup('EAD-0001', 'Materia a distancia', 'E', ['placements' => [($this->placement)(1)]]), 'campus' => ['id' => $this->c2->id, 'code' => 'C2', 'name' => 'Campus II']],
        ])->create();

        Livewire::test('academic-load::components.published-band', ['termCode' => '20271', 'modalityCode' => 'pres', 'campusCode' => 'C2'])
            ->set('modalidad', 'ead')
            ->assertSet('campus', 'C2')
            ->assertRedirect(route('published.index', ['periodo' => '20271', 'modalidad' => 'ead', 'campus' => 'C2']));
    });

    it('el campus de la banda sale de la modalidad elegida: en EAD solo los campus de sus grupos publicados', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $ead = Campus::factory()->create(['code' => 'C9', 'name' => 'Campus de EAD']);
        publishedPagesSnapshot($this->term, $ead, 'SC', [publishedPagesGroup('EAD-0001', 'Materia a distancia', 'E', ['placements' => [($this->placement)(1)]])], modality: 'EAD');

        $values = fn (string $modality): array => array_map(fn ($option): string => $option->getAttribute('value'), iterator_to_array(domOf(
            Livewire::test('academic-load::components.published-band', ['termCode' => '20271', 'modalityCode' => $modality])->html(),
        )->querySelectorAll('[data-testid="published-campus"] option')));

        expect($values('ead'))->toBe(['', 'C9'])
            ->and($values('pres'))->toBe(['', 'C1', 'C2']);
    });

    it('la redirección no deja que la consulta pise un parámetro del camino', function () {
        $this->get('/horarios/20271/C2/docente/'.$this->laura['id'].'?docente=x&periodo=29999&modalidad=ead&dia=3')
            ->assertRedirect(route('published.teacher', ['periodo' => '20271', 'modalidad' => 'pres', 'docente' => $this->laura['id'], 'campus' => 'C2', 'dia' => '3']));
    });

    it('MS13: una foto vieja, con el campus en la raíz, se lee como presencial con ese campus en cada grupo', function () {
        $load = AcademicLoad::factory()->for($this->term)->for(modalityOf('PRES'))
            ->for(Department::factory()->create(['code' => 'VIE', 'name' => 'Departamento viejo']))->inStatus(LoadStatus::Published)->create();
        $payload = LoadSnapshotFactory::payload($load, 1, User::factory()->create(), [
            publishedPagesGroup('VIE-0001', 'Materia de la foto vieja', 'A', ['placements' => [($this->placement)()]]),
        ], CarbonImmutable::parse('2026-12-01 09:00'));
        $c3 = Campus::factory()->create(['code' => 'C3', 'name' => 'Campus III']);
        LoadSnapshot::factory()->for($load)->create(['payload' => legacySnapshotPayload($payload, $c3)]);

        $semester = fn (string $campus) => route('published.semester', ['periodo' => '20271', 'modalidad' => 'pres', 'carrera' => 'ISC', 'campus' => $campus, 'reticula' => 'ISIC-2010-224', 'semestre' => 3]);

        $this->get($semester('C3'))->assertOk()->assertSee('Materia de la foto vieja')->assertSee('Campus III');
        $this->get($semester('C2'))->assertOk()->assertDontSee('Materia de la foto vieja')->assertSee('Cálculo Vectorial');
    });
});
