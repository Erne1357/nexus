<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use Illuminate\Support\Facades\Route;

/*
| Rutas de CatalogValidation: la validación de catálogos del departamento. Quién entra lo decide la página
| (CatalogReviewPolicy) en mount() y en cada método, no la ruta.
*/

Route::middleware('auth')->prefix('validacion/catalogos')->name('catalog-validation.')->group(function () {
    Route::livewire('/', 'catalog-validation::pages.review')->name('review');
    Route::livewire('/planes/{plan}', 'catalog-validation::pages.review-plan')->name('review.plan');
    Route::livewire('/avance', 'catalog-validation::pages.progress')->name('progress');
});

// Las URL de antes de pasarlas al español (ADR-0044).
LegacyUrlRedirect::from('/catalog-validation', 'catalog-validation.review');
LegacyUrlRedirect::from('/catalog-validation/plans/{plan}', 'catalog-validation.review.plan');
LegacyUrlRedirect::from('/catalog-validation/progress', 'catalog-validation.progress');
