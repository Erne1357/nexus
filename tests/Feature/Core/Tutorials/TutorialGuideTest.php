<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\TutorialProgress;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\SelectionStatus;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| El recorrido de un tutorial en el layout (TU-02 a TU-05, TU-07): solo se pinta en la pantalla del tutorial, abierta
| con `?tutorial=` por quien lo puede abrir; guarda el avance por usuario (empezado y terminado) y, en la elección, la
| tarjeta del turno real o la línea de cuando aún no lo hay.
*/

function guideTeacher(): User
{
    return User::factory()->withRole(Role::Docente)->create();
}

it('TU-02: la Oferta con ?tutorial=eleccion lleva el recorrido con sus pasos y la franja de modo tutorial', function () {
    $this->actingAs(guideTeacher())
        ->get(route('staffing.offer', ['tutorial' => 'eleccion']))
        ->assertOk()
        ->assertSee('data-testid="tutorial-guide"', false)
        ->assertSee('Modo tutorial')
        ->assertSee('datos de ejemplo')
        ->assertSee('Salir del tutorial')
        ->assertSee('Llegó tu turno');
});

it('TU-02: sin ?tutorial no hay recorrido en la página', function () {
    $this->actingAs(guideTeacher())
        ->get(route('staffing.offer'))
        ->assertOk()
        ->assertDontSee('data-testid="tutorial-guide"', false)
        ->assertDontSee('Modo tutorial');
});

it('TU-03: el recorrido no se pinta en otra pantalla, con otra llave ni para quien no puede abrirlo', function (string $route, string $key, Role $role) {
    Livewire::actingAs(User::factory()->withRole($role)->create())
        ->test('core::components.tutorial-guide', ['tutorial' => $key, 'route' => $route])
        ->assertSet('key', '')
        ->assertSet('config', [])
        ->assertDontSeeHtml('data-testid="tutorial-guide"');
})->with([
    'otra pantalla' => ['home', 'eleccion', Role::Docente],
    'llave desconocida' => ['staffing.offer', 'nada', Role::Docente],
    'alumno' => ['staffing.offer', 'eleccion', Role::Alumno],
]);

it('TU-05: guarda que lo empezó y que lo terminó; terminado no se pierde', function () {
    $user = guideTeacher();
    $guide = Livewire::actingAs($user)->test('core::components.tutorial-guide', ['tutorial' => 'eleccion', 'route' => 'staffing.offer'])
        ->assertSet('key', 'eleccion')
        ->call('record', 'started', 1);

    expect(TutorialProgress::query()->sole())
        ->user_id->toBe($user->id)
        ->tutorial->toBe('eleccion')
        ->status->toBe(TutorialStatus::Started)
        ->started_at->not->toBeNull();

    $guide->call('record', 'completed', 27)->call('record', 'started', 3);

    expect(TutorialProgress::query()->sole())
        ->status->toBe(TutorialStatus::Completed)
        ->step->toBe(3)
        ->completed_at->not->toBeNull();
});

it('TU-05: el recorrido solo guarda empezado o terminado', function () {
    Livewire::actingAs(guideTeacher())->test('core::components.tutorial-guide', ['tutorial' => 'eleccion', 'route' => 'staffing.offer'])
        ->call('record', 'dismissed', 1)
        ->assertStatus(422);

    expect(TutorialProgress::query()->count())->toBe(0);
});

it('TU-07: sin turno en una orden publicada, la línea de cuando se publique', function () {
    Livewire::actingAs(guideTeacher())->test('core::components.tutorial-guide', ['tutorial' => 'eleccion', 'route' => 'staffing.offer'])
        ->assertSet('config.real.card', null)
        ->assertSet('config.real.pending', 'Cuando se publique la orden, aquí verás tu turno.');
});

it('TU-07: con turno en una orden publicada, su turno real y quién elige antes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', 'America/Ciudad_Juarez'));
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->teacher(slotStartsAt: CarbonImmutable::parse('2026-12-08 10:00', 'America/Ciudad_Juarez'), position: 6, name: 'Docente Antes');
    $mine = $world->teacher(slotStartsAt: CarbonImmutable::parse('2026-12-08 10:30', 'America/Ciudad_Juarez'), position: 7, name: 'Docente Mía');
    RoleAssignment::factory()->for($mine->user)->create(['role' => Role::Docente]);

    Livewire::actingAs($mine->user)->test('core::components.tutorial-guide', ['tutorial' => 'eleccion', 'route' => 'staffing.offer'])
        ->assertSet('config.real.card.label', 'Tu turno real · no es ejemplo')
        ->assertSet('config.real.card.value', 'martes 8 de diciembre · 10:30–11:00 · 30 min')
        ->assertSet('config.real.card.detail', 'Antes que tú: Docente Antes, a las 10:00 · lugar 7 de 2 ·')
        ->assertSet('config.real.card.url', route('staffing.offer'));
});
