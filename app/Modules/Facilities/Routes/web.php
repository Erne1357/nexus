<?php

use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use App\Modules\Facilities\Http\Controllers\CampusMapDraft;
use App\Modules\Facilities\Http\Controllers\CampusMapPublication;
use App\Modules\Facilities\Http\Controllers\MapPhoto;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Facilities: la administración de edificios y salones, y la publicación del mapa del campus. Quién entra a
| cada página lo decide la policy de cada modelo, no la ruta.
*/

Route::middleware('auth')->name('facilities.')->group(function () {
    Route::livewire('/edificios', 'facilities::pages.buildings')->name('buildings');
    Route::livewire('/salones', 'facilities::pages.rooms')->name('rooms');
    Route::livewire('/editor-del-mapa', 'facilities::pages.map-editor')->name('map');
    Route::get('/editor-del-mapa/borrador.json', CampusMapDraft::class)->name('map.draft');
});

// La publicación del mapa que lee el visor (MP-05): la ve todo el que tiene sesión, como el Inicio. El hash va en la
// dirección para que el navegador la guarde para siempre.
Route::get('/mapa/{hash}.json', CampusMapPublication::class)
    ->middleware('auth')
    ->where('hash', '[a-f0-9]{16}')
    ->name('facilities.map.publication');

// La foto de un elemento del mapa: con sesión, y la versión va en la dirección para que el navegador la guarde para siempre.
Route::get('/mapa/foto/{element}/{version}', MapPhoto::class)
    ->middleware('auth')
    ->where('version', '\d{14}')
    ->name('facilities.map.photo');

// Las URL de antes de pasarlas al español (ADR-0044).
LegacyUrlRedirect::from('/facilities/buildings', 'facilities.buildings');
LegacyUrlRedirect::from('/facilities/rooms', 'facilities.rooms');
LegacyUrlRedirect::from('/facilities/map', 'facilities.map');
LegacyUrlRedirect::from('/facilities/map/draft.json', 'facilities.map.draft');
