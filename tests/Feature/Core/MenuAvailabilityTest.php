<?php

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\MenuEntry;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Navigation\TermAvailability;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/*
| El menú sigue al periodo activo de la credencial (MN-02 a MN-04, confirmados el 12 de noviembre de 2026): sin
| validación abierta no se ven Validación de catálogos (Validar catálogos para el jefe) ni Avance de validación; sin carga en curso no se ven las pantallas
| de la carga. Horarios publicados, Mi carga y Oferta se ven siempre. El admin lo ve todo, con el motivo en lo que
| los demás no ven.
*/

const VALIDATION_SCREENS = ['Validación de catálogos', 'Avance de validación'];

const LOAD_SCREENS = ['Propuesta de carrera', 'Bandeja del departamento', 'Demanda por materia', 'Editor de horarios', 'Choques y avance', 'Acuerdos', 'Corridas del motor', 'Carga actual', 'Asignación docente', 'Carga por docente', 'Solicitudes de cambio', 'Cierre de la carga', 'Avance del cierre'];

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['name' => 'Ene-Jun 2027']);
});

/**
 * @return list<string>
 */
function menuLabelsOf(User $user): array
{
    test()->actingAs($user);

    return array_map(fn (NavigationItem $item): string => $item->label, app(Navigation::class)->visibleTo(app(Actor::class)));
}

function subdireccion(): User
{
    return User::factory()->withRole(Role::Subdireccion)->create();
}

it('MN-02 y MN-03: sin validación abierta, quien no es admin no ve las pantallas de la validación', function () {
    CatalogReview::factory()->for($this->term)->validated()->create();

    expect(menuLabelsOf(subdireccion()))->not->toContain(...VALIDATION_SCREENS);
});

it('MN-03: con una revisión sin validar en el periodo, las ve', function () {
    CatalogReview::factory()->for($this->term)->create();

    expect(menuLabelsOf(subdireccion()))->toContain(...VALIDATION_SCREENS);
});

it('MN-02 y MN-04: sin carga en curso no se ven las pantallas de la carga; Horarios publicados, sí', function () {
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Published)->create();

    expect(menuLabelsOf(subdireccion()))->not->toContain(...LOAD_SCREENS)->toContain('Horarios publicados');
});

it('MN-04: con una carga sin publicar en el periodo, se ven', function () {
    AcademicLoad::factory()->for($this->term)->create();

    expect(menuLabelsOf(subdireccion()))->toContain(...LOAD_SCREENS, ...['Horarios publicados']);
});

it('MN-04: Mi carga y Oferta se ven siempre', function () {
    $docente = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    expect(menuLabelsOf($docente))->toBe(['Resumen', 'Carga Semestre Actual', 'Oferta Académica']);
});

it('MN-02: decide el periodo de la credencial, no solo el actual', function () {
    $other = Term::factory()->create(['name' => 'Ago-Dic 2026']);
    AcademicLoad::factory()->for($other)->create();
    $user = subdireccion();

    expect(menuLabelsOf($user))->not->toContain('Editor de horarios');

    session()->put(Actor::ACTIVE_TERM, $other->getKey());
    app(Actor::class)->refresh();

    expect(menuLabelsOf($user))->toContain('Editor de horarios');
});

it('MN-02: el admin ve todo, y lo que los demás no ven lleva su motivo', function () {
    $this->actingAs(User::factory()->admin()->create());

    $reasons = collect(app(Navigation::class)->visibleByArea(app(Actor::class)))
        ->flatMap(fn (array $area): array => $area['groups'])
        ->flatMap(fn (array $group): array => $group['entries'])
        ->mapWithKeys(fn (MenuEntry $entry): array => [$entry->item->label => $entry->hiddenReason]);

    expect($reasons->only(VALIDATION_SCREENS)->unique()->values()->all())->toBe(['No hay validación abierta en Ene-Jun 2027'])
        ->and($reasons->only(LOAD_SCREENS)->unique()->values()->all())->toBe(['No hay carga en curso en Ene-Jun 2027'])
        ->and($reasons->only(LOAD_SCREENS)->keys()->all())->toBe(LOAD_SCREENS)
        ->and($reasons['Horarios publicados'])->toBeNull()
        ->and($reasons['Campus'])->toBeNull();
});

it('MN-04: la condición de la carga se consulta una vez por menú, aunque la declaren tres módulos', function () {
    AcademicLoad::factory()->for($this->term)->create();
    $this->actingAs(subdireccion());
    app(Actor::class)->loadTerm();

    $queries = 0;
    // Solo la de la carga en curso (`status`): «Re-análisis de la carga» tiene su propia condición (cargas publicadas).
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_contains($query->sql, 'academic_loads') && str_contains($query->sql, '"status"')) {
            $queries++;
        }
    });

    app(Navigation::class)->visibleByArea(app(Actor::class));

    expect($queries)->toBe(1);
});

it('MN-02: sin periodo elegido, lo que depende del periodo no está disponible y lo dice Core', function () {
    $this->term->update(['is_current' => false]);
    $this->actingAs(User::factory()->admin()->create());

    $condition = TermAvailability::of(static fn (Term $term): ?string => null);

    expect(app(Actor::class)->loadTerm())->toBeNull()
        ->and($condition(app(Actor::class)))->toBe(TermAvailability::NO_TERM)
        ->and(TermAvailability::NO_TERM)->toBe('No hay un periodo elegido');
});

it('MN-02: con periodo, la condición responde por ese periodo', function () {
    $this->actingAs(User::factory()->admin()->create());

    $condition = TermAvailability::of(static fn (Term $term): ?string => "Nada en {$term->name}");

    expect($condition(app(Actor::class)))->toBe('Nada en Ene-Jun 2027');
});
