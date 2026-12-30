<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;

/*
| Ficha del docente en el navegador: alguien de Recursos Humanos entra a Docentes, abre la ficha de un docente,
| agrega una plaza en el modal (CV25) y ve sus horas base del periodo actualizadas. El jefe de Sistemas y
| Computación no abre la ficha de un docente de otro departamento.
*/

beforeEach(function () {
    $this->sc = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    Term::factory()->current()->create(['name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-25', 'ends_on' => '2027-06-11']);
    $this->ana = Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'PRUE000001AB1', 'name' => 'Ana Pérez']);
    TeacherPosition::factory()->for($this->ana)->medioTiempo()->create();

    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])
        ->create(['username' => 'jefe.sc', 'name' => 'Julia Jefa']);
    User::factory()->withRole(Role::Personal, ['org_unit_id' => humanResourcesUnit()->id])->create(['username' => 'rh']);
});

it('CV25: Recursos Humanos abre la ficha, agrega una plaza y ve las horas base actualizadas', function () {
    visit(route('login', absolute: false))
        ->fill('username', 'rh')
        ->fill('password', 'password')
        ->press('Entrar')
        ->navigate(route('faculty.teachers', absolute: false))
        ->click('[data-testid="record-PRUE000001AB1"]')
        ->waitForText('Horas base')
        ->assertPathIs(route('faculty.teachers.show', $this->ana->id, absolute: false))
        ->assertSee('Ana Pérez')
        ->assertScript("document.querySelector('[data-testid=teacher-figures] .font-mono').textContent.trim()", '20 h')
        ->click('[data-testid="tab-plazas"]')
        ->click('[data-testid="add-position"]')
        ->waitForText('Agregar plaza')
        ->select('kind', 'tiempo_completo')
        ->press('Guardar plaza')
        ->waitForText('Plaza agregada')
        ->assertScript("document.querySelector('[data-testid=teacher-figures] .font-mono').textContent.trim()", '60 h')
        ->assertSee('Tiempo completo')
        ->assertNoJavaScriptErrors();

    expect($this->ana->positions()->count())->toBe(2);
});

it('el jefe de SC no abre la ficha de un docente de otro departamento', function () {
    $other = Teacher::factory()->adscribedTo(Department::factory()->create(['code' => 'II']))->create(['name' => 'Beto Ruiz']);

    visit(route('login', absolute: false))
        ->fill('username', 'jefe.sc')
        ->fill('password', 'password')
        ->press('Entrar')
        ->navigate(route('faculty.teachers.show', $other->id, absolute: false))
        ->assertDontSee('Beto Ruiz');
});

it('el admin nombra y termina una jefatura desde la ficha del docente', function () {
    $c2 = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    User::factory()->admin()->create(['username' => 'admin.nexus', 'name' => 'Ana Admin']);

    $page = visit(route('login', absolute: false))
        ->fill('username', 'admin.nexus')
        ->fill('password', 'password')
        ->press('Entrar')
        ->navigate(route('faculty.teachers.show', $this->ana->id, absolute: false))
        ->waitForText('Jefaturas')
        ->resize(1440, 900)
        ->click('[data-testid="add-headship"]')
        ->waitForText('Nombrar jefatura')
        ->select('headKind', 'jefe_proyecto_docente')
        ->select('headDepartmentId', $this->sc->id)
        ->select('headCampusId', $c2->id)
        ->screenshot(filename: 'teacher-headship-appoint-1440')
        ->press('Nombrar')
        ->waitForText('Jefatura nombrada')
        ->waitForText('Vigente')
        ->screenshot(filename: 'teacher-headships-1440')
        ->resize(390, 844)
        ->screenshot(filename: 'teacher-headships-390')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->click('[data-testid^="end-headship-"]')
        ->waitForText('¿Terminar la jefatura')
        ->click('[data-testid="confirm-end-headship"]')
        ->waitForText('Jefatura terminada')
        ->assertNoJavaScriptErrors();

    expect(RoleAssignment::where('role', Role::JefeProyectoDocente)->sole())
        ->campus_id->toBe($c2->id)->valid_to->toDateString()->toBe(today()->toDateString());
});
