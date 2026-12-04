<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;

/*
| Prueba de humo del mapa real del Inicio (1.24.1, ADR-0030): con el visor 3D encendido el docente ve el mapa y su
| panel, busca y no hay errores de JavaScript.
*/

it('el docente ve el mapa del campus y no hay errores de JavaScript', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110001']);

    visit('/login')
        ->fill('username', '19110001')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->assertPresent('[data-testid="campus-map"]')
        ->assertSee('Mapa del campus')
        ->wait(3)
        ->assertNoJavaScriptErrors();
});

it('sin WebGL el Inicio dice en español por qué no hay mapa, qué hacer y el detalle del navegador', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110003']);

    $page = visit('/login');
    // Un navegador sin WebGL: getContext devuelve null y avisa el motivo, como Chrome con la GPU bloqueada.
    $page->page()->context()->addInitScript(<<<'JS'
        const getContext = HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext = function (type, ...rest) {
            if (!String(type).startsWith('webgl')) return getContext.call(this, type, ...rest);
            this.dispatchEvent(new WebGLContextEvent('webglcontextcreationerror', { statusMessage: 'GPU bloqueada en la prueba' }));
            return null;
        };
        JS);

    $page->fill('username', '19110003')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate('/')
        ->wait(2)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('no permite gráficos 3D (WebGL)')
        ->assertSee('Usar aceleración de gráficos cuando esté disponible')
        ->assertSee('GPU bloqueada en la prueba')
        ->assertDontSee('three.js failed to load');
});
