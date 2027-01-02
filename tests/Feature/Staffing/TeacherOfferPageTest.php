<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Actions\Transitions\OpenLoadForSelection;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\AssignedSurface;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Staffing\Models\StaffingRanking;
use App\Modules\Staffing\Queries\TeacherOfferQuery;
use App\Modules\Staffing\Rules\OfferRankingVisibility;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| «Oferta del departamento» (HC-17, tarea 3.10): el docente ve todos los grupos de sus departamentos desde que la carga
| entra a staffing. Su propio lugar y desglose (nunca el de los demás) solo con «Mostrar al docente su lugar en el ranking
| (Oferta)» encendido (SEL-21, tarea 1.104); por omisión no los ve.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->c2 = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->c1 = Campus::factory()->create(['code' => 'C1', 'name' => 'Campus I']);
    $this->sc = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->cb = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
    $this->other = Department::factory()->create(['code' => 'IND', 'name' => 'Industrial']);

    $this->me = Teacher::factory()->adscribedTo($this->sc)->create(['name' => 'Marisol Quiñones']);
    $this->user = User::factory()->withRole(Role::Docente)->create();
    $this->me->update(['user_id' => $this->user->id]);
    $this->colleague = Teacher::factory()->adscribedTo($this->sc)->create(['name' => 'Óscar Nájera']);
});

function offerGroup(Department $department, Campus $campus, array $attrs = [], ?LoadStatus $load = LoadStatus::Staffing): Group
{
    $subject = $attrs['subject'] ?? Subject::factory()->create(['department_id' => $department->id, 'name' => 'Materia '.fake()->unique()->word()]);
    unset($attrs['subject']);

    if ($load !== null) {
        AcademicLoad::query()->firstOrCreate(
            ['term_id' => test()->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $department->id],
            ['status' => $load],
        );
    }

    return Group::factory()->create(['term_id' => test()->term->id, 'campus_id' => $campus->id, 'subject_id' => $subject->id, ...$attrs]);
}

/**
 * El texto de un elemento de la página, con los espacios juntos.
 */
function offerText(Testable $page, string $selector): ?string
{
    $node = domOf($page->html())->querySelector($selector);

    return $node === null ? null : trim(preg_replace('/\s+/u', ' ', $node->textContent));
}

function offerRank(Group $group, Teacher $teacher, int $rank, array $breakdown = []): StaffingRanking
{
    return StaffingRanking::factory()->create([
        'group_id' => $group->id,
        'teacher_id' => $teacher->id,
        'rank' => $rank,
        'score' => 20 - $rank,
        'breakdown' => ['base_hours' => 40, 'history_count' => 5, 'qualification' => 'preferente', 'evaluation' => 4.5, 'remaining_hours' => 8, 'flags' => [], ...$breakdown],
    ]);
}

it('HC-17: muestra todos los grupos del departamento en todos los campus con su docente, horario y salón', function () {
    $mine = offerGroup($this->sc, $this->c2, ['code' => '1-A', 'semester' => 1, 'teacher_id' => $this->colleague->id]);
    $free = offerGroup($this->sc, $this->c1, ['code' => '3B', 'semester' => 3]);
    GroupSession::factory()->on(2, '11:00', '13:00')->create(['group_id' => $mine->id]);
    GroupSession::factory()->on(5, '11:00', '13:00')->create(['group_id' => $mine->id]);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')
        ->assertOk()
        ->assertSee('Semestre 1')
        ->assertSee('Semestre 3')
        ->assertSeeInOrder(['1-A', 'Ma Vi', '11:00–13:00', 'Asignado'])
        ->assertDontSee('Óscar Nájera')
        ->assertSee('Sin docente')
        ->assertSee('C1')
        ->assertSee('C2');
});

describe('lenguaje de la carga (tarea 1.121)', function () {
    it('LV-01: el grupo suyo va en lila con el riel y «Asignado a ti», el de otro en lila con «Asignado» sin nombre (SEL-05) y el libre con borde sólido y el faltante', function () {
        $mine = offerGroup($this->sc, $this->c2, ['code' => 'MIO', 'teacher_id' => $this->me->id]);
        $theirs = offerGroup($this->sc, $this->c2, ['code' => 'OTR', 'teacher_id' => $this->colleague->id]);
        $free = offerGroup($this->sc, $this->c1, ['code' => 'LIB']);

        $dom = domOf(Livewire::actingAs($this->user)->test('staffing::pages.offer')->html());
        $mineCard = $dom->querySelector('[data-testid="offer-group-'.$mine->id.'"]');
        $theirCard = $dom->querySelector('[data-testid="offer-group-'.$theirs->id.'"]');
        $freeCard = $dom->querySelector('[data-testid="offer-group-'.$free->id.'"]');

        expect($mineCard->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and(trim($mineCard->querySelector('[data-assigned-mark="mine"]')?->textContent ?? ''))->toBe('Asignado a usted')
            ->and($theirCard->getAttribute('class'))->toContain('bg-assigned')->not->toContain(AssignedSurface::SURFACE)
            ->and($theirCard->querySelector('[data-testid="offer-taken"]')?->getAttribute('data-assigned-mark'))->toBe('taken')
            ->and($theirCard->textContent)->not->toContain('Óscar Nájera')
            ->and($freeCard->getAttribute('class'))->not->toContain('bg-assigned')->not->toContain('border-dashed')
            ->and(array_map(fn ($chip): string => trim($chip->textContent), iterator_to_array($freeCard->querySelectorAll('[data-missing]'))))->toBe(['Sin horario', 'Sin salón', 'Sin docente'])
            ->and($freeCard->querySelector('[title="Campus I"]')?->textContent)->toContain('C1');
    });

    it('LV-02: la materia del renglón y, en el panel, el salón enlazan a donde quien mira puede ir, sin resolver nada uno por uno', function () {
        $building = Building::factory()->create(['campus_id' => $this->c2->id, 'map_key' => 'edificio-lc']);
        $room = Room::factory()->create(['building_id' => $building->id, 'code' => 'LC-1', 'map_key' => 'lc-1']);
        $group = offerGroup($this->sc, $this->c2, ['code' => 'ENL']);
        GroupSession::factory()->inRoom($room)->create(['group_id' => $group->id]);

        $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $group->id);
        $dom = domOf($page->html());
        $card = $dom->querySelector('[data-testid="offer-group-'.$group->id.'"]');
        $panelRoom = $dom->querySelector('[data-testid="offer-drawer"] a[data-entity="room"]');

        expect($card->querySelector('a'))->toBeNull()
            ->and($card->querySelector('[data-entity="room"]')?->textContent)->toContain('LC-1')
            ->and($panelRoom?->getAttribute('href'))->toBe(route('home', ['lugar' => 's:lc-1']))
            ->and($dom->querySelector('[data-testid="offer-drawer"] [data-entity="subject"]'))->not->toBeNull()
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });
});

it('HC-17: no muestra la oferta mientras la carga está en borrador o propuesta, y sí desde staffing en adelante', function () {
    offerGroup($this->sc, $this->c2, ['code' => 'DR-1'], LoadStatus::Draft);
    offerGroup($this->sc, $this->c1, ['code' => 'PR-1'], LoadStatus::Proposed);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')->assertDontSee('DR-1')->assertDontSee('PR-1');

    foreach ([LoadStatus::Staffing, LoadStatus::Adjusting, LoadStatus::Closed, LoadStatus::Approved, LoadStatus::Published, LoadStatus::Reanalysis] as $status) {
        AcademicLoad::query()->where('department_id', $this->sc->id)->update(['status' => $status]);

        Livewire::actingAs($this->user)->test('staffing::pages.offer')->assertSee('DR-1')->assertSee('PR-1');
    }
});

it('no muestra grupos cancelados ni de otros periodos ni de departamentos donde no está asignado', function () {
    offerGroup($this->sc, $this->c2, ['code' => 'CAN-1', 'status' => 'cancelled']);
    offerGroup($this->other, $this->c2, ['code' => 'OTR-1']);
    $later = Term::factory()->create(['code' => '20272']);
    $stray = offerGroup($this->sc, $this->c2, ['code' => 'FUT-1']);
    $stray->update(['term_id' => $later->id]);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')
        ->assertDontSee('CAN-1')->assertDontSee('OTR-1')->assertDontSee('FUT-1')->assertDontSee('Industrial');
});

it('con varios departamentos hay una pestaña por cada uno y ?depto= elige', function () {
    $this->me->adscriptions()->create(['department_id' => $this->cb->id, 'is_primary' => false]);
    offerGroup($this->sc, $this->c2, ['code' => 'SCG-1']);
    offerGroup($this->cb, $this->c2, ['code' => 'CBG-1']);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')
        ->assertSee('Sistemas y Computación')->assertSee('Ciencias Básicas')
        ->assertSee('CBG-1')->assertDontSee('SCG-1')
        ->set('department', 'SC')
        ->assertSee('SCG-1')->assertDontSee('CBG-1');

    Livewire::actingAs($this->user)->withQueryParams(['depto' => 'SC'])->test('staffing::pages.offer')->assertSee('SCG-1')->assertDontSee('CBG-1');
});

it('LV-02: la carrera del grupo es x-core::career-tag con su nombre en la ficha y en el panel', function () {
    $group = offerGroup($this->sc, $this->c2, ['code' => '1-A']);
    $card = domOf(Livewire::actingAs($this->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="offer-group-'.$group->id.'"]');
    $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $group->id);
    $drawerTags = domOf($page->html())->querySelectorAll('[data-testid="offer-drawer"] abbr');

    expect($card->querySelector('abbr'))->not->toBeNull()
        ->and($card->querySelector('abbr')->getAttribute('title'))->toBe($group->ownerCareer->name)
        ->and(count($drawerTags))->toBeGreaterThanOrEqual(2);
});

it('LV-03: un grupo sin salón dice «Sin salón» en la ficha y en el panel, no una raya; si pasa de su carga dice cuántas horas de más', function () {
    $group = offerGroup($this->sc, $this->c2, ['code' => '1-A']);
    GroupSession::factory()->on(1, '07:00', '09:00')->create(['group_id' => $group->id, 'room_id' => null]);
    offerRank($group, $this->me, 1, ['remaining_hours' => 0, 'remaining_after_hours' => -2]);

    $page = Livewire::actingAs($this->user)->test('staffing::pages.offer');
    expect(strip_tags($page->html()))->toContain('Sin salón');

    $page->call('open', $group->id);

    expect(offerText($page, '[data-testid="offer-drawer"]'))->toContain('Sin salón')->not->toContain('-2 h')
        ->and(offerText($page, '[data-testid="offer-remaining"]'))->toBe('Le quedan 0 h y con este grupo tendría 2 h de más.');
});

it('SEL-21: con el parámetro encendido muestra su propio lugar («3 de 18»), «tu mejor lugar» por materia y «Asignado a ti»', function () {
    offerRanking();
    $subject = Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Fundamentos']);
    $first = offerGroup($this->sc, $this->c2, ['code' => '1-A', 'subject' => $subject]);
    $second = offerGroup($this->sc, $this->c2, ['code' => '1B', 'subject' => $subject, 'teacher_id' => $this->me->id]);
    offerRank($first, $this->me, 3);
    offerRank($first, $this->colleague, 1);
    offerRank($second, $this->me, 1);

    $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')
        ->assertSee('Asignado a usted')
        ->assertSee('Su mejor lugar')
        ->assertSeeHtml('data-testid="offer-best-'.$subject->code.'"');

    expect(offerText($page, '[data-testid="offer-group-'.$first->id.'"] [data-testid="offer-position"]'))->toBe('3 de 2');
});

it('SEL-21: con el parámetro encendido el panel muestra solo SU desglose y nada de los demás docentes', function () {
    offerRanking();
    $group = offerGroup($this->sc, $this->c2, ['code' => '1-A']);
    offerRank($group, $this->me, 2, ['history_count' => 5, 'evaluation' => 4.5, 'remaining_hours' => 8, 'remaining_after_hours' => 4]);
    $rival = offerRank($group, $this->colleague, 1, ['history_count' => 77, 'evaluation' => 3.37, 'base_hours' => 99]);
    $rival->update(['score' => 123.45]);

    $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')
        ->call('open', $group->id)
        ->assertSee('Su desglose')
        ->assertSeeInOrder(['Criterio', 'Suyo', 'Puntos'])
        ->assertSee('Preferente')
        ->assertSee('4.5')
        ->assertSeeHtml('data-testid="offer-remaining"');

    expect(offerText($page, '[data-testid="offer-place"] p'))->toBe('2 de 2 docentes');

    $text = strip_tags($page->html());

    expect($text)->not->toContain('123.45')->not->toContain('3.37')->not->toContain('99 h')->not->toContain('Óscar Nájera');
});

it('SEL-21: con el parámetro encendido el panel de un docente sin evaluación dice «sin evaluación» y sin ranking dice que no está', function () {
    offerRanking();
    $ranked = offerGroup($this->sc, $this->c2, ['code' => '1-A']);
    $unranked = offerGroup($this->sc, $this->c2, ['code' => '1B']);
    offerRank($ranked, $this->me, 1, ['evaluation' => null, 'flags' => ['sin_evaluacion', 'choque']]);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')
        ->call('open', $ranked->id)->assertSee('sin evaluación')->assertSee('Se empalma con su horario')
        ->call('open', $unranked->id)->assertSee('No está en el ranking de este grupo.');
});

it('HC-01: el panel dice con cuál de SUS grupos choca el grupo y a qué hora', function () {
    $offered = offerGroup($this->sc, $this->c2, ['code' => '1-A']);
    GroupSession::factory()->on(1, '07:00', '09:00')->create(['group_id' => $offered->id]);
    GroupSession::factory()->on(3, '07:00', '09:00')->create(['group_id' => $offered->id]);
    $mine = offerGroup($this->sc, $this->c1, ['code' => 'A4', 'teacher_id' => $this->me->id, 'subject' => Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Ingeniería Económica'])]);
    GroupSession::factory()->on(1, '08:00', '10:00')->create(['group_id' => $mine->id]);
    GroupSession::factory()->on(2, '07:00', '09:00')->create(['group_id' => $mine->id]);
    $notMine = offerGroup($this->sc, $this->c2, ['code' => 'Z9', 'teacher_id' => $this->colleague->id]);
    GroupSession::factory()->on(3, '07:00', '09:00')->create(['group_id' => $notMine->id]);
    offerRank($offered, $this->me, 12, ['flags' => ['choque']]);

    $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $offered->id);

    expect(offerText($page, '[data-testid="offer-clashes"]'))->toBe('Se empalma con su horario A4 Ingeniería Económica, C1 Lu 8:00–10:00')
        ->and(offerText($page, '[data-testid="offer-group-'.$offered->id.'"] [data-testid="offer-marks"]'))->toBe('Choque');
});

it('el panel tiene su botón para cerrar', function () {
    $group = offerGroup($this->sc, $this->c2, ['code' => '1-A']);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $group->id)->assertSeeHtml('aria-label="Cerrar el panel"');
});

it('abrir el panel con el id de un grupo que no es de su oferta no muestra nada', function () {
    $foreign = offerGroup($this->other, $this->c2, ['code' => 'OTR-1']);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $foreign->id)->assertDontSee('OTR-1');
});

it('filtra por materia (?q=), semestre, «Sin docente» y, con el parámetro encendido (SEL-21), «Entre tus 3 primeros»', function () {
    offerRanking();
    $algebra = offerGroup($this->sc, $this->c2, ['code' => 'AL-1', 'semester' => 1, 'teacher_id' => $this->colleague->id, 'subject' => Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Álgebra Lineal'])]);
    $redes = offerGroup($this->sc, $this->c2, ['code' => 'RE-1', 'semester' => 5, 'subject' => Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Redes'])]);
    $bd = offerGroup($this->sc, $this->c2, ['code' => 'BD-1', 'semester' => 5, 'subject' => Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Bases de Datos'])]);
    offerRank($algebra, $this->me, 9);
    offerRank($redes, $this->me, 2);
    offerRank($bd, $this->me, 7);

    Livewire::actingAs($this->user)->withQueryParams(['q' => 'algebra'])->test('staffing::pages.offer')
        ->assertSee('AL-1')->assertDontSee('RE-1')->assertDontSee('BD-1')
        ->call('clearFilters')->set('semester', '5')->assertDontSee('AL-1')->assertSee('RE-1')->assertSee('BD-1')
        ->call('clearFilters')->set('state', 'sin')->assertDontSee('AL-1')->assertSee('RE-1')
        ->call('clearFilters')->set('state', 'top')->assertSee('RE-1')->assertDontSee('AL-1')->assertDontSee('BD-1')
        ->assertSee('Quitar filtros');
});

it('SEL-21: con el parámetro encendido, «Entre tus 3 primeros» cuenta exactamente lo que muestra: lugar 1 a 3, sin marca que lo baje (tampoco pasar su banda, HC-08) y sin contar los suyos', function () {
    offerRanking();
    $top = offerGroup($this->sc, $this->c2, ['code' => 'TOP1']);
    $noHours = offerGroup($this->sc, $this->c2, ['code' => 'SIN1']);
    $clash = offerGroup($this->sc, $this->c2, ['code' => 'CHO1']);
    $unavailable = offerGroup($this->sc, $this->c2, ['code' => 'NOD1']);
    $mine = offerGroup($this->sc, $this->c2, ['code' => 'MIO1', 'teacher_id' => $this->me->id]);
    $far = offerGroup($this->sc, $this->c2, ['code' => 'LEJ1']);
    offerRank($top, $this->me, 3, ['flags' => ['sin_evaluacion']]);
    offerRank($noHours, $this->me, 1, ['flags' => ['sin_horas']]);
    offerRank($clash, $this->me, 2, ['flags' => ['choque']]);
    offerRank($unavailable, $this->me, 1, ['flags' => ['no_disponible']]);
    offerRank($mine, $this->me, 1);
    offerRank($far, $this->me, 4);

    $page = Livewire::actingAs($this->user)->test('staffing::pages.offer');

    expect(offerText($page, '[data-testid="offer-state-top"]'))->toBe('Entre sus 3 primeros 1');

    $page->set('state', 'top')->assertSee('TOP1')
        ->assertDontSee('SIN1')->assertDontSee('CHO1')->assertDontSee('NOD1')->assertDontSee('MIO1')->assertDontSee('LEJ1')
        ->assertSee('Mostrando');

    expect(offerText($page, '[data-testid="offer-state-todos"]'))->toBe('Todos 6')
        ->and(offerText($page, '[data-testid="offer-state-sin"]'))->toBe('Sin docente 5');
});

it('mantiene un número constante de consultas sin importar cuántos grupos hay', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(TeacherOfferQuery::class)->forTeacher($this->me, $this->term);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $one = offerGroup($this->sc, $this->c2, ['teacher_id' => $this->colleague->id]);
    GroupSession::factory()->inRoom(Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $this->c2->id])->id]))->create(['group_id' => $one->id]);
    offerRank($one, $this->me, 1);
    $few = $count();

    foreach (range(1, 8) as $hour) {
        $group = offerGroup($this->sc, $this->c1, ['teacher_id' => $this->colleague->id]);
        GroupSession::factory()->on(3, sprintf('%02d:00', 6 + $hour), sprintf('%02d:00', 7 + $hour))->create(['group_id' => $group->id]);
        offerRank($group, $this->me, 2);
        offerRank($group, $this->colleague, 1);
    }

    expect($count())->toBe($few)->and($few)->toBeLessThanOrEqual(14);
});

describe('SEL-21: sin su lugar en el ranking', function () {
    it('el parámetro está declarado en Parámetros, apagado por omisión', function () {
        $definition = app(SettingRegistry::class)->find(OfferRankingVisibility::SETTING);

        expect($definition)->not->toBeNull()
            ->and($definition->default)->toBeFalse()
            ->and($definition->label)->toBe('Mostrar al docente su lugar en el ranking (Oferta Académica)')
            ->and(OfferRankingVisibility::shown())->toBeFalse();

        offerRanking();

        expect(OfferRankingVisibility::shown())->toBeTrue();
    });

    it('por omisión la Oferta no muestra «Tu mejor lugar», «Entre tus 3 primeros» ni su lugar en cada ficha, y sí «Asignado a ti» y las marcas', function () {
        $subject = Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Fundamentos']);
        $first = offerGroup($this->sc, $this->c2, ['code' => '1-A', 'subject' => $subject]);
        $second = offerGroup($this->sc, $this->c2, ['code' => '1B', 'subject' => $subject, 'teacher_id' => $this->me->id]);
        $clash = offerGroup($this->sc, $this->c2, ['code' => '1C', 'subject' => $subject]);
        $unranked = offerGroup($this->sc, $this->c2, ['code' => '1D', 'subject' => $subject]);
        offerRank($first, $this->me, 3);
        offerRank($first, $this->colleague, 1);
        offerRank($second, $this->me, 1);
        offerRank($clash, $this->me, 2, ['flags' => ['choque', 'no_disponible']]);

        $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')
            ->assertSee('1-A')->assertSee('1C')->assertSee('1D')
            ->assertSee('Asignado a usted')
            ->assertDontSee('Su mejor lugar')
            ->assertDontSee('Entre sus 3 primeros')
            ->assertDontSee('Sin lugar')
            ->assertDontSeeHtml('data-testid="offer-best-')
            ->assertDontSeeHtml('data-testid="offer-position"')
            ->assertDontSeeHtml('data-testid="offer-state-top"');

        expect(offerText($page, '[data-testid="offer-group-'.$first->id.'"]'))->not->toContain('3 de 2')
            ->and(offerText($page, '[data-testid="offer-group-'.$clash->id.'"] [data-testid="offer-marks"]'))->toBe('Choque No disponible')
            ->and(offerText($page, '[data-testid="offer-state-todos"]'))->toBe('Todos 4')
            ->and(offerText($page, '[data-testid="offer-state-sin"]'))->toBe('Sin docente 3');
    });

    it('por omisión ?estado=top no filtra: vuelve a «Todos»', function () {
        $top = offerGroup($this->sc, $this->c2, ['code' => 'TOP1']);
        $far = offerGroup($this->sc, $this->c2, ['code' => 'LEJ1']);
        offerRank($top, $this->me, 1);
        offerRank($far, $this->me, 9);

        Livewire::actingAs($this->user)->withQueryParams(['estado' => 'top'])->test('staffing::pages.offer')
            ->assertSet('state', 'todos')->assertSee('TOP1')->assertSee('LEJ1')
            ->set('state', 'top')->assertSet('state', 'todos')->assertSee('LEJ1');
    });

    it('si el admin lo apaga con «Entre tus 3 primeros» elegido, la página sigue y muestra todos', function () {
        offerRanking();
        $top = offerGroup($this->sc, $this->c2, ['code' => 'TOP1']);
        $far = offerGroup($this->sc, $this->c2, ['code' => 'LEJ1']);
        offerRank($top, $this->me, 1);
        offerRank($far, $this->me, 9);

        $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')->set('state', 'top')->assertDontSee('LEJ1');

        offerRanking(false);

        $page->call('selectionChanged')->assertOk()->assertSee('TOP1')->assertSee('LEJ1')->assertDontSee('Entre sus 3 primeros');
    });

    it('por omisión el panel no muestra su lugar ni su desglose, y sí sus avisos, con cuál de sus grupos choca y sus horas', function () {
        $offered = offerGroup($this->sc, $this->c2, ['code' => '1-A']);
        GroupSession::factory()->on(1, '07:00', '09:00')->create(['group_id' => $offered->id]);
        $mine = offerGroup($this->sc, $this->c1, ['code' => 'A4', 'teacher_id' => $this->me->id, 'subject' => Subject::factory()->create(['department_id' => $this->sc->id, 'name' => 'Ingeniería Económica'])]);
        GroupSession::factory()->on(1, '08:00', '10:00')->create(['group_id' => $mine->id]);
        offerRank($offered, $this->me, 2, ['flags' => ['choque', 'no_disponible'], 'history_count' => 5, 'remaining_hours' => 8, 'remaining_after_hours' => 4]);
        offerRank($offered, $this->colleague, 1);

        $page = Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $offered->id)
            ->assertSee('Se empalma con su horario')
            ->assertSee('No disponible')
            ->assertDontSee('Su lugar')
            ->assertDontSee('Su desglose')
            ->assertDontSee('Puntaje')
            ->assertDontSee('No está en el ranking')
            ->assertDontSeeHtml('data-testid="offer-place"')
            ->assertDontSeeHtml('data-testid="offer-breakdown"');

        expect(offerText($page, '[data-testid="offer-clashes"]'))->toBe('Se empalma con su horario A4 Ingeniería Económica, C1 Lu 8:00–10:00')
            ->and(offerText($page, '[data-testid="offer-remaining"]'))->toBe('Le quedan 8 h y con este grupo le quedarían 4 h.')
            ->and(offerText($page, '[data-testid="offer-drawer"]'))->not->toContain('2 de 2');
    });

    it('por omisión el panel de un grupo sin ranking no dice nada de su lugar', function () {
        $unranked = offerGroup($this->sc, $this->c2, ['code' => '1B']);

        Livewire::actingAs($this->user)->test('staffing::pages.offer')->call('open', $unranked->id)
            ->assertSee('Carrera dueña')
            ->assertDontSee('No está en el ranking')
            ->assertDontSeeHtml('data-testid="offer-place"');
    });
});

describe('alcance', function () {
    it('un usuario sin puesto de docente recibe 403', function () {
        Livewire::actingAs(User::factory()->create())->test('staffing::pages.offer')->assertForbidden();
    });

    it('un jefe de departamento sin ficha de docente recibe 403', function () {
        $jefe = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->c2->id, 'department_id' => $this->sc->id])->create();
        offerGroup($this->sc, $this->c2, ['code' => '1-A']);

        Livewire::actingAs($jefe)->test('staffing::pages.offer')->assertForbidden();
    });

    it('un docente sin ficha ligada a su usuario ve un aviso y ningún grupo', function () {
        $loose = User::factory()->withRole(Role::Docente)->create();
        offerGroup($this->sc, $this->c2, ['code' => '1-A']);

        Livewire::actingAs($loose)->test('staffing::pages.offer')->assertOk()->assertSee('no está ligado a una ficha de docente')->assertDontSee('1-A');
    });

    it('un docente de otro departamento no ve la oferta de este', function () {
        $industrial = Teacher::factory()->adscribedTo($this->other)->create();
        $user = User::factory()->withRole(Role::Docente)->create();
        $industrial->update(['user_id' => $user->id]);
        offerGroup($this->sc, $this->c2, ['code' => 'SCG-1']);
        offerGroup($this->other, $this->c2, ['code' => 'INDG1']);

        Livewire::actingAs($user)->test('staffing::pages.offer')->assertDontSee('SCG-1')->assertSee('INDG1');
    });

    it('un docente sin asignaciones vigentes ve un aviso', function () {
        $this->me->adscriptions()->delete();
        offerGroup($this->sc, $this->c2, ['code' => '1-A']);

        Livewire::actingAs($this->user)->test('staffing::pages.offer')->assertSee('No está asignado')->assertDontSee('1-A');
    });

    it('la ruta pide sesión y aparece en Carga académica solo para el docente (MN-05)', function () {
        $this->get('/mi-espacio/oferta')->assertRedirect('/login');
        $this->actingAs($this->user)->get('/mi-espacio/oferta')->assertOk()->assertSee('Mi espacio');
        $this->actingAs(User::factory()->create())->get('/mi-espacio/oferta')->assertForbidden();
    });
});

it('SEL-20: la carga abierta sin orden de selección ya se ve en la Oferta, también con la carga académica oculta, y antes no', function () {
    offerGroup($this->sc, $this->c1, ['code' => 'DEF-1'], LoadStatus::Draft);
    $load = AcademicLoad::query()->where('department_id', $this->sc->id)->firstOrFail();

    Livewire::actingAs($this->user)->test('staffing::pages.offer')->assertDontSee('DEF-1');

    $admin = User::factory()->admin()->create();
    app(OpenLoadForSelection::class)->handle($load, $admin, 'Carga definitiva, sin orden de selección');
    $setting = app(SettingRegistry::class)->get(AcademicLoadVisibility::SETTING);
    app(UpdateSetting::class)->handle($setting, false);

    Livewire::actingAs($this->user)->test('staffing::pages.offer')->assertSee('DEF-1');
    $this->actingAs($this->user)->get(route('staffing.offer'))->assertOk()->assertSee('DEF-1');
});

it('SEL-20: el docente de otro departamento no ve la oferta abierta y el alumno no entra', function () {
    offerGroup($this->sc, $this->c1, ['code' => 'DEF-2'], LoadStatus::Staffing);
    $outsider = Teacher::factory()->adscribedTo($this->other)->create();
    $outsiderUser = User::factory()->withRole(Role::Docente)->create();
    $outsider->update(['user_id' => $outsiderUser->id]);

    Livewire::actingAs($outsiderUser)->test('staffing::pages.offer')->assertDontSee('DEF-2');
    $this->actingAs(User::factory()->withRole(Role::Alumno)->create())->get(route('staffing.offer'))->assertForbidden();
});
