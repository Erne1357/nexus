<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\AssignedSurface;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherExternalLoad;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Models\TeacherSubjectQualification;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Queries\SelectionOrderQuery;
use App\Modules\Staffing\Rules\SelectionOrderPeersVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| «Oferta» en la orden de selección (tarea 1.33, diseño 6.4 a 6.7): con una selección publicada o en curso de su
| departamento, el docente ve el horario por hora (maqueta A) con su turno, su cuenta de horas y el orden en un drawer;
| en su turno toma y suelta grupos desde el drawer del grupo y termina su carga. Fuera de su turno es de solo lectura.
| La jefatura asigna a mano cualquier grupo a cualquier hora. Nombres ficticios.
*/

beforeEach(function () {
    $this->freezeTime();
    $this->world = SelectionWorld::create();
    $this->uno = selectionOfferTeacher($this->world->teacher(base: 5, name: 'Docente Uno'));
    $this->dos = selectionOfferTeacher($this->world->teacher(base: 5, slotStartsAt: CarbonImmutable::now()->addMinutes(25), position: 2, name: 'Docente Dos'));
    $this->group = $this->world->group('A', [[1, '09:00', '10:00'], [3, '09:00', '10:00']]);
    $this->room = $this->world->room('A1');
});

/**
 * El docente de la cola con su puesto de docente, que le da «Mi espacio › Oferta».
 */
function selectionOfferTeacher(Teacher $teacher): Teacher
{
    RoleAssignment::factory()->for($teacher->user)->create(['role' => Role::Docente]);

    return $teacher;
}

function selectionDrawer(User $user): Testable
{
    return Livewire::actingAs($user)->test('staffing::components.selection-group-drawer', ['selectionId' => test()->world->selection->id]);
}

/**
 * Llama métodos de un componente por el endpoint de Livewire de verdad, para que corran los middleware persistentes
 * con la ruta de la página (EnsureAcademicLoadIsVisible). Devuelve la respuesta y el snapshot nuevo.
 *
 * @param  list<array{0: string, 1: list<mixed>}>  $calls
 * @return array{0: TestResponse, 1: ?string}
 */
function selectionLivewireCall(string $snapshot, array $calls): array
{
    $response = test()->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), ['components' => [[
        'snapshot' => $snapshot,
        'updates' => [],
        'calls' => array_map(fn (array $call): array => ['path' => '', 'method' => $call[0], 'params' => $call[1]], $calls),
    ]]]);

    return [$response, $response->json('components.0.snapshot')];
}

it('fuera de su turno el horario es de solo lectura', function () {
    Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')
        ->assertOk()
        ->assertSeeHtml('data-testid="selection-timetable"')
        ->assertSee('En turno: Docente Uno')
        ->assertSee('Solo consulta hasta tu turno')
        ->assertDontSeeHtml('data-testid="selection-finish"');

    selectionDrawer($this->dos->user)
        ->call('open', $this->group->id)
        ->assertSee('Solo consulta')
        ->assertDontSeeHtml('data-testid="selection-take"')
        ->set('roomId', $this->room->id)
        ->call('take')
        ->assertHasErrors(['group' => 'No es tu turno.']);

    expect($this->group->fresh()->teacher_id)->toBeNull()
        ->and(GroupTeacherAssignment::query()->count())->toBe(0);
});

it('en su turno toma un grupo desde el drawer', function () {
    Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')
        ->assertSee('Es tu turno')
        ->assertSeeHtml('data-testid="selection-finish"')
        ->assertSeeHtml('data-testid="selection-card-'.$this->group->id.'"');

    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->assertSee('Tomar en A1')
        ->call('take')
        ->assertHasNoErrors()
        ->assertDispatched('selection-changed')
        ->assertSet('show', false);

    expect($this->group->fresh()->teacher_id)->toBe($this->uno->id)
        ->and(GroupSession::query()->where('group_id', $this->group->id)->pluck('room_id')->unique()->all())->toBe([$this->room->id]);
});

it('EXP-06: el drawer dice con qué materia equivalente cuenta en su experiencia, y no la marca fuera de ella', function () {
    $equivalent = Subject::factory()->create(['code' => 'AEF-1031']);
    SubjectEquivalence::factory()->between($this->group->subject, $equivalent)->create();
    TeacherSubjectQualification::factory()->create(['teacher_id' => $this->uno->id, 'subject_id' => $equivalent->id]);

    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->assertSeeHtml('data-testid="selection-profile-via"')
        ->assertSee('por equivalencia con')
        ->assertSee('AEF-1031')
        ->assertDontSeeHtml('data-testid="selection-out-of-profile"');
});

it('SEL-01: si al guardar el salón una sesión lo rechaza, el error sale bajo «Salón» del drawer y no se toma', function () {
    InterdepartmentalAgreement::factory()->create([
        'term_id' => $this->group->term_id, 'campus_id' => $this->group->campus_id, 'modality_id' => $this->group->modality_id,
        'room_id' => $this->room->id, 'day' => 1, 'starts_at' => '09:00', 'ends_at' => '10:00',
    ]);

    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->assertSee('Tomar en A1')
        ->call('take')
        ->assertHasErrors(['room'])
        ->assertHasNoErrors(['session', 'room_id'])
        ->assertSet('show', true)
        ->assertSeeHtml('role="alert">El salón A1 ya está pedido para otro grupo');

    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('en su turno suelta un grupo que tomó', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');

    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->assertSeeHtml('data-testid="selection-release"')
        ->call('release')
        ->assertHasNoErrors()
        ->assertDispatched('selection-changed');

    expect($this->group->fresh()->teacher_id)->toBeNull()
        ->and(GroupSession::query()->where('group_id', $this->group->id)->whereNotNull('room_id')->count())->toBe(0);
});

it('el cajón del docente dice «Eliminar selección» y ya no habla de soltar', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)
        ->assertSee('Queda a tu nombre; puedes eliminar esta selección mientras dure tu turno.')
        ->call('take');

    selectionDrawer($this->uno->user)->call('open', $this->group->id)
        ->assertSee('Eliminar selección')
        ->assertSee('Puedes eliminar esta selección mientras dure tu turno.')
        ->assertDontSee('Soltar grupo')
        ->assertDontSee('soltar');
});

it('elige el salón con el evento room-picked del mapa, por su map_key', function () {
    $this->world->room('A2')->update(['map_key' => 'edificio-a-a2']);

    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->set('roomTab', 'mapa')
        ->call('chooseRoomByMapKey', 'edificio-a-a2')
        ->assertSee('Tomar en A2')
        ->call('chooseRoomByMapKey', 'no-existe')
        ->assertSee('Tomar en A2');
});

it('Review Focus 5: al recargar a mitad del turno conserva lo tomado y la hora de fin', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');
    $endsAt = $this->world->entryOf($this->uno)->slot_ends_at;

    $this->travel(10)->minutes();

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer');
    $countdown = domOf($page->html())->querySelector('[data-testid="selection-countdown"]');
    $card = domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]');

    expect($countdown->getAttribute('data-ends-at'))->toBe($endsAt->toIso8601String())
        ->and(trim($countdown->textContent))->toBe('15:00')
        ->and(preg_replace('/\s+/u', ' ', $card->textContent))->toContain('Tu grupo')->toContain('A1');
});

/**
 * El trazo del icono de Heroicons `$name` tal como lo pinta `x-icon`: dice qué icono lleva una píldora sin marcarlo en
 * el HTML.
 */
function selectionIconPath(string $name): string
{
    preg_match('/\sd="([^"]+)"/', Blade::render('<x-icon name="'.$name.'" />'), $path);

    return $path[1];
}

it('LV-01: en su horario de selección el docente distingue su grupo, el de otro docente, el libre y el que se empalma', function () {
    // El de otro docente también se empalma con el suyo y dura más de su hora: sigue siendo «de otro docente» y pinta su hora.
    $theirs = $this->world->group('T', [[1, '09:00', '10:30']], attributes: ['teacher_id' => $this->dos->id]);
    $clash = $this->world->group('C', [[1, '09:00', '10:00']]);
    $free = $this->world->group('X', [[4, '12:00', '13:00']]);
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    $dom = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->set('picks', 'todos'));
    $card = fn ($group) => $dom->querySelector('[data-testid="selection-card-'.$group->id.'"]');
    $pill = fn ($group, string $selector): array => [textOf($card($group)->querySelector($selector)), $card($group)->querySelector($selector.' path')?->getAttribute('d')];

    expect(array_map(fn ($group) => $card($group)->getAttribute('data-state'), [$this->group, $theirs, $clash, $free]))->toBe(['mine', 'taken', 'clash', 'free'])
        ->and($pill($this->group, '[data-assigned-mark="mine"]'))->toBe(['Tu grupo', selectionIconPath('o-check-circle')])
        ->and($pill($theirs, '[data-testid="selection-taken"]'))->toBe(['Asignada', selectionIconPath('o-lock-closed')])
        ->and($pill($clash, '[data-conflict]'))->toBe(['Se empalma con tu '.$this->group->subject->code.' A', selectionIconPath('o-x-circle')])
        ->and($pill($free, '[data-testid="selection-free"]'))->toBe(['Libre', selectionIconPath('o-plus-circle')])
        // No solo por el tono: el suyo con filete de 2 px y riel, el de otro en azul, el que se empalma rayado y punteado, el libre liso.
        ->and($card($this->group)->getAttribute('class'))->toContain('border-2')->toContain('border-s-8')->toContain('bg-assigned-border/30')
        ->and($card($theirs)->getAttribute('class'))->toContain('bg-info/45')->not->toContain('assigned')->not->toContain('border-dashed')
        ->and($card($clash)->getAttribute('class'))->toContain('border-dashed')->toContain('repeating-linear-gradient')
        ->and($card($free)->getAttribute('class'))->toContain('bg-base-200')->not->toContain('assigned')->not->toContain('bg-info')->not->toContain('border-dashed')
        // Sobre el azul la hora y el «para» no van en `neutral` (2.8:1).
        ->and(textOf($card($theirs)))->toContain('10:30')
        ->and($card($theirs)->querySelector('.text-neutral'))->toBeNull()
        ->and(implode(' ', array_map(fn ($group) => textOf($card($group)), [$this->group, $theirs, $clash, $free])))->not->toContain('Choca')->not->toContain('Tú');
});

it('SEL-05: el grupo de otro docente no dice de quién es', function () {
    $theirs = $this->world->group('T', [[2, '11:00', '12:00']], attributes: ['teacher_id' => $this->dos->id]);

    $dom = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->set('picks', 'todos'));
    $card = $dom->querySelector('[data-testid="selection-card-'.$theirs->id.'"]');

    expect(textOf($card))->toContain('Asignada')
        ->and($dom->saveHtml($card))->not->toContain('Docente Dos')->not->toContain($this->dos->id);
});

it('la señalética de colores sale para el docente y no para la jefatura', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $legend = fn (User $user) => domOf(Livewire::actingAs($user)->test('staffing::pages.offer'))->querySelector('[data-testid="selection-timetable"] [data-testid="selection-legend"]');

    expect(textOf($legend($this->uno->user)->querySelector('p')))->toBe('Significado de los colores')
        ->and(array_map(textOf(...), iterator_to_array($legend($this->uno->user)->querySelectorAll('li'))))->toBe(['Tu grupo', 'Asignada', 'Libre', 'Se empalma con tu horario'])
        ->and($legend($this->uno->user)->getAttribute('class'))->not->toContain('sticky')
        ->and($legend($jefe))->toBeNull();
});

it('la jefatura sigue viendo los grupos asignados en lila (LV-01)', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();
    $otherCampus = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id, 'campus_id' => Campus::factory()->create()->id])->create();

    $card = domOf(Livewire::actingAs($otherCampus)->test('staffing::pages.offer'))->querySelector('[data-testid="selection-card-'.$this->group->id.'"]');

    expect($card->getAttribute('class'))->toContain('bg-assigned '.AssignedSurface::BORDER.' text-assigned-content')->not->toContain('bg-info')
        ->and(textOf($card->querySelector('[data-assigned-mark="taken"]')))->toBe('Asignado')
        ->and($card->hasAttribute('data-state'))->toBeFalse();
});

it('bajo «Mis grupos de …», una hora sin grupo propio dice «No tienes grupo a esta hora»', function () {
    $this->world->group('X', [[2, '11:00', '12:00']]);
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'mios');
    $row = fn (string $hour): string => textOf(domOf($page->html())->querySelector('[data-testid="selection-strip-'.$hour.'"]'));

    expect($row('11'))->toContain('No tienes grupo a esta hora')
        ->and($row('12'))->toContain('Sin grupos a esta hora');

    $page->set('search', 'zzz');

    expect($row('11'))->toContain('Ninguno con el filtro');
});

it('LV-01: en su horario el docente ve su grupo en lila fuerte con el riel y «Tu grupo», el de otro docente en azul con «Asignada», y el libre liso', function () {
    $free = $this->world->group('X', [[2, '11:00', '12:00']]);
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');

    $mine = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]');
    $page = domOf(Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->set('picks', 'todos')->html());
    $theirs = $page->querySelector('[data-testid="selection-card-'.$this->group->id.'"]');
    $freeCard = $page->querySelector('[data-testid="selection-card-'.$free->id.'"]');

    expect($mine->getAttribute('class'))->toContain('bg-assigned-border/30')->toContain('border-assigned-border')->toContain('border-s-8')
        ->and($mine->querySelector('[data-assigned-mark="mine"]')?->textContent)->toContain('Tu grupo')
        ->and($theirs->getAttribute('class'))->toContain('bg-info/45')->not->toContain('assigned')
        ->and($theirs->querySelector('[data-assigned-mark="taken"]')?->textContent)->toContain('Asignada')
        ->and(preg_replace('/\s+/u', ' ', $theirs->textContent))->not->toContain('Tu grupo')
        ->and($freeCard->getAttribute('class'))->not->toContain('assigned')->not->toContain('bg-info')->not->toContain('border-dashed')
        ->and($page->querySelector('[data-testid="selection-strip-09"]'))->not->toBeNull();
});

it('LV-01 y SEL-16: el grupo de quien trae elección previa dice «Elección previa» con el candado, sin el nombre (SEL-05)', function () {
    $previo = $this->world->teacher(name: 'Docente Previo', entry: ['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'position' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]);
    $prior = $this->world->group('P', [[4, '12:00', '13:00']], attributes: ['teacher_id' => $previo->id]);

    $page = Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->set('picks', 'todos');
    $card = domOf($page->html())->querySelector('[data-testid="selection-card-'.$prior->id.'"]');

    expect($card->getAttribute('data-state'))->toBe('taken')
        ->and($card->getAttribute('class'))->toContain('bg-info/45')
        ->and($card->querySelector('[data-assigned-mark="prior"] path')?->getAttribute('d'))->toBe(selectionIconPath('o-lock-closed'))
        ->and($card->querySelector('[data-assigned-mark="prior"]')?->getAttribute('data-testid'))->toBe('selection-taken')
        ->and(preg_replace('/\s+/u', ' ', $card->textContent))->toContain('Elección previa')->not->toContain('Docente Previo');

    selectionDrawer($this->dos->user)->call('open', $prior->id)
        ->assertSee('Su docente lo trae por elección previa')
        ->assertDontSee('Docente Previo');
});

it('LV-01: en el cajón, el docente de la cola ve el grupo de otro docente como en su ficha, en azul y sin el nombre, y el suyo con «Tu grupo»', function () {
    $theirs = $this->world->group('T', [[2, '11:00', '12:00']], attributes: ['teacher_id' => $this->dos->id]);
    GroupSession::query()->where('group_id', $theirs->id)->update(['room_id' => $this->room->id]);
    $previo = $this->world->teacher(name: 'Docente Previo', entry: ['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'position' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]);
    $prior = $this->world->group('P', [[4, '12:00', '13:00']], attributes: ['teacher_id' => $previo->id]);
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    $panel = fn ($group, string $box) => domOf(selectionDrawer($this->uno->user)->call('open', $group->id)->html())->querySelector('[data-testid="'.$box.'"]');

    expect($panel($theirs, 'selection-owner')->getAttribute('class'))->toContain('bg-info/45')->not->toContain('bg-assigned')
        ->and(textOf($panel($theirs, 'selection-owner')))->toStartWith('Asignada Este grupo ya fue asignado')->toContain('A1')->not->toContain('Docente Dos')
        // Sobre el azul, «salón» no va en `neutral` (2.8:1).
        ->and($panel($theirs, 'selection-owner')->querySelector('.text-neutral'))->toBeNull()
        ->and($panel($theirs, 'selection-owner')->querySelector('[data-testid="selection-taken"]')->getAttribute('class'))->toContain('text-info')
        ->and(textOf($panel($prior, 'selection-owner')))->toBe('Elección previa Su docente lo trae por elección previa')
        ->and($panel($this->group, 'selection-mine')->getAttribute('class'))->toContain('bg-assigned-border/30')->toContain('border-s-8')
        ->and(textOf($panel($this->group, 'selection-mine')->querySelector('[data-assigned-mark="mine"]')))->toBe('Tu grupo');
});

it('LV-01: la jefatura ve en el cajón el grupo tomado en lila y quién lo tiene, como siempre', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    $owner = domOf(selectionDrawer($jefe)->call('open', $this->group->id)->html())->querySelector('[data-testid="selection-owner"]');

    expect($owner->getAttribute('class'))->toContain(AssignedSurface::SURFACE)->toContain(AssignedSurface::BORDER)->not->toContain('bg-info')
        ->and(textOf($owner->querySelector('[data-entity="teacher"]')))->toBe('Docente Uno')
        ->and(textOf($owner->querySelector('.text-neutral')))->toBe('salón');
});

/**
 * El chip elegido del filtro «Grupos» (`aria-pressed`) y los que hay, en orden.
 *
 * @return array{pressed: list<string>, chips: list<string>}
 */
function selectionPicks(Testable $page): array
{
    $chips = iterator_to_array(domOf($page->html())->querySelectorAll('[data-testid="selection-picks"] button'));

    return [
        'pressed' => array_values(array_map(textOf(...), array_filter($chips, fn ($chip) => $chip->getAttribute('aria-pressed') === 'true'))),
        'chips' => array_map(fn ($chip) => $chip->getAttribute('data-testid'), $chips),
    ];
}

it('sin grupos todavía, el docente abre en «Todos los grupos»', function () {
    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'todos');

    expect(selectionPicks($page))->toBe([
        'pressed' => ['Todos los grupos 1'],
        'chips' => ['selection-picks-mios', 'selection-picks-libres', 'selection-picks-todos'],
    ])->and(domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]'))->not->toBeNull();
});

it('con al menos un grupo, el docente abre en «Mis grupos de …» y solo ve los suyos', function () {
    $theirs = $this->world->group('T', [[2, '11:00', '12:00']], attributes: ['teacher_id' => $this->dos->id]);
    $free = $this->world->group('X', [[4, '12:00', '13:00']]);
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'mios');
    $dom = domOf($page->html());

    expect(selectionPicks($page)['pressed'])->toBe(['Mis grupos de '.$this->world->term->name.' 1'])
        ->and($dom->querySelector('[data-testid="selection-card-'.$this->group->id.'"]'))->not->toBeNull()
        ->and($dom->querySelector('[data-testid="selection-card-'.$theirs->id.'"]'))->toBeNull()
        ->and($dom->querySelector('[data-testid="selection-card-'.$free->id.'"]'))->toBeNull();
});

it('la jefatura abre en «Todos los grupos» y no tiene «Mis grupos de …»', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    $page = Livewire::actingAs($jefe)->test('staffing::pages.offer')->assertSet('picks', 'todos')->assertDontSee('Mis grupos de');

    expect(selectionPicks($page))->toBe([
        'pressed' => ['Todos los grupos 1'],
        'chips' => ['selection-picks-libres', 'selection-picks-todos'],
    ])->and(domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]'))->not->toBeNull();
});

it('?grupos= gana sobre el filtro por omisión', function () {
    $mine = $this->world->group('T', [[2, '11:00', '12:00']], attributes: ['teacher_id' => $this->uno->id]);

    $page = Livewire::withQueryParams(['grupos' => 'libres'])->actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'libres');

    expect(selectionPicks($page)['pressed'])->toBe(['Grupos libres 1'])
        ->and(domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]'))->not->toBeNull()
        ->and(domOf($page->html())->querySelector('[data-testid="selection-card-'.$mine->id.'"]'))->toBeNull();

    Livewire::withQueryParams(['grupos' => 'todos'])->actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'todos');
});

it('tomar el primer grupo no cambia el filtro y su ficha sigue a la vista, ya como suya', function () {
    $other = $this->world->group('X', [[2, '11:00', '12:00']]);
    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'todos');

    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    $page->dispatch('selection-changed')->assertSet('picks', 'todos');
    $page->call('$refresh')->assertSet('picks', 'todos');
    $taken = domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]');

    expect($this->group->fresh()->teacher_id)->toBe($this->uno->id)
        ->and(selectionPicks($page)['pressed'])->toBe(['Todos los grupos 2'])
        ->and($taken?->querySelector('[data-assigned-mark="mine"]'))->not->toBeNull()
        ->and(domOf($page->html())->querySelector('[data-testid="selection-card-'.$other->id.'"]'))->not->toBeNull();
});

it('un ?grupos=mios de una pestaña vieja, sin grupos suyos en el horario, abre en «Todos los grupos»; con grupos, en los suyos', function () {
    Livewire::withQueryParams(['grupos' => 'mios'])->actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'todos');

    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    Livewire::withQueryParams(['grupos' => 'mios'])->actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'mios');
});

it('quien suelta su último grupo estando en «Mis grupos de …» se queda ahí', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();
    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'mios');

    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('release')->assertHasNoErrors();

    $page->dispatch('selection-changed')->assertSet('picks', 'mios');
    $page->call('$refresh')->assertSet('picks', 'mios');

    expect($this->group->fresh()->teacher_id)->toBeNull()
        ->and(selectionPicks($page)['pressed'])->toBe(['Mis grupos de '.$this->world->term->name.' 0']);
});

it('un valor de ?grupos= que no existe sigue la regla por omisión', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take')->assertHasNoErrors();

    Livewire::withQueryParams(['grupos' => 'nada'])->actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'mios');
    Livewire::withQueryParams(['grupos' => 'nada'])->actingAs($this->dos->user)->test('staffing::pages.offer')->assertSet('picks', 'todos');
});

it('la jefatura con ?grupos=mios abre en «Todos los grupos»', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    $page = Livewire::withQueryParams(['grupos' => 'mios'])->actingAs($jefe)->test('staffing::pages.offer')->assertSet('picks', 'todos');

    expect(selectionPicks($page)['pressed'])->toBe(['Todos los grupos 1']);
});

it('quien solo tiene un grupo sin horario abre en «Todos los grupos», no en un horario vacío', function () {
    $this->world->group('S', [], attributes: ['teacher_id' => $this->uno->id]);

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSet('picks', 'todos');

    expect(textOf(domOf($page->html())->querySelector('[data-testid="selection-meter"]')))->toContain('5 h de 5 h')
        ->and(domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"]'))->not->toBeNull();
});

it('el encabezado dice departamento, modalidad y periodo con su rótulo', function () {
    $meta = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="selection-meta"]');
    $department = $this->world->department;

    expect($meta->tagName)->toBe('DL')
        ->and(array_map(textOf(...), iterator_to_array($meta->querySelectorAll('dt'))))->toBe(['Departamento', 'Modalidad', 'Periodo'])
        ->and(array_map(textOf(...), iterator_to_array($meta->querySelectorAll('dd'))))->toBe([
            $department->code.' '.$department->name,
            $this->world->selection->modality->name,
            $this->world->term->name,
        ])
        ->and(textOf($meta))->not->toContain('·')->not->toContain('grupos')->not->toContain('libre');
});

it('en su turno, «Terminar mi carga» es el único botón sólido de la franja', function () {
    $until = $this->world->entryOf($this->uno)->slot_ends_at->setTimezone(config('app.timezone'))->format('G:i');
    $bar = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="selection-turn-bar"]');
    $solid = array_filter(iterator_to_array($bar->querySelectorAll('.btn')), fn ($button) => preg_match('/\bbtn-(ghost|outline|link)\b/', $button->getAttribute('class')) === 0);

    expect(array_values(array_map(fn ($button) => $button->getAttribute('data-testid'), $solid)))->toBe(['selection-finish'])
        ->and($bar->querySelector('[data-testid="selection-order-open"]'))->not->toBeNull()
        ->and(textOf($bar))->toContain('Es tu turno')->toContain('Tu turno termina a las '.$until)->not->toContain('·');
});

it('el medidor dice las horas frente a grupo con su margen', function () {
    $meter = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="selection-meter"]');

    // En celular el rótulo no se pinta y la cifra lleva delante «Llevas»: «Llevas 0 h de 5 h, con margen de 3 a 7».
    expect(textOf($meter))->toBe('Tus horas frente a grupo Llevas 0 h de 5 h, con margen de 3 a 7 Te faltan de 3 a 7 h')
        ->and($meter->querySelector('p')->getAttribute('class'))->toContain('max-md:hidden')
        ->and(textOf($meter->querySelector('.md\\:hidden')))->toBe('Llevas');
});

it('SEL-31: el medidor pide sus horas frente a grupo sin las de otra modalidad u otro departamento, sin desglose', function () {
    TeacherExternalLoad::factory()->for($this->uno)->create(['term_id' => $this->world->term->id, 'source' => 'Ciencias Básicas', 'hours' => 2]);

    $meter = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="selection-meter"]');

    expect(textOf($meter))->toBe('Tus horas frente a grupo Llevas 0 h de 3 h, con margen de 1 a 5 Te faltan de 1 a 5 h');
});

it('PL-03: con plaza administrativa el medidor sigue diciendo sus horas contra el tope de 42 h, sin banda', function () {
    TeacherPosition::query()->where('teacher_id', $this->uno->id)->delete();
    TeacherPosition::factory()->for($this->uno)->create(['kind' => PositionKind::Apoyo, 'base_hours' => 36, 'category' => 'IA08']);

    $meter = domOf(Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->html())->querySelector('[data-testid="selection-meter"]');

    expect(textOf($meter))->toBe('Llevas 0 h, plaza administrativa: 36 h 36 de 42 h')
        ->and(textOf($meter->querySelector('[data-testid="selection-meter-administrative"]')))->toBe('36 de 42 h');
});

it('el drawer pone el horario en su renglón y debajo «Semestre N»', function () {
    $group = $this->world->group('B', [[1, '09:00', '10:00'], [2, '11:00', '13:00']], attributes: ['semester' => 2]);

    $sub = domOf(selectionDrawer($this->uno->user)->call('open', $group->id)->html())->querySelector('[data-testid="selection-group-panel"] header p');

    expect(textOf($sub->querySelector('span.block')))->not->toBe('')->not->toContain('emestre')
        ->and(textOf($sub))->toEndWith('Semestre 2')->not->toContain(', semestre');
});

it('PL-03: el drawer de quien pasaría el tope de 42 h lo dice en otra frase', function () {
    TeacherPosition::query()->where('teacher_id', $this->uno->id)->delete();
    TeacherPosition::factory()->for($this->uno)->create(['kind' => PositionKind::Apoyo, 'base_hours' => 36, 'category' => 'IA08']);
    $over = $this->world->group('B', [[2, '09:00', '10:00']], theory: 8, practice: 0);

    $after = domOf(selectionDrawer($this->uno->user)->call('open', $over->id)->html())->querySelector('[data-testid="selection-after"]');

    expect(textOf($after))->toBe('Con este grupo llevarías 8 h, y 36 h de plaza administrativa (44 de 42 h). Pasas el tope: no puedes tomarlo');
});

it('LV-02: en el drawer el salón enlaza al mapa, el jefe ve al docente como ficha y nada se resuelve uno por uno', function () {
    $this->room->building->update(['map_key' => 'edificio-a']);
    $this->room->update(['map_key' => 'a1']);
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    $html = selectionDrawer($jefe)->call('open', $this->group->id)->html();
    $owner = domOf($html)->querySelector('[data-testid="selection-owner"]');

    expect($owner->querySelector('[data-entity="teacher"]')?->textContent)->toContain('Docente Uno')
        ->and($owner->querySelector('a[data-entity="room"]')?->getAttribute('href'))->toBe(route('home', ['lugar' => 's:a1']))
        ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
});

it('LV-02: en el orden de selección cada docente es su ficha y quien no puede abrirla lo ve como texto', function () {
    $page = Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->set('showOrder', true);
    $row = domOf($page->html())->querySelector('[data-testid="order-row-1"]');

    expect($row->querySelector('[data-entity="teacher"]')?->textContent)->toContain('Docente Uno')
        ->and($row->querySelector('a[data-entity="teacher"]'))->toBeNull()
        ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
});

it('con más de una hora de turno, la cuenta regresiva lleva las horas', function () {
    $this->freezeTime();
    $this->world->entryOf($this->uno)->update(['slot_ends_at' => now()->addHours(19)->addMinutes(50)]);

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer');
    $countdown = domOf($page->html())->querySelector('[data-testid="selection-countdown"]');

    expect(trim($countdown->textContent))->toBe('19:50:00');
});

it('SEL-26: con el parámetro encendido todos ven el desglose de criterios del orden', function () {
    selectionOrderShowsPeers(true);
    $this->world->entryOf($this->uno)->update(['auto_eval' => false, 'failed_criteria' => 1, 'tier' => 1]);

    $page = Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')
        ->set('showOrder', true)
        ->assertSeeHtml('data-testid="selection-order"');
    $row = domOf($page->html())->querySelector('[data-testid="order-row-1"]');

    expect(preg_replace('/\s+/u', ' ', $row->textContent))
        ->toContain('Docente Uno')
        ->toContain('Autoevaluación: no cumple')
        ->toContain('Cumplimiento de asignación previa: cumple')
        ->toContain('TC → ¾');
});

function selectionOrderShowsPeers(bool $on): void
{
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(SelectionOrderPeersVisibility::SETTING), $on);
}

/**
 * El orden como lo recibe quien mira, por el mismo Actor que usan las pantallas.
 *
 * @return list<array<string, mixed>>
 */
function orderSeenBy(User $user): array
{
    return app(SelectionOrderQuery::class)->forSelection(test()->world->selection, app(Actor::class)->forUser($user));
}

it('SEL-26: con el parámetro apagado el docente no recibe los campos de otro y sí los suyos', function () {
    $this->world->entryOf($this->uno)->update(['auto_eval' => false, 'failed_criteria' => 1, 'tier' => 1, 'seniority_years' => 12]);
    $rows = orderSeenBy($this->dos->user);
    $other = collect($rows)->firstWhere('teacher_id', $this->uno->id);
    $mine = collect($rows)->firstWhere('teacher_id', $this->dos->id);

    expect($other)->toMatchArray(['name' => 'Docente Uno', 'position' => 1, 'criteria' => null, 'seniority' => null, 'tier_label' => null, 'plaza_tier_label' => null, 'hours' => null, 'confirmation' => null, 'detail' => false])
        ->and($other['slot'])->not->toBeNull()
        ->and($mine['criteria'])->toBeArray()
        ->and($mine['detail'])->toBeTrue();
});

it('SEL-26: con el parámetro apagado el docente no ve las horas ni la confirmación de otro con elección previa', function () {
    $prior = selectionOfferTeacher($this->world->teacher(base: 5, name: 'Docente Previo', entry: ['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'position' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]));
    $this->world->entryOf($prior)->update(['out_of_band_acknowledged_at' => now()]);

    $other = collect(orderSeenBy($this->dos->user))->firstWhere('teacher_id', $prior->id);

    expect($other['prior'])->toBeTrue()
        ->and($other['hours'])->toBeNull()
        ->and($other['confirmation'])->toBeNull();
});

it('SEL-26: la jefatura ve todo del orden aunque el parámetro esté apagado', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $row = collect(orderSeenBy($jefe))->firstWhere('teacher_id', $this->uno->id);

    expect($row['criteria'])->toBeArray()->and($row['detail'])->toBeTrue();
});

it('SEL-26: con el parámetro encendido el docente recibe el detalle de los demás', function () {
    selectionOrderShowsPeers(true);
    $row = collect(orderSeenBy($this->dos->user))->firstWhere('teacher_id', $this->uno->id);

    expect($row['criteria'])->toBeArray()->and($row['detail'])->toBeTrue();
});

it('SEL-26: la pantalla del orden no pinta criterios ni escalones de los compañeros y no deja etiquetas vacías', function () {
    $this->world->entryOf($this->uno)->update(['auto_eval' => false, 'failed_criteria' => 1, 'tier' => 1]);

    $page = Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')
        ->set('showOrder', true)
        ->assertSee('Docente Uno')
        ->assertDontSee('Al final · no cumplen todos los criterios');
    $dom = domOf($page->html());
    $other = preg_replace('/\s+/u', ' ', $dom->querySelector('[data-testid="order-row-1"]')->textContent);
    $mine = preg_replace('/\s+/u', ' ', $dom->querySelector('[data-testid="order-row-2"]')->textContent);

    expect($other)->toContain('Docente Uno')->not->toContain('Autoevaluación')->not->toContain('TC')->not->toContain(' años')
        ->and($mine)->toContain('Autoevaluación');
});

it('SEL-26: el orden siempre pide a quien mira; no hay un valor por omisión que entregue todo', function () {
    $viewer = collect((new ReflectionMethod(SelectionOrderQuery::class, 'forSelection'))->getParameters())->firstWhere('name', 'viewer');

    expect($viewer->isOptional())->toBeFalse()
        ->and($viewer->allowsNull())->toBeFalse();
});

it('SEL-26: «Asignar a…» del drawer del grupo enseña del orden lo mismo que «Oferta» al docente de la cola que asigna los grupos de otro departamento', function () {
    $other = Department::factory()->create();
    $otherLoad = AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create([
        'term_id' => $this->world->term->id, 'modality_id' => $this->world->selection->modality_id, 'department_id' => $other->id,
    ]);
    $this->world->selection->loads()->attach($otherLoad->id);
    $group = $this->world->group('B', attributes: ['department_id' => $other->id, 'subject_id' => Subject::factory()->create(['department_id' => $other->id])->id]);
    RoleAssignment::factory()->for($this->dos->user)->create(['role' => Role::JefeDepartamento, 'org_unit_id' => $other->id]);

    $candidates = selectionDrawer($this->dos->user)->call('open', $group->id)->assertSet('mode', 'assign')->viewData('candidates');
    $seen = collect(orderSeenBy($this->dos->user))->firstWhere('teacher_id', $this->uno->id);

    expect(collect($candidates)->firstWhere('teacher_id', $this->uno->id)['tier_label'])->toBe($seen['tier_label'])->toBeNull()
        ->and($seen['detail'])->toBeFalse();
});

it('SEL-26: con el orden fijo el docente tampoco recibe el detalle de los demás', function () {
    $this->world->selection->update(['order_mode' => SelectionOrderMode::Fixed]);
    $prior = selectionOfferTeacher($this->world->teacher(base: 5, name: 'Docente Previo', entry: ['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'position' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]));

    $rows = orderSeenBy($this->dos->user);
    $other = collect($rows)->firstWhere('teacher_id', $prior->id);

    expect($other['hours'])->toBeNull()->and($other['detail'])->toBeFalse()
        ->and(collect($rows)->firstWhere('teacher_id', $this->uno->id)['seniority'])->toBeNull();
});

it('SEL-07: el drawer del orden agrupa y marca a quien tiene puesto administrativo', function () {
    selectionOrderShowsPeers(true);
    $this->world->entryOf($this->dos)->update(['administrative_post' => 'Jefe de departamento académico', 'position' => 1]);
    $this->world->entryOf($this->uno)->update(['position' => 2]);

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')
        ->set('showOrder', true)
        ->assertSee('Puesto administrativo · eligen primero')
        ->assertSeeHtml('data-testid="order-admin-post"');
    $row = domOf($page->html())->querySelector('[data-testid="order-row-1"]');

    expect(preg_replace('/\s+/u', ' ', $row->textContent))->toContain('Docente Dos')->toContain('Puesto administrativo')->toContain('Jefe de departamento académico');
});

it('SEL-06: el drawer del orden pone aparte, al final, a quien falla un criterio', function () {
    selectionOrderShowsPeers(true);
    $this->world->entryOf($this->dos)->update(['position' => 1]);
    $this->world->entryOf($this->uno)->update(['auto_eval' => false, 'failed_criteria' => 1, 'tier' => 1, 'position' => 2, 'administrative_post' => 'Jefe de departamento académico']);

    Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')
        ->set('showOrder', true)
        ->assertDontSee('Puesto administrativo · eligen primero')
        ->assertSee('Al final · no cumplen todos los criterios')
        ->assertSeeInOrder(['Docente Dos', 'no cumplen todos los criterios', 'Docente Uno']);
});

it('un docente de otro departamento no ve el horario de selección', function () {
    $other = Teacher::factory()->create(['name' => 'Docente Ajeno', 'user_id' => User::factory()->create()->id]);
    TeacherDepartment::factory()->create(['teacher_id' => $other->id, 'department_id' => Department::factory()->create()->id]);
    selectionOfferTeacher($other);

    Livewire::actingAs($other->user)->test('staffing::pages.offer')
        ->assertOk()
        ->assertDontSeeHtml('data-testid="selection-timetable"')
        ->assertDontSee('Orden de selección');

    selectionDrawer($other->user)->assertForbidden();
});

it('después de terminar su carga ya no toma grupos aunque siga su media hora', function () {
    $this->world->entryOf($this->uno)->update(['status' => SelectionEntryStatus::Done, 'closed_at' => now()]);

    Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')
        ->assertSee('Terminaste tu carga')
        ->assertDontSeeHtml('data-testid="selection-finish"');

    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->assertDontSeeHtml('data-testid="selection-take"')
        ->call('take')
        ->assertHasErrors('group');

    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('terminar mi carga fuera del margen pide la casilla y avisa del grupo sin salón', function () {
    $this->world->entryOf($this->uno)->update(['base_hours' => 2]);
    TeacherPosition::query()->where('teacher_id', $this->uno->id)->delete(); // sin plazas en Nexus la banda sale del CSV (PL-01)
    $lab = $this->world->group('L', [[2, '09:00', '10:00']], space: RequiredSpace::Laboratorio);
    selectionDrawer($this->uno->user)->call('open', $lab->id)->call('take')->assertHasNoErrors();

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')
        ->set('showFinish', true)
        ->assertSee('Este grupo queda sin salón; lo asigna la jefatura')
        ->assertSee('h extra quedan a consideración de tu jefe de departamento como honorarios')
        ->call('finish')
        ->assertHasErrors('acknowledged');

    expect($this->world->entryOf($this->uno)->status)->toBe(SelectionEntryStatus::Waiting);

    $page->set('acknowledged', true)->call('finish')->assertHasNoErrors()->assertSet('showFinish', false);

    expect($this->world->entryOf($this->uno)->fresh()->status)->toBe(SelectionEntryStatus::Done);
});

it('A2, SEL-05: al terminar fuera de la banda un docente de carrera lee «requiere oficio de conformidad», no «honorarios»', function () {
    TeacherPosition::query()->where('teacher_id', $this->uno->id)->delete();
    TeacherPosition::factory()->for($this->uno)->medioTiempo()->create(); // 12 h frente a grupo, banda de 10 a 14
    $long = $this->world->group('L', [[2, '09:00', '10:00']], theory: 17, practice: 0);
    selectionDrawer($this->uno->user)->call('open', $long->id)->call('take')->assertHasNoErrors();

    Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')
        ->set('showFinish', true)
        ->assertSee('Pasas tu banda por 3 h: requiere oficio de conformidad')
        ->assertDontSee('como honorarios');
});

it('el jefe asigna a mano fuera de turno', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    Livewire::actingAs($jefe)->test('staffing::pages.offer')
        ->assertOk()
        ->assertSee('Asignas cualquier grupo, a cualquier hora.')
        ->assertSee('Asignar a…')
        ->assertDontSeeHtml('data-testid="selection-finish"');

    selectionDrawer($jefe)
        ->call('open', $this->group->id)
        ->assertSet('mode', 'assign')
        ->assertSee('Docente Dos')
        ->set('teacherId', $this->dos->id)
        ->set('roomId', $this->room->id)
        ->call('assign')
        ->assertHasNoErrors()
        ->assertDispatched('selection-changed');

    expect($this->group->fresh()->teacher_id)->toBe($this->dos->id)
        ->and(GroupTeacherAssignment::query()->current()->where('group_id', $this->group->id)->sole())
        ->assigned_by->toBe($jefe->id)
        ->reason->toBe(AssignTeacher::SELECTION_REASON)
        ->and(GroupSession::query()->where('group_id', $this->group->id)->pluck('room_id')->unique()->all())->toBe([$this->room->id]);
});

it('el docente no asigna a otro con el drawer de la jefatura', function () {
    selectionDrawer($this->uno->user)
        ->call('open', $this->group->id)
        ->set('teacherId', $this->dos->id)
        ->call('assign')
        ->assertForbidden();

    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('el jefe de otro departamento no ve la selección ni asigna en ella', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();

    Livewire::actingAs($jefe)->test('staffing::pages.offer')->assertForbidden();
    selectionDrawer($jefe)->assertForbidden();

    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('MN-05: con la carga académica oculta, el docente en su turno ve el horario y toma un grupo', function () {
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(AcademicLoadVisibility::SETTING), false);
    expect(app(AcademicLoadVisibility::class)->isHidden())->toBeTrue();

    $page = $this->actingAs($this->uno->user)->get(route('staffing.offer'))->assertOk()->assertSee('Es tu turno');
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);
    $snapshot = collect($matches[1])->map(fn (string $encoded): string => html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5))
        ->first(fn (string $snapshot): bool => (json_decode($snapshot, true)['memo']['name'] ?? null) === 'staffing::components.selection-group-drawer');

    [$opened, $snapshot] = selectionLivewireCall($snapshot, [['open', [$this->group->id]]]);
    $opened->assertOk();
    [$taken] = selectionLivewireCall($snapshot, [['take', []]]);
    $taken->assertOk();

    expect($this->group->fresh()->teacher_id)->toBe($this->uno->id);

    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->actingAs($jefe)->get(route('staffing.offer'))->assertOk()->assertSee('Asignas cualquier grupo, a cualquier hora.');
});

it('§6.14: el jefe le pone a un grupo tomado sin salón un salón que no es elegible, y solo cambia el salón', function () {
    $lab = $this->world->group('L', [[2, '09:00', '10:00']], space: RequiredSpace::Laboratorio);
    selectionDrawer($this->uno->user)->call('open', $lab->id)->call('take')->assertHasNoErrors();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    selectionDrawer($jefe)
        ->call('open', $lab->id)
        ->assertSet('teacherId', $this->uno->id)
        ->assertSee('Recomendado')
        ->assertSeeHtml('value="'.$this->room->id.'"')
        ->set('roomId', $this->room->id)
        ->assertSee('Solo cambia el salón')
        ->call('assign')
        ->assertHasNoErrors()
        ->assertDispatched('selection-changed');

    expect($lab->fresh()->teacher_id)->toBe($this->uno->id)
        ->and(GroupSession::query()->where('group_id', $lab->id)->pluck('room_id')->unique()->all())->toBe([$this->room->id])
        ->and(GroupTeacherAssignment::query()->where('group_id', $lab->id)->count())->toBe(1);
});

it('HC-02: el jefe no le pone un salón que otro grupo ocupa a esa hora', function () {
    $busy = $this->world->room('A2');
    $other = $this->world->group('X', [[1, '09:00', '10:00']]);
    GroupSession::query()->where('group_id', $other->id)->update(['room_id' => $busy->id]);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    selectionDrawer($jefe)
        ->call('open', $this->group->id)
        ->assertSeeHtml('value="'.$busy->id.'"')
        ->set('teacherId', $this->dos->id)
        ->set('roomId', $busy->id)
        ->call('assign')
        ->assertHasErrors('roomId');

    expect(GroupSession::query()->where('group_id', $this->group->id)->whereNotNull('room_id')->count())->toBe(0);
});

it('SEL-01: el jefe no ve ni puede asignar un salón sin dueño o sin validar en la revisión de su departamento', function () {
    $unowned = Room::factory()->create(['building_id' => $this->world->building->id, 'code' => 'SINDUENO', 'department_id' => null]);
    $unvalidated = $this->world->room('SINVALIDAR', confirm: false);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    $drawer = selectionDrawer($jefe)
        ->call('open', $this->group->id)
        ->assertSeeHtml('value="'.$this->room->id.'"')
        ->assertDontSeeHtml('value="'.$unowned->id.'"')
        ->assertDontSeeHtml('value="'.$unvalidated->id.'"');

    foreach ([$unowned, $unvalidated] as $room) {
        $drawer->set('teacherId', $this->dos->id)->set('roomId', $room->id)->call('assign')->assertHasErrors('roomId');
    }

    expect($this->group->fresh()->teacher_id)->toBeNull()
        ->and(GroupSession::query()->where('group_id', $this->group->id)->whereNotNull('room_id')->count())->toBe(0);
});

it('SEL-03: una sala a la que le sobran más de 10 lugares se puede elegir, con su aviso, después de las del rango y con el buscador de salones', function () {
    $sala = $this->world->group('S', [[2, '09:00', '10:00']], space: RequiredSpace::SalaComputo);
    $this->world->room('S35', RoomType::SalaComputo, 35);
    $sobrada = $this->world->room('S45', RoomType::SalaComputo, 45);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    selectionDrawer($jefe)->call('open', $sala->id)->assertSee('45 lugares, le sobran 15 lugares');

    selectionDrawer($this->uno->user)
        ->call('open', $sala->id)
        ->assertSeeHtml('data-testid="selection-room-search"')
        ->assertSee('de preferencia, de')
        ->assertSeeInOrder(['Se pueden elegir', 'S35', 'Sobran 5', 'S45', 'Le sobran 15 lugares'])
        ->assertDontSee('No se pueden elegir')
        ->set('roomId', $sobrada->id)
        ->call('take')
        ->assertHasNoErrors();

    expect($sala->fresh()->teacher_id)->toBe($this->uno->id)
        ->and(GroupSession::query()->where('group_id', $sala->id)->value('room_id'))->toBe($sobrada->id);
});

it('SEL-07: con turno compartido nombra a todos los que están en turno', function () {
    $this->world->entryOf($this->dos)->update(['slot_index' => 0, 'slot_starts_at' => $this->world->entryOf($this->uno)->slot_starts_at, 'slot_ends_at' => $this->world->entryOf($this->uno)->slot_ends_at]);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    Livewire::actingAs($jefe)->test('staffing::pages.offer')->assertSee('En turno: Docente Uno y Docente Dos');
});

it('dice «mañana» para un turno del día siguiente y «en N días» para uno más lejano', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 13:00', config('app.timezone')));
    $entry = $this->world->entryOf($this->dos);

    $entry->update(['slot_starts_at' => now()->addHours(25), 'slot_ends_at' => now()->addHours(25)->addMinutes(30)]);
    Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->assertSee('mañana, lugar 2 de 2')->assertDontSee('días');

    $entry->update(['slot_starts_at' => now()->addDays(3), 'slot_ends_at' => now()->addDays(3)->addMinutes(30)]);
    Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->assertSee('en 3 días, lugar 2 de 2');
});

it('cada refresco busca una sola vez la ficha del docente y su renglón en la cola', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = mb_strtolower($query->sql);
    });

    Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertSee('Es tu turno');

    $teacherLookups = count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "teachers" where "user_id"')));
    $entryLookups = count(array_filter($queries, fn (string $sql): bool => preg_match('/from "staffing_selection_entries" where "selection_id" (= \?|in \([^)]*\)) and "teacher_id" = \?/', $sql) === 1));

    expect($teacherLookups)->toBe(1)->and($entryLookups)->toBe(1);
});

it('SEL-05: el docente ve «Asignada» y no el nombre de quien lo tiene, ni en la ficha ni en el estado de Livewire', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');

    $page = Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->set('picks', 'todos')->assertSeeHtml('data-testid="selection-taken"');
    preg_match('/data-testid="selection-card-'.$this->group->id.'".*?<\/button>/s', $page->html(), $card);
    expect($card[0])->toContain('Asignada')->not->toContain('Docente Uno')
        ->and(json_encode($page->snapshot))->not->toContain($this->uno->id);

    $drawer = selectionDrawer($this->dos->user)
        ->call('open', $this->group->id)
        ->assertSee('Este grupo ya fue asignado')
        ->assertDontSee('Docente Uno', escape: false)
        ->assertDontSee($this->uno->id);
    expect(json_encode($drawer->snapshot))->not->toContain('Docente Uno')->not->toContain($this->uno->id);
});

it('SEL-05: a quien lo tomó el grupo le dice «Tu grupo»', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');

    $page = Livewire::actingAs($this->uno->user)->test('staffing::pages.offer')->assertDontSeeHtml('data-testid="selection-taken"');
    $mark = domOf($page->html())->querySelector('[data-testid="selection-card-'.$this->group->id.'"] [data-assigned-mark="mine"]');

    expect($mark)->not->toBeNull()->and(trim($mark->textContent))->toContain('Tu grupo');
});

it('SEL-05: el jefe sí ve el nombre de quien tiene el grupo', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    Livewire::actingAs($jefe)->test('staffing::pages.offer')->assertSee('Docente Uno');
    selectionDrawer($jefe)->call('open', $this->group->id)->assertSee('Docente Uno')->assertSee('Quitar docente');
});

it('SEL-05: la lista de la orden muestra a los docentes pero no qué grupos tomó cada uno', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');

    $page = Livewire::actingAs($this->dos->user)->test('staffing::pages.offer')->call('$set', 'showOrder', true);
    preg_match('/data-testid="selection-order">.*/s', $page->html(), $order);
    expect($order[0])->toContain('Docente Uno')->not->toContain($this->group->subject->name)->not->toContain($this->group->subject->code);
});

it('SEL-05 (alcance): el jefe de otro campus ve «Asignado» en el horario y no el nombre; el de otro departamento no ve la selección', function () {
    selectionDrawer($this->uno->user)->call('open', $this->group->id)->call('take');
    $otherCampus = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id, 'campus_id' => Campus::factory()->create()->id])->create();
    $otherDepartment = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();

    $page = Livewire::actingAs($otherCampus)->test('staffing::pages.offer');
    preg_match('/data-testid="selection-card-'.$this->group->id.'".*?<\/button>/s', $page->html(), $card);
    expect($card[0])->toContain('Asignado')->not->toContain('Docente Uno')->not->toContain('Asignar a');

    $drawer = selectionDrawer($otherCampus)->call('open', $this->group->id);
    $drawer->assertSee('Este grupo ya fue asignado')->assertDontSee('@endif', false)->assertDontSee('@if (', false)->assertDontSee('Docente Uno', escape: false)->assertDontSee($this->uno->id)->assertDontSee('Quitar docente');
    expect(json_encode($drawer->snapshot))->not->toContain($this->uno->id);

    Livewire::actingAs($otherDepartment)->test('staffing::pages.offer')->assertForbidden();
    selectionDrawer($otherDepartment)->assertForbidden();
});
