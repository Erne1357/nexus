<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\DepartmentHeadFocus;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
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
