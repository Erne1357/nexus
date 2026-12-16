<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Faculty: los docentes. Quién entra lo decide TeacherPolicy en cada página, no la ruta.
*/

Route::middleware('auth')->prefix('docentes')->name('faculty.')->group(function () {
    Route::livewire('/', 'faculty::pages.teachers')->name('teachers');
    Route::livewire('/{teacher}', 'faculty::pages.teacher')->name('teachers.show');
    Route::livewire('/{teacher}/disponibilidad', 'faculty::pages.teacher-availability')->name('teachers.availability');
});

// Las URL de antes de pasarlas al español (ADR-0044).
LegacyUrlRedirect::from('/faculty/teachers', 'faculty.teachers');
LegacyUrlRedirect::from('/faculty/teachers/{teacher}', 'faculty.teachers.show');
LegacyUrlRedirect::from('/faculty/teachers/{teacher}/availability', 'faculty.teachers.availability');
