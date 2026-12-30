<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\ScopeKind;
use App\Modules\Core\Enums\WorkSection;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\MenuEntry;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\PositionMenu;

/*
| MN-10 y MN-11 (menú por puesto, tarea 1.201): el menú acomoda por secciones de trabajo lo que Navigation ya filtra; no
| destapa nada de lo que esconden MN-02, MN-05, MN-06, MN-08 y MN-09. «Carga del semestre» se pliega por la etapa de la carga.
*/

beforeEach(function () {
    departmentHeadFocus(false);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sistemas = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->scope = ['campus_id' => $this->campus->id, 'department_id' => $this->sistemas->id];
});

/**
 * El menú por puesto del usuario con ese puesto activo.
 *
 * @return list<array<string, mixed>>
 */
function positionMenuOf(User $user, Role $role, ?string $route = null): array
{
    actingAsRole($user, $role);
    app(Actor::class)->refresh();

    return app(PositionMenu::class)->for(app(Actor::class), $route);
}

/**
 * @param  list<MenuEntry>  $entries
 * @return list<string>
 */
function entryLabels(array $entries): array
{
    return array_map(fn (MenuEntry $entry): string => $entry->item->label, $entries);
}

/**
 * @param  list<array<string, mixed>>  $menu
 * @return array<string, mixed>
 */
function sectionOf(array $menu, WorkSection $section): array
{
    return collect($menu)->firstWhere('section', $section) ?? [];
}

/**
 * @param  list<array<string, mixed>>  $menu
 * @return list<string>
 */
function labelsInSection(array $menu, WorkSection $section): array
{
    $found = sectionOf($menu, $section);

    return $found === [] ? [] : entryLabels($found['entries']);
}

it('MN-10: la JPD con la carga en asignación ve Validación, Carga del semestre y Mi departamento, en ese orden', function () {
    CatalogReview::factory()->for($this->term)->create();
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => $this->sistemas->id]);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    $menu = positionMenuOf($jpd, Role::JefeProyectoDocente);
    $sections = array_column($menu, 'section');

    expect($sections)->toContain(WorkSection::Validacion, WorkSection::CargaSemestre)
        ->and(array_values(array_filter(WorkSection::cases(), fn (WorkSection $case): bool => in_array($case, $sections, true))))->toBe($sections)
        ->and(sectionOf($menu, WorkSection::CargaSemestre)['label'])->toBe('Carga del semestre');
});

it('MN-10 y MN-06: la JPD con la carga en asignación ve arriba Asignación y pliega lo demás que MN-06 le deja ver', function () {
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => $this->sistemas->id]);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    $load = sectionOf(positionMenuOf($jpd, Role::JefeProyectoDocente), WorkSection::CargaSemestre);
    $restGroups = array_column($load['fold']['rest'], 'group');

    expect($load['fold']['now'])->toBe(['Asignación'])
        ->and($restGroups)->toContain(NavigationGroup::Horarios, NavigationGroup::CierrePublicacion)
        ->and($restGroups)->not->toContain(NavigationGroup::Propuesta, NavigationGroup::Asignacion)
        ->and(collect($load['entries'])->map(fn (MenuEntry $entry) => $entry->item->group)->filter()->unique()->all())->each->toBe(NavigationGroup::Asignacion);
});

it('MN-10: sin nada fuera de la etapa no hay plegado', function () {
    $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
    AcademicLoad::factory()->for($this->term)->create(['department_id' => $this->sistemas->id]);

    $load = sectionOf(positionMenuOf($subdireccion, Role::Subdireccion), WorkSection::CargaSemestre);

    expect($load)->not->toBe([])->and($load['fold'])->toBeNull();
});

it('MN-10 y MN-11: la JPD no ve Mi carga ni Oferta con su perfil de JPD', function () {
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => $this->sistemas->id]);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    $menu = positionMenuOf($jpd, Role::JefeProyectoDocente);

    expect(sectionOf($menu, WorkSection::Personal))->toBe([])
        ->and(collect($menu)->flatMap(fn (array $section) => entryLabels($section['entries']))->all())->not->toContain('Carga Semestre Actual', 'Oferta Académica');
});

it('MN-11: la JPD con su perfil de docente solo ve lo personal', function () {
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    $menu = positionMenuOf($jpd, Role::Docente);

    expect(array_column($menu, 'section'))->toBe([WorkSection::Personal])
        ->and(labelsInSection($menu, WorkSection::Personal))->toContain('Carga Semestre Actual', 'Oferta Académica')
        ->and($menu[0]['label'])->toBe('');
});

it('MN-10: el coordinador ve Mi carrera y su carga sin plegar', function () {
    AcademicLoad::factory()->for($this->term)->create(['department_id' => $this->sistemas->id]);
    $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => Career::factory()->create()->id])->create();

    $menu = positionMenuOf($coordinador, Role::Coordinador);

    expect(labelsInSection($menu, WorkSection::CargaSemestre))->toContain('Propuesta de carrera', 'Editor de horarios')
        ->and(sectionOf($menu, WorkSection::CargaSemestre)['fold'])->toBeNull()
        ->and(sectionOf($menu, WorkSection::Unidad)['label'])->toBe('Mi carrera')
        ->and(app(PositionMenu::class)->scopeKind(app(Actor::class)))->toBe(ScopeKind::Career);
});

it('MN-10: la Subdirección ve Institución', function () {
    $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

    $menu = positionMenuOf($subdireccion, Role::Subdireccion);

    expect(app(PositionMenu::class)->scopeKind(app(Actor::class)))->toBe(ScopeKind::Institution)
        ->and(sectionOf($menu, WorkSection::Unidad)['label'] ?? null)->toBe('Institución');
});

it('MN-10: el jefe de departamento tiene alcance de unidad', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, $this->scope)->create();

    $menu = positionMenuOf($jefe, Role::JefeDepartamento);

    expect(app(PositionMenu::class)->scopeKind(app(Actor::class)))->toBe(ScopeKind::Unit);
});

it('MN-09: el jefe enfocado solo ve Validación', function () {
    departmentHeadFocus(true);
    CatalogReview::factory()->for($this->term)->create();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, $this->scope)->create();

    $menu = positionMenuOf($jefe, Role::JefeDepartamento);

    expect(array_column($menu, 'section'))->toBe([WorkSection::Validacion]);
});

it('MN-08: el jefe sin enfoque no ve Docentes', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, $this->scope)->create();

    $menu = positionMenuOf($jefe, Role::JefeDepartamento);
    $all = collect($menu)->flatMap(fn (array $section) => entryLabels($section['entries']))->all();

    expect($all)->not->toContain('Docentes')
        ->and(app(Navigation::class)->visibleTo(app(Actor::class)))->not->toBeEmpty();
});

it('MN-10: con una sola sección, sigue siendo una sección', function () {
    $docente = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    expect(positionMenuOf($docente, Role::Docente))->toHaveCount(1);
});

it('MN-10: la pantalla actual dentro de lo plegado deja el plegado abierto', function () {
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Staffing)->create(['department_id' => $this->sistemas->id]);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    $closed = sectionOf(positionMenuOf($jpd, Role::JefeProyectoDocente), WorkSection::CargaSemestre);
    $restEntry = $closed['fold']['rest'][0]['entries'][0]->item->route;
    $open = sectionOf(positionMenuOf($jpd, Role::JefeProyectoDocente, $restEntry), WorkSection::CargaSemestre);
    $top = sectionOf(positionMenuOf($jpd, Role::JefeProyectoDocente, $closed['entries'][0]->item->route), WorkSection::CargaSemestre);

    expect($closed['fold']['open'])->toBeFalse()->and($open['fold']['open'])->toBeTrue()->and($top['fold']['open'])->toBeFalse();
});

it('MN-10: sin periodo de carga no hay plegado ni error', function () {
    $this->term->forceFill(['is_current' => false])->save();
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    $menu = positionMenuOf($jpd, Role::JefeProyectoDocente);

    expect(collect($menu)->pluck('fold')->filter()->all())->toBe([]);
});

it('MN-10: sin puesto activo el menú es vacío y no truena', function () {
    $user = User::factory()->create();

    test()->actingAs($user);

    expect(app(PositionMenu::class)->for(app(Actor::class), null))->toBe([]);
});

it('MN-10: si los grupos de arriba no tienen entradas visibles, la sección sale sin plegar y la página abre', function () {
    positionOnlyWith(Role::JefeProyectoDocente, [AcademicLoadPermission::LoadView]);
    AcademicLoad::factory()->for($this->term)->inStatus(LoadStatus::Proposed)->create(['department_id' => $this->sistemas->id]);
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, $this->scope)->create();

    $load = sectionOf(positionMenuOf($jpd, Role::JefeProyectoDocente), WorkSection::CargaSemestre);

    expect($load)->not->toBe([])
        ->and($load['entries'])->not->toBe([])
        ->and($load['fold'])->toBeNull();

    $this->get(route('core.my-position'))->assertOk();
});

it('MN-12: «Resumen» no sale con el menú por puesto (lo cubre «Mi puesto») y el admin lo conserva', function (Role $role) {
    $menu = positionMenuOf(User::factory()->withRole($role, ['campus_id' => $this->campus->id])->create(), $role);

    expect(collect($menu)->flatMap(fn (array $section): array => entryLabels($section['entries']))->all())->not->toContain('Resumen');
})->with([Role::Docente, Role::Alumno]);

it('MN-12: el admin sigue viendo «Resumen» en su menú', function () {
    $admin = User::factory()->withRole(Role::Admin)->create();
    actingAsRole($admin, Role::Admin);
    $labels = [];

    foreach (app(Navigation::class)->visibleByArea(app(Actor::class)) as $area) {
        foreach ($area['groups'] as $group) {
            array_push($labels, ...entryLabels($group['entries']));
        }
    }

    expect($labels)->toContain('Resumen');
});
