<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;

/*
| Cuando el navegador no da WebGL (GPU bloqueada, aceleración apagada), el Inicio explica en español por qué no hay
| mapa, qué hacer y el detalle técnico para diagnosticar la máquina con una captura (ADR-0030).
*/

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
        ->assertPathIs('/mi-puesto')
        ->navigate('/')
        ->wait(2)
        ->assertSee('No se pudo mostrar el mapa en 3D en este navegador.')
        ->assertSee('no permite gráficos 3D (WebGL)')
        ->assertSee('Usar aceleración de gráficos cuando esté disponible')
        ->assertSee('GPU bloqueada en la prueba')
        ->assertDontSee('three.js failed to load');
});
