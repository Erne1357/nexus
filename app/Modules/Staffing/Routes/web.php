<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use App\Modules\Staffing\Http\Controllers\MyWorkSchedule;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Staffing. Quién entra lo decide cada página con su Policy o sus permisos, no la ruta: la asignación docente
| del jefe (StaffingRankingPolicy; `?grupo=<id>` abre la pantalla con ese grupo, lo usa el tablero de choques), la
| carga por docente del departamento (TeacherTermLoadPolicy), las solicitudes de cambio (tarea 3.11), el cierre de la
| carga y su avance (tareas 4.1 y 4.2) y «Mi espacio» del docente (oferta de sus departamentos y su carga).
*/

Route::middleware('auth')->name('staffing.')->group(function () {
    Route::livewire('/carga-actual', 'staffing::pages.current-load')->name('current-load');
    Route::livewire('/asignacion-docente', 'staffing::pages.assign')->name('assign');
    Route::livewire('/carga-por-docente', 'staffing::pages.teacher-loads')->name('teacher-loads');
    Route::livewire('/solicitudes-de-cambio', 'staffing::pages.change-requests')->name('change-requests');
    Route::livewire('/cierre-de-la-carga', 'staffing::pages.closing')->name('closing');
    Route::livewire('/avance-del-cierre', 'staffing::pages.closing-board')->name('closing-board');
    Route::livewire('/orden-de-seleccion', 'staffing::pages.selection-admin')->name('selection.admin');
    Route::livewire('/validacion/carga/carrera', 'staffing::pages.validation-career')->name('validation.career');
    Route::livewire('/validacion/carga/departamento', 'staffing::pages.validation-department')->name('validation.department');
    Route::livewire('/mi-espacio/oferta', 'staffing::pages.offer')->name('offer');
    Route::livewire('/mi-espacio/mi-carga', 'staffing::pages.my-load')->name('my-load');
    Route::get('/mi-espacio/mi-carga/horario', MyWorkSchedule::class)->name('my-load.schedule');
});

// Las URL de antes de pasarlas al español (ADR-0045).
LegacyUrlRedirect::from('/staffing/carga-actual', 'staffing.current-load');
LegacyUrlRedirect::from('/staffing/assign', 'staffing.assign');
LegacyUrlRedirect::from('/staffing/change-requests', 'staffing.change-requests');
LegacyUrlRedirect::from('/staffing/closing', 'staffing.closing');
LegacyUrlRedirect::from('/staffing/closing-board', 'staffing.closing-board');
LegacyUrlRedirect::from('/staffing/orden-de-seleccion', 'staffing.selection.admin');
