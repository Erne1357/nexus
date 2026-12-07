<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Tutorials\SelectionTutorial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportReactiveProps\CannotMutateReactivePropException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| «Elección de materias» en modo tutorial (TU-02, TU-03, TU-08, TU-09): con `?tutorial=eleccion` la Oferta es el horario
| de la Mtra. Ejemplo, leído del escenario JSON; tomar, soltar, terminar y confirmar se simulan en memoria y no escriben
| nada. Sin el parámetro la pantalla es la de siempre, con «¿Cómo funciona?» junto al título.
*/

/**
 * Cuántos renglones tiene cada tabla de la base de pruebas, para probar que el modo tutorial no escribe nada (TU-02).
 *
 * @return array<string, int>
 */
function tutorialRowCounts(): array
{
    $tables = DB::select("select table_schema, table_name from information_schema.tables where table_type = 'BASE TABLE' and table_schema not in ('pg_catalog', 'information_schema')");
    $counts = [];

    foreach ($tables as $table) {
        $counts["{$table->table_schema}.{$table->table_name}"] = (int) DB::table("{$table->table_schema}.{$table->table_name}")->count();
    }

    ksort($counts);

    return $counts;
}

function tutorialTeacherUser(): User
{
    return User::factory()->withRole(Role::Docente)->create();
}

function tutorialOffer(User $user): Testable
{
    return Livewire::withQueryParams(['tutorial' => SelectionTutorial::KEY])->actingAs($user)->test('staffing::pages.offer');
}

it('TU-02: con ?tutorial=eleccion la Oferta muestra el horario de ejemplo de la Mtra. Ejemplo', function () {
    tutorialOffer(tutorialTeacherUser())
        ->assertOk()
        ->assertSet('tutorial', 'eleccion')
        ->assertSeeHtml('data-tutorial-page="eleccion"')
        ->assertSeeHtml('data-testid="selection-timetable"')
        ->assertSee('Sistemas y Computación (ejemplo)')
        ->assertSee('Programación de ejemplo')
        ->assertSee('La selección empieza el martes 8 de diciembre a las 9:30')
        ->assertDontSeeHtml('wire:poll.5s')
        ->assertDontSeeHtml('data-testid="tutorial-chip"');
});

it('TU-08: sin ?tutorial la Oferta es la de siempre, con «¿Cómo funciona?» junto al título', function () {
    Livewire::actingAs(tutorialTeacherUser())->test('staffing::pages.offer')
        ->assertOk()
        ->assertSet('tutorial', '')
        ->assertSet('tutorialSim', [])
        ->assertDontSeeHtml('data-tutorial-page')
        ->assertDontSee('Mtra. Ejemplo')
        ->assertSeeHtml('data-testid="tutorial-chip"')
        ->assertSeeHtml('href="'.e(route('staffing.offer', ['tutorial' => 'eleccion'])).'"');
});

it('TU-08: en el horario de una selección real el docente de la cola también ve «¿Cómo funciona?»', function () {
    $world = SelectionWorld::create();
    $teacher = $world->teacher(name: 'Docente Uno');
    RoleAssignment::factory()->for($teacher->user)->create(['role' => Role::Docente]);

    Livewire::actingAs($teacher->user)->test('staffing::pages.offer')
        ->assertSeeHtml('data-testid="selection-timetable"')
        ->assertSee('Es tu turno')
        ->assertSeeHtml('data-testid="tutorial-chip"')
        ->assertDontSeeHtml('data-tutorial-page');
});

it('TU-03: otra llave en ?tutorial deja la Oferta como siempre', function () {
    Livewire::withQueryParams(['tutorial' => 'credencial'])->actingAs(tutorialTeacherUser())->test('staffing::pages.offer')
        ->assertSet('tutorial', '')
        ->assertDontSeeHtml('data-tutorial-page')
        ->assertDontSee('Programación de ejemplo');
});

it('TU-03: un alumno no abre el tutorial de la elección (la Oferta le responde 403)', function () {
    $this->actingAs(User::factory()->withRole(Role::Alumno)->create())
        ->get(route('staffing.offer', ['tutorial' => 'eleccion']))
        ->assertForbidden();
});

it('TU-03: un docente no abre el tutorial de la credencial (Mis datos le responde 403)', function () {
    $this->actingAs(tutorialTeacherUser())
        ->get(route('students.my-record', ['tab' => 'credencial', 'tutorial' => 'credencial']))
        ->assertForbidden();
});

it('TU-04: cada escena pone la etapa, los grupos, el filtro y lo que está abierto', function () {
    $page = tutorialOffer(tutorialTeacherUser())
        ->call('tutorialScene', ['stage' => 'turno', 'mine' => ['g-0002-e3'], 'order' => true, 'filter' => 'libres'])
        ->assertSet('tutorialSim.stage', 'turno')
        ->assertSet('tutorialSim.mine', ['g-0002-e3' => '708'])
        ->assertSet('showOrder', true)
        ->assertSet('picks', 'libres')
        ->assertSee('Es tu turno')
        ->assertSee('Mtra. Ejemplo Dos')
        ->assertDispatched('tutorial-group', id: null);

    $page->call('tutorialScene', ['stage' => 'otro', 'group' => 'g-e5'])
        ->assertSet('showOrder', false)
        ->assertSet('picks', 'todos')
        ->assertSee('En turno: Mtra. Ejemplo Dos')
        ->assertDispatched('tutorial-group', id: 'g-e5');
});

it('TU-04: fuera del modo tutorial tutorialScene no hace nada', function () {
    Livewire::actingAs(tutorialTeacherUser())->test('staffing::pages.offer')
        ->call('tutorialScene', ['stage' => 'turno', 'order' => true])
        ->assertSet('tutorialSim', [])
        ->assertSet('showOrder', false);
});

it('TU-02: en el ejemplo, tomar, soltar, terminar y confirmar no escriben nada ni avisan a nadie', function () {
    Notification::fake();
    Queue::fake();
    $user = tutorialTeacherUser();
    $before = tutorialRowCounts();

    $page = tutorialOffer($user)->call('tutorialScene', ['stage' => 'turno', 'mine' => ['g-0002-e3', 'g-0003-e2', 'g-0018-e7', 'g-0017-e4']]);
    $state = $page->get('tutorialSim');

    $drawer = Livewire::actingAs($user)->test('staffing::components.selection-group-drawer', ['selectionId' => SelectionTutorial::KEY, 'tutorial' => $state])
        ->call('tutorialGroup', 'g-e5')
        ->assertSet('show', true)
        ->assertSet('roomId', 'r-704')
        ->assertSee('Tomar en 704')
        ->assertSee('Ocupado a esa hora')
        ->assertSee('Apartada para materias de sala')
        ->call('take')
        ->assertHasNoErrors()
        ->assertSet('show', false)
        ->assertDispatched('tutorial-state');

    $taken = SelectionTutorial::of($state)->pick('g-e5', 'r-704')->state();
    expect($taken['mine'])->toHaveKey('g-e5', '704');

    $page->call('tutorialState', $taken)
        ->assertSet('tutorialSim.mine.g-e5', '704')
        ->set('showFinish', true)
        ->call('finish')
        ->assertHasNoErrors()
        ->assertSet('tutorialSim.stage', 'hecho');

    Livewire::actingAs($user)->test('staffing::components.selection-group-drawer', ['selectionId' => SelectionTutorial::KEY, 'tutorial' => $taken])
        ->call('tutorialGroup', 'g-e5')
        ->assertSee('Soltar grupo')
        ->call('release')
        ->assertHasNoErrors()
        ->assertDispatched('tutorial-state');

    tutorialOffer($user)
        ->call('tutorialScene', ['stage' => 'turno', 'finish' => true])
        ->call('finish')
        ->assertHasErrors('acknowledged')
        ->set('acknowledged', true)
        ->call('finish')
        ->assertHasNoErrors()
        ->assertSet('tutorialSim.stage', 'extra')
        ->call('tutorialScene', ['stage' => 'terminada'])
        ->set('acknowledged', true)
        ->call('confirm')
        ->assertHasNoErrors()
        ->call('tutorialScene', ['stage' => 'previa'])
        ->assertSee('Confirma tus horas de la elección previa')
        ->set('priorAcknowledged', true)
        ->call('confirmPrior', 26)
        ->assertSet('tutorialSim.prior_confirmed', true)
        ->assertSee('Confirmaste tus horas');

    expect(tutorialRowCounts())->toBe($before);
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
});

it('TU-02: el drawer del ejemplo dice lo mismo que el de verdad cuando algo no se puede', function () {
    $state = SelectionTutorial::of(SelectionTutorial::initialState())->withScene(['stage' => 'turno'])->state();

    Livewire::actingAs(tutorialTeacherUser())->test('staffing::components.selection-group-drawer', ['selectionId' => SelectionTutorial::KEY, 'tutorial' => $state])
        ->call('tutorialGroup', 'g-0010-e1')
        ->assertSee('Choca con tu ISC-0002 E3')
        ->assertDontSeeHtml('data-testid="selection-take"')
        ->call('tutorialGroup', 'g-0011-e4')
        ->assertSee('No queda ningún salón que se pueda elegir')
        ->assertSee('Tomar sin salón')
        ->call('tutorialGroup', 'g-0007-e2')
        ->assertSeeHtml('Este grupo ya fue asignado · salón <b class="font-mono">702</b>.')
        ->assertDontSee('@endif', false)
        ->assertDontSee('@if', false)
        ->call('tutorialGroup', null)
        ->assertSet('show', false);
});

it('TU-02: el drawer del ejemplo no asigna ni quita docentes', function () {
    $state = SelectionTutorial::initialState();

    Livewire::actingAs(tutorialTeacherUser())->test('staffing::components.selection-group-drawer', ['selectionId' => SelectionTutorial::KEY, 'tutorial' => $state])
        ->call('tutorialGroup', 'g-e5')
        ->call('assign')
        ->assertForbidden();
});

it('TU-02: un `tutorial` puesto desde el navegador no vuelve de ejemplo al drawer de una selección real', function () {
    $world = SelectionWorld::create();
    $teacher = $world->teacher(name: 'Docente Uno');
    $group = $world->group('A', [[1, '09:00', '10:00']]);

    $drawer = Livewire::actingAs($teacher->user)->test('staffing::components.selection-group-drawer', ['selectionId' => $world->selection->id])
        ->assertSet('tutorialMode', false);

    expect(fn () => $drawer->set('tutorialMode', true))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => $drawer->set('tutorial', SelectionTutorial::initialState()))->toThrow(CannotMutateReactivePropException::class);

    $drawer->call('tutorialGroup', 'g-e5')
        ->assertSet('show', false)
        ->call('open', $group->id)
        ->assertSet('groupId', $group->id)
        ->assertDontSee('Mtra. Ejemplo');
});
