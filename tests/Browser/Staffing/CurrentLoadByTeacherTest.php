<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use Tests\Support\Staffing\AssignmentWorld;

/*
| «Carga actual» agrupada por docente en el navegador: el jefe cambia a «Por profesor», pliega y despliega una sección,
| usa «Expandir todos», abre «Editar grupo» y no hay desborde horizontal a 390 px. Nombres ficticios.
*/

beforeEach(function () {
    departmentHeadFocus(false);

    $world = AssignmentWorld::create();
    $isc = $world->career('ISC');
    $poo = $world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $redes = $world->subject('SCD-1021', 'Redes de Computadoras Avanzadas para Sistemas Distribuidos y Móviles');
    $ana = $world->teacher('Ana Ruiz');
    $bea = $world->teacher('María Guadalupe Hernández Valenzuela de la Cruz');
    $this->first = $world->group($poo, $isc, 'D', 2, [[1, '10:00', '11:00']], ['teacher_id' => $ana->id]);
    $this->second = $world->group($redes, $isc, 'H', 5, [[5, '16:00', '18:00']], ['teacher_id' => $bea->id]);
    $this->third = $world->group($poo, $isc, 'G', 2, [[2, '13:00', '15:00']]);
    User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create(['username' => '19110070']);
});

it('«Por profesor»: el jefe pliega y despliega secciones, abre «Editar grupo» y no hay desborde a 390 px', function () {
    visit(route('login', absolute: false))
        ->resize(1280, 900)
        ->fill('username', '19110070')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate(route('staffing.current-load', absolute: false))
        ->assertSee('Agrupar')
        ->click('[data-testid="view-teacher"]')
        ->waitForText('2 docentes con carga')
        ->assertVisible('[data-group="'.$this->first->id.'"]')
        ->assertMissing('[data-group="'.$this->second->id.'"]')
        // Con una búsqueda activa todas las secciones se abren, aunque ya estuvieran en la página y la primera se haya plegado.
        ->click('[data-teacher-section="'.$this->first->teacher_id.'"] h2 button')
        ->assertMissing('[data-group="'.$this->first->id.'"]')
        ->type('[data-testid="current-load-search"]', 'scc-1013')
        ->wait(1)
        ->assertVisible('[data-group="'.$this->first->id.'"]')
        ->assertVisible('[data-group="'.$this->third->id.'"]')
        ->type('[data-testid="current-load-search"]', '')
        ->wait(1)
        ->assertVisible('[data-group="'.$this->first->id.'"]')
        ->assertMissing('[data-group="'.$this->third->id.'"]')
        ->click('[data-teacher-section="'.$this->first->teacher_id.'"] h2 button')
        ->assertMissing('[data-group="'.$this->first->id.'"]')
        ->click('Expandir todos')
        ->assertVisible('[data-group="'.$this->first->id.'"]')
        ->assertVisible('[data-group="'.$this->second->id.'"]')
        ->screenshot(filename: 'current-load-by-teacher-desktop')
        ->click('[data-group="'.$this->first->id.'"] [data-testid="open-group"]')
        ->waitForText('Salón para todas las sesiones')
        ->assertNoJavaScriptErrors()
        ->navigate(route('staffing.current-load', absolute: false).'?vista=profesor')
        ->click('Expandir todos')
        ->resize(390, 844)
        ->screenshot(filename: 'current-load-by-teacher-390')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertNoJavaScriptErrors();
});
