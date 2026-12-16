<?php

use App\Modules\Academic\Enums\SubjectKind;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\User;

/*
| CRUD de Materias en el navegador: el admin entra por el menú, da de alta una materia y la edita
| desde la UI. Materias es de Administración › Catálogos: se llega abriendo el menú con la liebre.
*/

beforeEach(function () {
    $this->sis = Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación']);
    Subject::factory()->create(['code' => 'ACF-0901', 'name' => 'Cálculo Diferencial', 'department_id' => $this->sis->id]);
    User::factory()->admin()->create(['username' => 'admin', 'name' => 'Ana Admin']);
});

it('el admin da de alta una materia y luego la edita desde la UI', function () {
    $page = visit(route('login', absolute: false))
        ->fill('username', 'admin')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->click('@hare')
        ->click('#nexus-menu a[data-label="Materias"]')
        ->assertPathIs(route('academic.subjects', absolute: false))
        ->assertSee('Cálculo Diferencial')
        ->press('Nueva materia')
        ->fill('code', 'scd-1003')
        ->fill('name', 'Arquitectura de Computadoras')
        ->select('department_id', $this->sis->id)
        ->fill('theory_hours', '2')
        ->fill('practice_hours', '3')
        ->fill('credits', '5')
        ->select('kind', 'especialidad')
        ->press('Guardar')
        ->waitForText('Materia creada')
        ->assertSee('Arquitectura de Computadoras')
        ->assertNoJavaScriptErrors();

    expect(Subject::where('code', 'SCD-1003')->sole())
        ->name->toBe('Arquitectura de Computadoras')
        ->credits->toBe(5)
        ->kind->toBe(SubjectKind::Especialidad);

    $page->click('@edit-SCD-1003')
        ->assertValue('code', 'SCD-1003')
        ->fill('credits', '6')
        ->press('Guardar')
        ->waitForText('Materia actualizada')
        ->assertSee('2-3-6')
        ->assertNoJavaScriptErrors();

    expect(Subject::where('code', 'SCD-1003')->sole()->credits)->toBe(6);
});

it('en el celular los filtros ocupan todo el ancho y sus marcadores se leen completos', function () {
    Department::factory()->create(['name' => 'Ciencias Económico-Administrativas']);

    $page = visit(route('login', absolute: false))
        ->fill('username', 'admin')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate(route('academic.subjects', absolute: false))
        ->resize(390, 844);

    $page->screenshot(filename: 'subjects-390')
        ->assertScript("[...document.querySelectorAll('select[aria-label]')].every(s => s.scrollWidth <= s.clientWidth + 1 && s.getBoundingClientRect().width > 300)", true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
});
