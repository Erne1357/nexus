<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use App\Modules\Imports\Http\Controllers\DownloadBatchErrors;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Imports: el asistente de importación y la descarga de errores de un lote. Quién entra a cada una lo decide su policy (ImportBatchPolicy), no la ruta.
*/

Route::middleware('auth')->prefix('importaciones')->name('imports.')->group(function () {
    Route::livewire('/', 'imports::pages.import-wizard')->name('wizard');
    Route::livewire('/alumnos-y-kardex-del-sii', 'imports::pages.sii-students')->name('sii-students');
    Route::get('/lotes/{batch}/errores', DownloadBatchErrors::class)->name('batch-errors');
});

// Las URL de antes de pasarlas al español (ADR-0045).
LegacyUrlRedirect::from('/imports', 'imports.wizard');
LegacyUrlRedirect::from('/imports/batches/{batch}/errors', 'imports.batch-errors');
