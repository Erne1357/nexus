<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;

/*
| La pantalla «Reglas de la carga» en el navegador (8c, 1.184): el admin cambia HC-03 con motivo, ve el candado de
| HC-01 en un modal propio (RC-03) y, en pantalla angosta, el detalle abre como cajón.
*/

beforeEach(function () {
    User::factory()->admin()->create(['username' => 'admin', 'name' => 'Ana Admin']);
});

it('RC-01: el admin baja HC-03 a Bloquea con motivo, ve el candado de HC-01 y abre el detalle como cajón en pantalla angosta', function () {
    visit(route('login', absolute: false))
        ->fill('username', 'admin')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate(route('scheduling.rules', absolute: false).'?regla=HC-03')
        ->assertSee('Reglas de la carga')
        ->assertSee('Alumno tipo')
        ->click('[data-testid="state-blocks"]')
        ->assertSee('1 cambio sin guardar')
        ->fill('[data-testid="rule-reason"]', 'Cierra por semestre y no quiere empalmes.')
        ->click('[data-testid="rule-save"]')
        ->assertSee('Cambios guardados')
        ->assertNoJavaScriptErrors()
        ->navigate(route('scheduling.rules', absolute: false).'?regla=HC-01')
        ->waitForText('Candado físico')
        ->click('[data-testid="state-off"]')
        ->assertSee('No se puede apagar HC-01')
        ->click('[data-testid="lock-ok"]')
        ->resize(800, 900)
        ->click('[data-testid="rule-row-HC-02"]')
        ->assertVisible('[data-testid="rule-drawer"]')
        ->assertNoJavaScriptErrors();

    expect(RuleSetting::where('rule', 'HC-03')->first()->state)->toBe(RuleState::Blocks);
});
