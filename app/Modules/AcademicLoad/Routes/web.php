<?php

use App\Modules\AcademicLoad\Http\Controllers\DownloadPublishedPdf;
use App\Modules\AcademicLoad\Http\Controllers\DownloadStaffExport;
use App\Modules\AcademicLoad\Http\Middleware\RedirectCampusToModality;
use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use Illuminate\Support\Facades\Route;

/*
| Rutas de AcademicLoad: la propuesta de carrera del coordinador, la bandeja del departamento, la demanda por materia
| (tarea 5.7), la precisión de la proyección (tarea 5.9c), las versiones publicadas (tarea 8.10) y la oferta del SII (tarea
| 1.231). Quién entra lo decide
| la página (CareerProposalPolicy, ProposalReviewPolicy, DemandBoardPolicy, ForecastEvaluationPolicy,
| AcademicLoadPolicy, OfferUploadPolicy), no la ruta.
|
| La consulta pública de lo publicado (tarea 4.4) va FUERA del grupo `auth`: la ven alumnos y docentes sin cuenta. Solo
| lee de PublishedScheduleQuery. Los alumnos de un campus comparten IP, por eso el límite es alto (supuesto por confirmar).
| Lo publicado es por modalidad (M1): `/horarios/{periodo}/{modalidad}` con la clave de la modalidad en minúsculas y
| `?campus=` como filtro. Las ligas viejas con la clave de un campus en lugar de la modalidad redirigen a la nueva
| (RedirectCampusToModality).
*/

Route::middleware('auth')->name('academic-load.')->group(function () {
    Route::livewire('/propuesta-de-carrera', 'academic-load::pages.proposal')->name('proposal');
    Route::livewire('/bandeja', 'academic-load::pages.inbox')->name('inbox');
    Route::livewire('/demanda-por-materia', 'academic-load::pages.demand')->name('demand');
    Route::livewire('/precision-de-la-proyeccion', 'academic-load::pages.forecast-accuracy')->name('forecast-accuracy');
    Route::livewire('/versiones-publicadas', 'academic-load::pages.versions')->name('versions');
    Route::livewire('/oferta-del-sii', 'academic-load::pages.sii-offer')->name('sii-offer');
});

Route::middleware('throttle:published-schedule')->prefix('horarios')->name('published.')->group(function () {
    Route::livewire('/', 'academic-load::pages.published.index')->name('index');

    Route::middleware(RedirectCampusToModality::class)->group(function () {
        Route::livewire('/{periodo}/{modalidad}/carrera/{carrera}', 'academic-load::pages.published.semester')->name('semester');
        Route::livewire('/{periodo}/{modalidad}/docente/{docente}', 'academic-load::pages.published.teacher')->name('teacher');
        Route::livewire('/{periodo}/{modalidad}/salon/{salon}', 'academic-load::pages.published.room')->name('room');
    });
});

/*
| La oferta académica del SII que ven los alumnos (tarea 1.232, OF-2): pública y con el mismo límite. No depende de que la
| carga académica esté visible ni publicada.
*/
Route::middleware('throttle:published-schedule')->group(function () {
    Route::livewire('/oferta', 'academic-load::pages.offer')->name('offer.index');
});

/*
| Descargas públicas de los PDF de lo publicado (tarea 4.5), sin sesión: el controlador busca el sujeto en lo publicado
| antes de encolar nada y tiene su propio tope para encolar (DownloadPublishedPdf::ENQUEUES_PER_MINUTE).
*/
Route::middleware(['throttle:published-schedule', RedirectCampusToModality::class])->prefix('horarios/{periodo}/{modalidad}')->name('published.')->group(function () {
    Route::get('/carrera/{carrera}/pdf', [DownloadPublishedPdf::class, 'semester'])->name('semester.pdf');
    Route::get('/docente/{docente}/pdf', [DownloadPublishedPdf::class, 'teacher'])->name('teacher.pdf');
    Route::get('/salon/{salon}/pdf', [DownloadPublishedPdf::class, 'room'])->name('room.pdf');
});

/*
| Exportes del personal de lo publicado (tareas 4.5 y 4.6): PDF por departamento, Excel de la modalidad y SII. Con sesión; el
| permiso de cada uno lo revisa PublishedExportPolicy antes de encolar.
*/
Route::middleware(['auth', 'throttle:published-schedule', RedirectCampusToModality::class])->get('horarios/{periodo}/{modalidad}/exportes/{tipo}', DownloadStaffExport::class)->name('published.export');

// Las URL de antes de pasarlas al español (ADR-0045).
LegacyUrlRedirect::from('/academic-load/proposal', 'academic-load.proposal');
LegacyUrlRedirect::from('/academic-load/inbox', 'academic-load.inbox');
LegacyUrlRedirect::from('/academic-load/demand', 'academic-load.demand');
LegacyUrlRedirect::from('/academic-load/forecast-accuracy', 'academic-load.forecast-accuracy');
LegacyUrlRedirect::from('/academic-load/versions', 'academic-load.versions');
LegacyUrlRedirect::from('/academic-load/sii-offer', 'academic-load.sii-offer');
