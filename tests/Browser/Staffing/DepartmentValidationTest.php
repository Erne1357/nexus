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
    visit('/login')
        ->resize(1280, 900)
        ->fill('username', '19110050')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/validacion/carga/departamento')
        ->assertSeeIn('@review-progress', '0 de 2 grupos revisados')
        ->keys('@validation-table', 'j')
        ->keys('tr[data-row]:focus', 'r')
        ->waitForText('1 de 2 grupos revisados')
        ->assertNoJavaScriptErrors();

    expect(LoadGroupReview::query()->count())->toBe(1);
});

it('1.225: a 1280×720 el panel y el botón de validar quedan a la vista y a 390 px no hay scroll horizontal', function () {
    $this->world->head(['username' => '19110060']);

    $page = visit('/login')
        ->resize(1280, 720)
        ->fill('username', '19110060')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/validacion/carga/departamento')
        ->waitForText('Tu validación')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertScript('(() => { const r = document.querySelector("[data-testid=validate]").getBoundingClientRect(); return r.right <= window.innerWidth && r.bottom <= window.innerHeight; })()');

    $page->resize(390, 800)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertNoJavaScriptErrors();
});
