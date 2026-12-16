<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;

/*
| Tarea 9b (1.194): en el navegador, del candado de HC-08 al art. 147 en Lineamientos y de vuelta a la regla por el chip
| (RC-03), y un documento sustituido (L1) que no se cuela entre los vigentes.
*/

beforeEach(function () {
    Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    Term::factory()->current()->create(['name' => 'Ene-Jun 2027']);
    User::factory()->admin()->create(['username' => 'admin', 'name' => 'Ana Admin']);
});

function adminOnRules(string $path): mixed
{
    return visit(route('login', absolute: false))
        ->fill('username', 'admin')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate($path);
}

it('RC-03: del candado de HC-08 al art. 147 en Lineamientos y de vuelta a la regla por el chip, sin errores de JavaScript', function () {
    adminOnRules(route('scheduling.rules', absolute: false).'?regla=HC-08')
        ->click('@rule-source-chip')
        ->assertSee('Reglamento Interior de Trabajo del Personal Docente')
        ->assertSee('¿Por qué Nexus')
        ->assertSee('Así lo aplica Nexus')
        ->click('@article-rule-chip-HC-08')
        ->assertPathIs(route('scheduling.rules', absolute: false))
        ->assertSee('Bloquea')
        ->assertNoJavaScriptErrors();
});

it('L1: un documento sustituido se ve «Sustituido» y no deja filtrar como vigente', function () {
    adminOnRules(route('scheduling.rules', absolute: false).'?tab=lineamientos')
        ->click('@validity-superseded')
        ->assertSee('Sustituido')
        // El segmentado se llama «Vigentes»: se revisa que ninguna fila del filtro lleve la insignia «Vigente».
        ->assertScript("(() => { const rows = [...document.querySelectorAll('[data-testid^=guideline-row-]')]; return rows.length > 0 && rows.every(row => ! row.textContent.includes('Vigente')); })()", true)
        ->assertNoJavaScriptErrors();
});

it('RC-03: en un móvil el salto de la regla al artículo y de vuelta deja el detalle a la vista', function () {
    $page = adminOnRules(route('scheduling.rules', absolute: false))
        ->resize(390, 844)
        ->click('@rule-row-HC-08');

    $page->script("document.querySelector('[data-testid=rule-drawer] [data-testid=rule-source-chip]').click()");
    $page->assertSee('Así lo aplica Nexus');

    $page->script("document.querySelector('[data-testid=guideline-drawer] [data-testid=article-rule-chip-HC-08]').click()");
    $page->assertSee('Bloquea')->assertNoJavaScriptErrors();
});
