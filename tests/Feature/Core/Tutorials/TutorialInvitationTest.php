<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\TutorialProgress;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\SelectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| El aviso del primer ingreso (TU-06, TU-07) y la presentación (TU-11): en el Resumen, una sola vez por usuario, al
| docente y al alumno, con los tutoriales de su perfil; responderlo de cualquier forma lo guarda y no vuelve. Al
| docente con turno en una orden publicada le dice el suyo.
*/

beforeEach(fn () => config(['nexus.tutorial_invitation' => true]));

it('TU-06: el docente ve el aviso en su Resumen con la presentación y la elección', function () {
    Livewire::actingAs(User::factory()->withRole(Role::Docente)->create())->test('core::components.tutorial-invitation')
        ->assertSet('show', true)
        ->assertSee('Conoce Nexus con un recorrido')
        ->assertSee('Presentación de Nexus')
        ->assertSee('12 pasos')
        ->assertSee('Elección de materias')
        ->assertDontSee('Tu credencial')
        ->assertDontSeeHtml('data-testid="tutorial-invitation-turn"');
});

it('TU-06: el alumno ve la presentación y su credencial', function () {
    Livewire::actingAs(User::factory()->withRole(Role::Alumno)->create())->test('core::components.tutorial-invitation')
        ->assertSet('show', true)
        ->assertSee('Presentación de Nexus')
        ->assertSee('13 pasos')
        ->assertSee('Tu credencial')
        ->assertDontSee('Elección de materias');
});

it('TU-06: los demás puestos no reciben el aviso', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('core.summary'))
        ->assertOk()
        ->assertDontSee('Conoce Nexus con un recorrido');
});

it('TU-06: «Ahora no» lo guarda por usuario y ya no vuelve; a otro usuario sí le sale', function () {
    $user = User::factory()->withRole(Role::Docente)->create();

    $this->actingAs($user)->get(route('core.summary'))->assertSee('Conoce Nexus con un recorrido');

    Livewire::actingAs($user)->test('core::components.tutorial-invitation')->call('dismiss')->assertSet('show', false);

    expect(TutorialProgress::query()->where('user_id', $user->id)->sole())
        ->tutorial->toBe('invitacion')
        ->status->toBe(TutorialStatus::Dismissed);

    $this->actingAs($user)->get(route('core.summary'))->assertDontSee('Conoce Nexus con un recorrido');
    $this->actingAs(User::factory()->withRole(Role::Docente)->create())->get(route('core.summary'))->assertSee('Conoce Nexus con un recorrido');
});

it('TU-06: cerrarlo cuenta como «Ahora no»', function () {
    $user = User::factory()->withRole(Role::Alumno)->create();

    Livewire::actingAs($user)->test('core::components.tutorial-invitation')->set('show', false);

    expect(TutorialProgress::query()->where('user_id', $user->id)->sole()->status)->toBe(TutorialStatus::Dismissed);
});

it('TU-06: empezar un tutorial lo responde y abre la pantalla en modo tutorial; solo uno que le ofrece', function () {
    $user = User::factory()->withRole(Role::Docente)->create();

    Livewire::actingAs($user)->test('core::components.tutorial-invitation')
        ->call('start', 'eleccion')
        ->assertRedirect(route('staffing.offer', ['tutorial' => 'eleccion']));

    expect(TutorialProgress::query()->where('user_id', $user->id)->sole()->status)->toBe(TutorialStatus::Started);

    Livewire::actingAs(User::factory()->withRole(Role::Docente)->create())->test('core::components.tutorial-invitation')
        ->call('start', 'credencial')
        ->assertForbidden();
});

it('TU-06: el aviso sale en la primera pantalla, pero no dentro de un tutorial', function () {
    $user = User::factory()->withRole(Role::Docente)->create();

    $this->actingAs($user)->get(route('staffing.offer'))->assertSee('Conoce Nexus con un recorrido');
    $this->actingAs($user)
        ->get(route('core.summary', ['tutorial' => 'presentacion']))
        ->assertOk()
        ->assertDontSee('Conoce Nexus con un recorrido')
        ->assertSee('Presentación de Nexus')
        ->assertSee('La liebre abre el menú');
});

it('TU-07: al docente con turno en una orden publicada el aviso le dice el suyo', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', 'America/Ciudad_Juarez'));
    $world = SelectionWorld::create(SelectionStatus::Published);
    $teacher = $world->teacher(slotStartsAt: CarbonImmutable::parse('2026-12-08 10:30', 'America/Ciudad_Juarez'), name: 'Docente Real');
    RoleAssignment::factory()->for($teacher->user)->create(['role' => Role::Docente]);

    Livewire::actingAs($teacher->user)->test('core::components.tutorial-invitation')
        ->assertSee('Tu turno en la orden de selección: martes 8 de diciembre · 10:30–11:00 · 30 min')
        ->assertSee('Recorre antes «Elección de materias» para llegar sin dudas.');
});

it('TU-08 y TU-11: el Resumen del docente y del alumno lleva «¿Cómo funciona?» hacia la presentación', function (Role $role, bool $chip) {
    $user = $role === Role::Admin ? User::factory()->admin()->create() : User::factory()->withRole($role)->create();
    $response = $this->actingAs($user)->get(route('core.summary'))->assertOk();

    $chip
        ? $response->assertSee(route('core.summary', ['tutorial' => 'presentacion']), false)
        : $response->assertDontSee('data-testid="tutorial-chip"', false);
})->with([
    'docente' => [Role::Docente, true],
    'alumno' => [Role::Alumno, true],
    'admin' => [Role::Admin, false],
]);

it('TU-11: el admin no abre la presentación', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test('core::components.tutorial-guide', ['tutorial' => 'presentacion', 'route' => 'core.summary'])
        ->assertSet('config', []);
});

it('TU-06: con el aviso apagado (NEXUS_TUTORIAL_INVITATION) no sale', function () {
    config(['nexus.tutorial_invitation' => false]);

    Livewire::actingAs(User::factory()->withRole(Role::Docente)->create())->test('core::components.tutorial-invitation')
        ->assertSet('show', false);
});

it('TU-06: el aviso sale también en el mapa de Inicio (`/`), la primera pantalla después de entrar', function () {
    $this->actingAs(User::factory()->withRole(Role::Docente)->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Conoce Nexus con un recorrido');
});

it('TU-06: a quien también es docente le sale aunque entre actuando con otro puesto', function () {
    $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();
    RoleAssignment::factory()->for($user)->create(['role' => Role::Docente]);
    $user->forceFill(['last_role' => Role::JefeDepartamento->value])->save();

    Livewire::actingAs($user)->test('core::components.tutorial-invitation')
        ->assertSet('show', true)
        ->assertSee('Presentación de Nexus')
        ->assertSee('Elección de materias');
});

it('TU-06: ya respondido, la segunda página no vuelve a consultar el avance; sin perfil de tutorial, ni la primera', function () {
    $user = User::factory()->withRole(Role::Docente)->create();
    TutorialProgress::factory()->for($user)->create(['tutorial' => 'invitacion', 'status' => TutorialStatus::Dismissed]);
    $queries = fn (): int => collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'tutorial_progress'))->count();

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('staffing.offer'))->assertOk()->assertDontSee('Conoce Nexus con un recorrido');
    expect($queries())->toBe(1);

    DB::flushQueryLog();
    $this->actingAs($user)->get(route('core.summary'))->assertOk()->assertDontSee('Conoce Nexus con un recorrido');
    expect($queries())->toBe(0);

    DB::flushQueryLog();
    $this->actingAs(User::factory()->admin()->create())->get(route('core.summary'))->assertOk();
    expect($queries())->toBe(0);
});

it('TU-06: al responderlo, la sesión lo recuerda y no vuelve a consultar', function () {
    $user = User::factory()->withRole(Role::Alumno)->create();

    Livewire::actingAs($user)->test('core::components.tutorial-invitation')->call('dismiss');

    expect(session('tutorials.invitation_answered'))->toBe($user->id);

    DB::enableQueryLog();
    Livewire::actingAs($user)->test('core::components.tutorial-invitation')->assertSet('show', false);
    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'tutorial_progress')))->toBeEmpty();
});
