<?php

use App\Modules\Academic\Models\Department;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\DepartmentHeadFocus;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Navigation\RecentPages;
use App\Modules\Faculty\Models\Teacher;
use Livewire\Livewire;

/*
| El enfoque del jefe de departamento (MN-08, tarea 1.97): con su perfil activo de jefe de departamento no ve las áreas
| de Recursos humanos ni de Servicios escolares, en el menú, el buscador, los atajos de Inicio ni las páginas recientes.
| Solo se oculta: las pantallas abren por su enlace (la validación de catálogos las enlaza). Sus otros perfiles y el admin
| no cambian.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->sc = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->campus->id, 'department_id' => $this->sc->id])
        ->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
});

/**
 * @return list<string>
 */
function focusLabels(): array
{
    return array_map(fn (NavigationItem $item): string => $item->label, app(Navigation::class)->visibleTo(app(Actor::class)));
}

function handBuiltFocusNavigation(): Navigation
{
    return new Navigation([
        new NavigationItem('Docentes', 'home', 'o-users', NavigationArea::RecursosHumanos),
        new NavigationItem('Alumnos', 'home', 'o-academic-cap', NavigationArea::ServiciosEscolares),
        new NavigationItem('Avisos', 'home', 'o-bell', NavigationArea::Academico),
    ]);
}

describe('MN-08: menú y buscador', function () {
    beforeEach(fn () => departmentHeadFocus(false));

    it('MN-08: con el perfil de jefe de departamento no ve Recursos humanos ni Servicios escolares', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        $areas = array_map(fn (array $area): NavigationArea => $area['area'], app(Navigation::class)->visibleByArea(app(Actor::class)));

        expect(focusLabels())->not->toContain('Docentes', 'Alumnos', 'Materias por colocar')
            ->and($areas)->not->toContain(NavigationArea::RecursosHumanos, NavigationArea::ServiciosEscolares);
    });

    it('MN-08: el recorte es por área, no por entrada: las demás entradas del jefe siguen', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        $labels = array_map(fn (NavigationItem $item): string => $item->label, handBuiltFocusNavigation()->visibleTo(app(Actor::class)));

        expect($labels)->toBe(['Avisos']);
    });

    it('MN-08: el otro perfil del mismo usuario y el admin sí las ven', function () {
        actingAsRole($this->jefe, Role::Docente);
        $asTeacher = array_map(fn (NavigationItem $item): string => $item->label, handBuiltFocusNavigation()->visibleTo(app(Actor::class)));

        $this->actingAs(User::factory()->admin()->create());

        expect($asTeacher)->toEqualCanonicalizing(['Docentes', 'Alumnos', 'Avisos'])
            ->and(focusLabels())->toContain('Docentes', 'Alumnos', 'Materias por colocar');
    });

    it('MN-08: DepartmentHeadFocus solo aplica al perfil activo de jefe de departamento', function () {
        $item = new NavigationItem('Docentes', 'home', 'o-users', NavigationArea::RecursosHumanos);
        $focus = app(DepartmentHeadFocus::class);

        actingAsRole($this->jefe, Role::JefeDepartamento);
        expect($focus->appliesTo(app(Actor::class)))->toBeTrue()->and($focus->hides(app(Actor::class), $item))->toBeTrue();

        app()->forgetScopedInstances();
        actingAsRole($this->jefe, Role::Docente);
        expect($focus->appliesTo(app(Actor::class)))->toBeFalse()->and($focus->hides(app(Actor::class), $item))->toBeFalse();
    });
});

describe('MN-08: atajos de Inicio y páginas recientes', function () {
    beforeEach(fn () => departmentHeadFocus(false));

    it('MN-08: los atajos de Inicio del jefe no llevan «Materias por colocar»', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);

        Livewire::test('core::pages.home')->assertDontSee('Materias por colocar');
    });

    it('MN-08: las páginas recientes no anotan una pantalla de un área oculta', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        app(RecentPages::class)->remember('faculty.teachers', '/teachers');

        expect(app(RecentPages::class)->last(NavigationArea::RecursosHumanos))->toBeNull();

        $this->actingAs(User::factory()->admin()->create());
        app()->forgetScopedInstances();
        app(RecentPages::class)->remember('faculty.teachers', '/teachers');

        expect(app(RecentPages::class)->last(NavigationArea::RecursosHumanos))->not->toBeNull();
    });
});

describe('MN-08: solo se oculta, las rutas abren', function () {
    it('MN-08: la ficha del docente abre por su enlace al jefe de su departamento, con su banda', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sc)->create(['name' => 'Ana Pérez']);

        actingAsRole($this->jefe, Role::JefeDepartamento)
            ->get(route('faculty.teachers.show', $teacher->id))->assertOk()->assertSee('Ana Pérez');
    });
});

/*
| El jefe enfocado en validar (MN-09, tarea 1.98): con `core.department_heads_focused` (encendido por omisión) el jefe de
| departamento ve en el menú solo Mi espacio, Validar catálogos y la validación de la carga de su departamento
| (`staffing.validation.department`). Apagado, vuelve lo de MN-08. Solo se oculta: las rutas abren.
*/
describe('MN-09: el jefe enfocado', function () {
    beforeEach(function () {
        $term = Term::factory()->current()->create();
        CatalogReview::factory()->for($term)->create(['department_id' => $this->sc->id]);
    });

    it('MN-09: el jefe ve solo Mi espacio y Validar catálogos, sin Materias ni la carga, aunque ella y su etapa estén encendidas', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        $labels = focusLabels();
        $areas = array_map(fn (array $area): NavigationArea => $area['area'], app(Navigation::class)->visibleByArea(app(Actor::class)));

        expect($labels)->toContain('Resumen', 'Validar catálogos')
            ->and($labels)->not->toContain('Materias', 'Docentes', 'Alumnos', 'Avisos')
            ->and($areas)->toEqualCanonicalizing([NavigationArea::MiEspacio, NavigationArea::Academico]);
    });

    it('MN-09: en Académico solo quedan Validar catálogos y Validar la carga (VC-03)', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        $academico = array_map(fn (NavigationItem $item): string => $item->label, array_filter(app(Navigation::class)->visibleTo(app(Actor::class)), fn (NavigationItem $item): bool => $item->area === NavigationArea::Academico));

        expect(array_values($academico))->toBe(['Validar catálogos', 'Validar la carga']);
    });

    it('MN-09: los atajos de Inicio del jefe enfocado no llevan la carga ni Materias', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);

        Livewire::test('core::pages.home')->assertDontSee('Materias por colocar')->assertDontSee('Asignación docente');
    });

    it('MN-09: con el parámetro apagado, el jefe vuelve a ver lo de su puesto, sin Recursos humanos ni Servicios escolares (MN-08)', function () {
        departmentHeadFocus(false);
        actingAsRole($this->jefe, Role::JefeDepartamento);

        expect(focusLabels())->toContain('Materias', 'Validar catálogos', 'Resumen')
            ->and(focusLabels())->not->toContain('Docentes', 'Alumnos', 'Materias por colocar');
    });

    it('MN-09: el docente del mismo usuario, el admin y el JPD no cambian', function () {
        $jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->campus->id, 'department_id' => $this->sc->id])->create();
        $before = (function () use ($jpd): array {
            actingAsRole($jpd, Role::JefeProyectoDocente);

            return focusLabels();
        })();
        departmentHeadFocus(false);
        app()->forgetScopedInstances();
        actingAsRole($jpd, Role::JefeProyectoDocente);
        $off = focusLabels();

        departmentHeadFocus(true);
        app()->forgetScopedInstances();
        actingAsRole($this->jefe, Role::Docente);
        $asTeacher = focusLabels();
        app()->forgetScopedInstances();
        departmentHeadFocus(false);
        actingAsRole($this->jefe, Role::Docente);
        $teacherOff = focusLabels();

        departmentHeadFocus(true);
        app()->forgetScopedInstances();
        $this->actingAs(User::factory()->admin()->create());

        expect($before)->toBe($off)
            ->and($asTeacher)->toBe($teacherOff)
            ->and(focusLabels())->toContain('Materias', 'Docentes', 'Alumnos', 'Validación de catálogos');
    });

    it('MN-09: la validación de la carga del departamento (staffing.validation.department) queda a la vista del jefe enfocado', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        $focus = app(DepartmentHeadFocus::class);
        $actor = app(Actor::class);

        expect(DepartmentHeadFocus::FOCUS_ROUTES)->toBe(['catalog-validation.review', 'staffing.validation.department'])
            ->and($focus->hides($actor, new NavigationItem('Validar la carga', 'staffing.validation.department', 'o-check', NavigationArea::CargaAcademica)))->toBeFalse()
            ->and($focus->hides($actor, new NavigationItem('Materias', 'academic.subjects', 'o-book-open', NavigationArea::Administracion)))->toBeTrue()
            ->and($focus->hides($actor, new NavigationItem('Resumen', 'core.summary', 'o-home', NavigationArea::MiEspacio)))->toBeFalse();
    });

    it('MN-09: el valor del parámetro se lee una vez por petición y se olvida al cambiar', function () {
        actingAsRole($this->jefe, Role::JefeDepartamento);
        $focus = app(DepartmentHeadFocus::class);

        expect($focus->isFocused())->toBeTrue();

        Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => DepartmentHeadFocus::SETTING, 'value' => false]);
        expect($focus->isFocused())->toBeTrue();

        $focus->forget();
        expect($focus->isFocused())->toBeFalse();
    });

    it('MN-09: el enfoque es solo para el jefe de departamentos académicos: el de un departamento que no es académico conserva su menú, salvo MN-08', function () {
        $office = OrgUnit::factory()->create([
            'code' => 'COM', 'name' => 'Departamento de Comunicación y Difusión', 'kind' => OrgUnitKind::Departamento,
            'parent_id' => app(OrgTree::class)->idOf(OrgTree::ROOT),
        ]);
        $head = User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => $office->id])->create();

        actingAsRole($head, Role::JefeDepartamento);
        $focused = focusLabels();
        expect(app(DepartmentHeadFocus::class)->headsOnlyAcademicDepartments(app(Actor::class)))->toBeFalse();

        departmentHeadFocus(false);
        app()->forgetScopedInstances();
        actingAsRole($head, Role::JefeDepartamento);

        expect($focused)->toBe(focusLabels())
            ->and($focused)->not->toContain('Docentes', 'Alumnos', 'Materias por colocar');

        app()->forgetScopedInstances();
        actingAsRole($this->jefe, Role::JefeDepartamento);
        expect(app(DepartmentHeadFocus::class)->headsOnlyAcademicDepartments(app(Actor::class)))->toBeTrue();
    });

    it('MN-09: solo se oculta: la ficha del docente y la lista de materias abren por su enlace al jefe enfocado', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sc)->create(['name' => 'Ana Pérez']);

        actingAsRole($this->jefe, Role::JefeDepartamento)
            ->get(route('faculty.teachers.show', $teacher->id))->assertOk()->assertSee('Ana Pérez');
        actingAsRole($this->jefe, Role::JefeDepartamento)
            ->get(route('academic.subjects'))->assertOk();
    });
});
