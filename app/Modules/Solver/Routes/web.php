<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Solver: la pantalla de corridas del motor (tarea 6.10). Quién entra lo decide la página (permisos de ver
| corridas y SolverRunPolicy) en mount() y en cada método, no la ruta. La campana (SolverRunFinished) lleva aquí con
| `?corrida=`.
*/

Route::middleware('auth')->name('solver.')->group(function () {
    Route::livewire('/corridas-del-motor', 'solver::pages.runs')->name('runs');
});

// Las URL de antes de pasarlas al español (ADR-0044).
LegacyUrlRedirect::from('/solver/runs', 'solver.runs');
