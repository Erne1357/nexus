<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Position\PendingWork;
use App\Modules\Core\Position\PositionPanels;
use App\Modules\Core\Position\ProgressMetric;
use App\Modules\Core\Queries\PositionBoardQuery;
use Illuminate\Notifications\Notification;
use Livewire\Livewire;

/*
| MN-12 («Mi puesto», tarea 1.203): el tablero de quien no es docente ni alumno. Core no conoce las pantallas: pinta lo que los
| módulos declaran en positionPanels(); aquí, un módulo de prueba. Equipo con alcance de unidad; sin equipo en la institución.
*/

beforeEach(function () {
    departmentHeadFocus(false);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sistemas = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->electrica = Department::factory()->create(['code' => 'EE', 'name' => 'Eléctrica y Electrónica']);
    $this->scope = ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id];
});

/**
 * Registra un módulo de prueba con los pendientes y medidores dados, en lugar de los de los módulos reales.
 *
 * @param  list<Closure>  $pending
 * @param  list<Closure>  $progress
 */
function boardPanels(array $pending = [], array $progress = []): void
{
    app()->instance(PositionPanels::class, PositionPanels::fromModules([new class($pending, $progress) extends ModuleServiceProvider
    {
        public function __construct(private array $pending, private array $progress) {}

        public function positionPanels(): array
        {
            return ['pending' => $this->pending, 'progress' => $this->progress];
        }
    }]));
}

function board(User $user, Role $role): array
{
    actingAsRole($user, $role);

    return app(PositionBoardQuery::class)->for(app(Actor::class));
}

it('MN-12: pinta los pendientes que dan los módulos, en su orden, con su botón a la pantalla', function () {
    boardPanels(pending: [fn () => [
        new PendingWork('choques por resolver', 3, 'core.campuses', tone: 'warning'),
        new PendingWork('grupos sin docente', 12, 'core.terms', primary: true),
    ]]);
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);

    $page = domOf(Livewire::test('core::pages.my-position'));
    $items = $page->querySelectorAll('[data-testid="board-pending"]');

    expect($items)->toHaveCount(2)
        ->and(textOf($items[0]))->toContain('12', 'grupos sin docente')
        ->and($items[0]->querySelector('a')?->getAttribute('href'))->toBe(route('core.terms'))
        ->and($items[0]->querySelector('a')?->getAttribute('class'))->toContain('btn-primary')
        ->and(textOf($items[1]))->toContain('3', 'choques por resolver')
        ->and($items[1]->querySelector('a')?->getAttribute('class'))->toContain('btn-outline')
        ->and($items[1]->querySelector('svg'))->not->toBeNull();
});

it('MN-12: sin pendientes dice Nada pendiente por hoy y sin medidores no pinta la caja de avance', function () {
    boardPanels();
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);

    $page = domOf(Livewire::test('core::pages.my-position'));

    expect(textOf($page->querySelector('[data-testid="board-todo"]')))->toContain('Lo que te toca hoy', 'Nada pendiente por hoy')
        ->and($page->querySelector('[data-testid="board-progress"]'))->toBeNull();
});

it('MN-12: «Avance de <unidad>» pinta cada medidor con su n de total', function () {
    boardPanels(progress: [fn () => [new ProgressMetric('Grupos con docente', 95, 107), new ProgressMetric('Horas asignadas', 1412, 1560)]]);
    actingAsRole(User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(), Role::JefeProyectoDocente);

    $box = domOf(Livewire::test('core::pages.my-position'))->querySelector('[data-testid="board-progress"]');

    expect(textOf($box))->toContain('Avance de Sistemas y Computación', 'Grupos con docente', '95 de 107', '1,412 de 1,560')
        ->and($box->querySelectorAll('progress'))->toHaveCount(2);
});

it('MN-12: el equipo de la JPD son la jefa y los coordinadores de su departamento y no los de otro', function () {
    boardPanels();
    $isc = Career::factory()->create(['code' => 'ISC', 'department_id' => $this->sistemas->id]);
    $iem = Career::factory()->create(['code' => 'IEM', 'department_id' => $this->electrica->id]);
    $jefa = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create(['name' => 'Laura Medina']);
    $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $isc->id])->create(['name' => 'Héctor Valdez']);
    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->electrica->id])->create(['name' => 'Jefe Eléctrica']);
    User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $iem->id])->create(['name' => 'Coord Eléctrica']);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(['name' => 'Yo Misma']);

    $data = board($jpd, Role::JefeProyectoDocente);

    expect(array_column($data['team'], 'name'))->toBe(['Laura Medina', 'Héctor Valdez'])
        ->and(array_column($data['team'], 'userId'))->toBe([$jefa->id, $coordinador->id]);

    $box = domOf(Livewire::test('core::pages.my-position'))->querySelector('[data-testid="board-team"]');

    expect(textOf($box))->toContain('Laura Medina', 'Héctor Valdez')->not->toContain('Eléctrica', 'Yo Misma');
});

it('MN-12: el equipo del coordinador sale de la unidad de su carrera', function () {
    boardPanels();
    $isc = Career::factory()->create(['code' => 'ISC', 'department_id' => $this->sistemas->id]);
    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create(['name' => 'Laura Medina']);
    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->electrica->id])->create(['name' => 'Jefe Eléctrica']);
    User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create(['name' => 'Paola JPD']);
    $otro = Career::factory()->create(['code' => 'ISA', 'department_id' => $this->sistemas->id]);
    User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $otro->id])->create(['name' => 'Otro Coordinador']);
    $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $isc->id])->create();

    expect(array_column(board($coordinador, Role::Coordinador)['team'], 'name'))->toBe(['Laura Medina', 'Paola JPD']);
});

it('MN-12: una carrera borrada no da unidad: el coordinador sin ella no ve equipo', function () {
    boardPanels();
    $isc = Career::factory()->create(['code' => 'ISC', 'department_id' => $this->sistemas->id]);
    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create(['name' => 'Laura Medina']);
    $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $isc->id])->create();
    $isc->delete();

    expect(board($coordinador, Role::Coordinador)['team'])->toBe([]);
});

it('MN-12: la Subdirección no tiene caja de equipo, dice Institución y conserva los avisos', function () {
    boardPanels(progress: [fn () => [new ProgressMetric('Cargas cerradas', 2, 9)]]);
    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create();
    $sub = User::factory()->withRole(Role::Subdireccion, [])->create();
    $sub->notify(new class extends Notification
    {
        public function via(): array
        {
            return ['database'];
        }

        public function toArray(): array
        {
            return ['title' => 'Aviso de prueba', 'body' => 'Algo pasó', 'icon' => 'o-bell', 'tone' => 'info', 'role' => null];
        }
    });

    $data = board($sub, Role::Subdireccion);
    $page = domOf(Livewire::test('core::pages.my-position'));

    expect($data['team'])->toBe([])
        ->and($data['subtitle'])->toContain('Institución')
        ->and($data['progressTitle'])->toBe('Avance de la institución')
        ->and($page->querySelector('[data-testid="board-team"]'))->toBeNull()
        ->and(textOf($page->querySelector('[data-testid="board-team-notices"]')))->toContain('Avisos', 'Aviso de prueba')->not->toContain('Tu equipo');
});

it('MN-12: el encabezado dice el periodo de carga y el estado de la carga', function () {
    boardPanels();
    CatalogReview::factory()->for($this->term)->create();
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => $this->sistemas->id]);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    $subtitle = board($jpd, Role::JefeProyectoDocente)['subtitle'];

    expect($subtitle)->toStartWith('Jefe de proyecto docente')->toContain('Ene-Jun 2027, en ');
});

it('MN-12: sin etapa de la carga el encabezado termina en el periodo', function () {
    boardPanels();
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    expect(board($jpd, Role::JefeProyectoDocente)['subtitle'])->toEndWith('Ene-Jun 2027');
});
