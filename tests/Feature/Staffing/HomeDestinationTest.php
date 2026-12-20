<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\HomeDestination;
use App\Modules\Core\Queries\NoHomeDestination;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
| SEL-23 (tarea 1.117): mientras un docente está en su orden de selección, su Inicio es la Oferta y no el mapa. Desde que se
| publica la selección de su departamento y hasta que su renglón cierra (o la selección termina o se cancela), solo con
| el perfil activo de Docente. Quienes tienen elección previa (SEL-16) no se redirigen; el mapa se pide con `?mapa=1`; el
| login llega directo a la Oferta. Scheduling (dueño del mapa) no importa Staffing: lo resuelve el contrato HomeDestination.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:40', 'America/Ciudad_Juarez'));
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->campus = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->dept = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create(['username' => 'docente-os']);
    $this->teacher = Teacher::factory()->adscribedTo($this->dept)->create(['user_id' => $this->user->id]);

    $this->selection = fn (SelectionStatus $status = SelectionStatus::Published, ?Department $department = null, ?Term $term = null): Selection => Selection::factory()->create([
        'term_id' => ($term ?? $this->term)->id,
        'department_id' => ($department ?? $this->dept)->id,
        'status' => $status,
    ]);
    $this->entry = fn (Selection $selection, array $state = [], ?Teacher $teacher = null): SelectionEntry => SelectionEntry::factory()->create([
        'selection_id' => $selection->id,
        'teacher_id' => ($teacher ?? $this->teacher)->id,
        'position' => 1,
        'slot_starts_at' => '2026-12-08 10:30',
        'slot_ends_at' => '2026-12-08 11:00',
        ...$state,
    ]);
});

it('SEL-23: en su turno, el Inicio lleva a la Oferta', function () {
    ($this->entry)(($this->selection)(SelectionStatus::Running));

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertRedirect(route('staffing.offer'));
});

it('SEL-23: con el turno más adelante, publicada la selección, el Inicio ya lleva a la Oferta', function () {
    ($this->entry)(($this->selection)(), ['slot_starts_at' => '2026-12-09 09:00', 'slot_ends_at' => '2026-12-09 09:30']);

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertRedirect(route('staffing.offer'));
});

it('SEL-23: en la ronda extra con su renglón pendiente, el Inicio lleva a la Oferta', function () {
    ($this->entry)(($this->selection)(SelectionStatus::ExtraRound), ['status' => SelectionEntryStatus::PendingExtra]);

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertRedirect(route('staffing.offer'));
});

it('SEL-23: con su renglón cerrado (terminó o sin resolver) el Inicio vuelve a ser el mapa', function (SelectionStatus $selection, SelectionEntryStatus $entry) {
    ($this->entry)(($this->selection)($selection), ['status' => $entry]);

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk();
})->with([
    'terminó en la primera ronda' => [SelectionStatus::Running, SelectionEntryStatus::Done],
    'terminó en la ronda extra' => [SelectionStatus::ExtraRound, SelectionEntryStatus::Done],
    'sin resolver' => [SelectionStatus::ExtraRound, SelectionEntryStatus::Unresolved],
    'esperando pero la selección ya está en ronda extra' => [SelectionStatus::ExtraRound, SelectionEntryStatus::Waiting],
]);

it('SEL-23 y SEL-16: con elección previa no tiene turno y el Inicio sigue siendo el mapa', function () {
    ($this->entry)(($this->selection)(), ['prior_choice_at' => '2026-12-01 09:00']);

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk();
});

it('SEL-23: con la selección terminada, cancelada o en borrador el Inicio es el mapa', function (SelectionStatus $status) {
    ($this->entry)(($this->selection)($status));

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk();
})->with([SelectionStatus::Draft, SelectionStatus::Finished, SelectionStatus::Cancelled]);

it('SEL-23: sin renglón en la selección (otro departamento) o en otro periodo, el Inicio es el mapa', function () {
    $otherDepartment = Department::factory()->create(['name' => 'Industrial']);
    $other = Teacher::factory()->adscribedTo($otherDepartment)->create();
    ($this->entry)(($this->selection)(SelectionStatus::Running, $otherDepartment), [], $other);
    ($this->entry)(($this->selection)(SelectionStatus::Running, null, Term::factory()->create()));

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk();
});

it('SEL-23: el renglón de otro docente no cambia el Inicio de este', function () {
    $colleague = Teacher::factory()->adscribedTo($this->dept)->create();
    ($this->entry)(($this->selection)(), [], $colleague);

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk();
});

it('SEL-23: con otro perfil activo (jefe de departamento) el Inicio es el mapa aunque tenga renglón', function () {
    $jefe = User::factory()
        ->withRole(Role::JefeDepartamento, ['campus_id' => $this->campus->id, 'department_id' => $this->dept->id])
        ->withRole(Role::Docente, ['campus_id' => $this->campus->id])
        ->create();
    $this->teacher->update(['user_id' => $jefe->id]);
    ($this->entry)(($this->selection)());

    actingAsRole($jefe, Role::JefeDepartamento)->get(route('home'))->assertOk();
    actingAsRole($jefe, Role::Docente)->get(route('home'))->assertRedirect(route('staffing.offer'));
});

it('SEL-23: con ?mapa=1 el docente en su orden ve el mapa', function () {
    ($this->entry)(($this->selection)());

    actingAsRole($this->user, Role::Docente)->get(route('home', ['mapa' => 1]))->assertOk();
});

it('SEL-23: la ficha del docente desactivada no cuenta', function () {
    ($this->entry)(($this->selection)());
    $this->teacher->update(['is_active' => false]);

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk();
});

it('SEL-23: el menú sigue abriendo el mapa: el icono de Inicio lleva a ?mapa=1 solo si el Inicio lleva a otra pantalla', function () {
    $selection = ($this->selection)();

    actingAsRole($this->user, Role::Docente)->get(route('home'))->assertOk()->assertDontSee('mapa=1', false);

    ($this->entry)($selection);

    actingAsRole($this->user, Role::Docente)->get(route('staffing.offer'))->assertOk()->assertSee(route('home', ['mapa' => 1]), false);
});

it('SEL-23: entrar con JSON lleva a la Oferta con su banda, y sin JSON redirige a ella', function () {
    ($this->entry)(($this->selection)());

    $this->postJson('/login', ['username' => 'docente-os', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect', route('staffing.offer'))
        ->assertJsonPath('band', true)
        ->assertJsonPath('page.title', 'Oferta Académica');

    $this->post('/logout');

    $this->post('/login', ['username' => 'docente-os', 'password' => 'password'])->assertRedirect(route('staffing.offer'));
});

it('SEL-23: entrar sin estar en su orden, o a una página pedida, no cambia el destino', function () {
    // MN-12: sin su orden, el docente llega a «Mi puesto» y no al mapa.
    $this->postJson('/login', ['username' => 'docente-os', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect', route('core.my-position'));

    $this->post('/logout');
    ($this->entry)(($this->selection)());
    $this->get(route('staffing.offer'))->assertRedirect(route('login'));

    $this->postJson('/login', ['username' => 'docente-os', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect', route('staffing.offer'));
});

it('SEL-23: el destino del Inicio cuesta a lo más dos consultas y el contrato por omisión no consulta nada', function () {
    ($this->entry)(($this->selection)());
    actingAsRole($this->user, Role::Docente);
    $actor = app(Actor::class);
    $actor->loadTerm();
    $actor->activeRole();

    DB::enableQueryLog();
    $url = app(HomeDestination::class)->urlFor($actor);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($url)->toBe(route('staffing.offer'))->and($queries)->toBeLessThanOrEqual(2);
    expect((new NoHomeDestination)->urlFor($actor))->toBeNull();
});
