<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Scheduling: el Inicio con el mapa del campus, el editor de horarios, el tablero de choques, los acuerdos entre departamentos, el re-análisis
| de la carga (tarea 8.2, pantalla), «Reglas de la carga» (1.184: choques configurables y lineamientos) y la pestaña «Paralelos» de la bandeja del departamento (tarea 8.8). Quién entra
| lo decide la página (permisos de Scheduling, InterdepartmentalAgreementPolicy, ParallelsPolicy o RuleSettingPolicy) en mount() y en
| cada método, no la ruta.
*/

/*
| El Inicio (`/`, nombre `home`) es el mapa del campus (tarea 1.24.1): para todo el que tiene sesión, sin permiso propio
| (D6 del usuario, 20 de noviembre de 2026). Lo registra Scheduling porque es el módulo que puede leer a la vez salones,
| docentes y sesiones; ocultar «Carga académica» nunca lo bloquea.
*/
Route::middleware('auth')->group(function () {
    Route::livewire('/', 'scheduling::pages.map')->name('home');
});

Route::middleware('auth')->name('scheduling.')->group(function () {
    Route::livewire('/editor-de-horarios', 'scheduling::pages.schedule-editor')->name('editor');
    Route::livewire('/choques', 'scheduling::pages.conflicts')->name('conflicts');
    Route::livewire('/acuerdos', 'scheduling::pages.agreements')->name('agreements');
    Route::livewire('/paralelos', 'scheduling::pages.parallels')->name('parallels');
    Route::livewire('/reanalisis', 'scheduling::pages.reanalysis')->name('reanalysis');
    Route::livewire('/carga-contra-el-sii', 'scheduling::pages.sii-comparison')->name('sii-comparison');
    Route::livewire('/reglas-de-la-carga', 'scheduling::pages.rules')->name('rules');
});

// Las URL de antes de pasarlas al español (ADR-0045).
LegacyUrlRedirect::from('/scheduling/editor', 'scheduling.editor');
LegacyUrlRedirect::from('/scheduling/conflicts', 'scheduling.conflicts');
LegacyUrlRedirect::from('/scheduling/agreements', 'scheduling.agreements');
LegacyUrlRedirect::from('/scheduling/parallels', 'scheduling.parallels');
LegacyUrlRedirect::from('/scheduling/reanalysis', 'scheduling.reanalysis');
LegacyUrlRedirect::from('/scheduling/rules', 'scheduling.rules');
