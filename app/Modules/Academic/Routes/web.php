<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Academic: la administración de sus catálogos. Quién entra lo decide la policy de cada
| modelo, no la ruta.
*/

Route::middleware('auth')->name('academic.')->group(function () {
    Route::livewire('/departamentos', 'academic::pages.departments')->name('departments');
    Route::livewire('/carreras', 'academic::pages.careers')->name('careers');
    Route::livewire('/materias', 'academic::pages.subjects')->name('subjects');
    Route::livewire('/equivalencias-de-materias', 'academic::pages.subject-equivalences')->name('subject-equivalences');
    Route::livewire('/planes-de-estudio', 'academic::pages.plans')->name('plans');
    Route::livewire('/planes-de-estudio/{plan}', 'academic::pages.plan')->name('plans.show');
    // «Materias por colocar» de Servicios escolares: la misma lista de planes, abierta con el filtro «Por validar».
    Route::livewire('/materias-por-colocar', 'academic::pages.plans')->name('placements');
});

// Las URL de antes de pasarlas al español (ADR-0044).
LegacyUrlRedirect::from('/academic/departments', 'academic.departments');
LegacyUrlRedirect::from('/academic/careers', 'academic.careers');
LegacyUrlRedirect::from('/academic/subjects', 'academic.subjects');
LegacyUrlRedirect::from('/academic/subject-equivalences', 'academic.subject-equivalences');
LegacyUrlRedirect::from('/academic/plans', 'academic.plans');
LegacyUrlRedirect::from('/academic/plans/{plan}', 'academic.plans.show');
LegacyUrlRedirect::from('/academic/placements', 'academic.placements');
