<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Models\LoadGroupReview;
use Tests\Support\Staffing\ClosingWorld;

/*
| «Validar la carga» del departamento en el navegador (tarea 1.94): el JPD entra, baja con J a la primera fila, la
| marca con R y el contador pasa de 0 a 1.
*/

beforeEach(function () {
    $this->world = ClosingWorld::create();
    User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create(['username' => '19110050']);
    $this->world->group();
    $this->world->group();
});

it('VC-03: el JPD marca con J y R la primera fila y el contador sube', function () {
    visit(route('login', absolute: false))
        ->resize(1280, 900)
        ->fill('username', '19110050')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate('/validacion/carga/departamento')
        ->assertSeeIn('@review-progress', '0 de 2 revisados')
        ->keys('@validation-table', 'j')
        ->keys('tr[data-row]:focus', 'r')
        ->waitForText('1 de 2 revisados')
        ->assertNoJavaScriptErrors();

    expect(LoadGroupReview::query()->count())->toBe(1);
});

it('el jefe enfocado llega de «Validar la carga» a «Cierre de la carga» por la franja', function () {
    $this->world->head(['username' => '19110060']);

    visit(route('login', absolute: false))
        ->resize(390, 800)
        ->fill('username', '19110060')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate('/validacion/carga/departamento')
        ->waitForText('Lista para cerrar')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->click('Cierre de la carga')
        ->assertPathIs(route('staffing.closing', absolute: false))
        ->assertSee('Cierre de la carga')
        ->assertNoJavaScriptErrors();
});
