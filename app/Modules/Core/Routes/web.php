<?php

use App\Modules\Core\Http\Controllers\AcceptPrivacyNoticePage;
use App\Modules\Core\Http\Controllers\AccessInvitationPage;
use App\Modules\Core\Http\Controllers\ChangePasswordPage;
use App\Modules\Core\Http\Controllers\ForgotPasswordPage;
use App\Modules\Core\Http\Controllers\LegacyUrlRedirect;
use App\Modules\Core\Http\Controllers\MicrosoftMailCallback;
use App\Modules\Core\Http\Controllers\ResetPasswordPage;
use App\Modules\Core\Http\Controllers\SessionStatus;
use App\Modules\Core\Http\Controllers\StaffPhoto;
use App\Modules\Core\Http\Middleware\RedirectSummaryToMyPosition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Rutas de Core. El login, el logout y `PUT /user/password` los registra Fortify
| (config/fortify.php); aquí, la invitación de acceso, el restablecimiento de contraseña por correo, la página «Resumen» (el Inicio de antes), la pantalla de cambio de contraseña y la lista de notificaciones, el CRUD de
| Campus, el de Modalidades, el de Periodos, la ficha de un periodo, «Personas y puestos» con su ficha y el Organigrama. Quién entra a cada página lo decide la página con su policy, no la ruta.
*/

/*
| El enlace de la invitación de acceso (AC-08): el GET muestra el formulario para elegir la contraseña y el POST, al
| mismo enlace firmado, activa el acceso con ella. Sirve con o sin sesión (en una computadora compartida puede haber otra
| abierta); al activar, inicia la del invitado. La firma la revisa AccessInvitationPage, que responde igual a todo
| enlace que no sirve. El límite es por IP y holgado, porque una red del Tec sale por una sola IP y las invitaciones
| salen juntas al validar.
*/
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/acceso/{user}/{hash}', [AccessInvitationPage::class, 'show'])->name('access.accept');
    Route::post('/acceso/{user}/{hash}', [AccessInvitationPage::class, 'accept'])->name('access.accept.store');
});

/*
| «¿Olvidaste tu contraseña?» por el correo institucional (AC-16 a AC-18): pedir el enlace (con el usuario, no el correo)
| y, con el enlace, elegir la contraseña nueva; el GET del enlace solo muestra el formulario. Como el de la invitación,
| sirve con o sin sesión y no inicia ninguna. Pedir el enlace tiene su límite por usuario y por IP
| (`password-reset-link`, FortifyServiceProvider); lo demás, el mismo límite holgado por IP.
*/
Route::post('/recuperar-contrasena', [ForgotPasswordPage::class, 'send'])->middleware('throttle:password-reset-link')->name('password.email');

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/recuperar-contrasena', [ForgotPasswordPage::class, 'show'])->name('password.request');
    Route::get('/restablecer-contrasena', [ResetPasswordPage::class, 'show'])->name('password.reset');
    Route::post('/restablecer-contrasena', [ResetPasswordPage::class, 'update'])->name('password.update');
});

/*
| El aviso de privacidad del TecNM (AC-23, tarea 1.65): página pública, sin sesión, con el mismo tope holgado que la
| consulta de lo publicado (240 por minuto por usuario con sesión o por IP sin ella), porque los alumnos de un campus
| comparten IP. EnsurePasswordIsChanged la deja ver a quien todavía debe cambiar su contraseña.
*/
Route::view('/aviso-de-privacidad', 'core::privacy-notice.show')->middleware('throttle:240,1')->name('privacy-notice');

Route::middleware('auth')->group(function () {
    // La foto vigente de una persona (CO-04): solo con la URL firmada que arma StaffPhotoUrl y vence a las 2 horas.
    Route::get('/personal/{user}/foto/{version}', StaffPhoto::class)->middleware('signed')->name('core.staff-photo');
    Route::get('/personal/{user}/foto/{version}/mini', StaffPhoto::class)->middleware('signed')->defaults('size', 'mini')->name('core.staff-photo-mini');
    // El Inicio (`/`, nombre `home`) es el mapa del campus y lo registra Scheduling (tarea 1.24.1); lo que era el Inicio
    // —saludo, bloque del puesto, calendario y tarjetas— queda como «Resumen» en Mi espacio.
    Route::livewire('/resumen', 'core::pages.home')->middleware(RedirectSummaryToMyPosition::class)->name('core.summary');
    // «Mi puesto» (1.203, MN-12): la llegada de quien no es admin; con el admin activo redirige al Resumen y viceversa.
    Route::livewire('/mi-puesto', 'core::pages.my-position')->name('core.my-position');
    Route::get('/cambiar-contrasena', ChangePasswordPage::class)->name('user-password.edit');
    // AC-25: cuánto le queda a la sesión antes de cerrarse por inactividad; lo pregunta el navegador (resources/js/app.js).
    Route::get('/sesion/estado', SessionStatus::class)->name('core.session.status');
    // AC-22: la pantalla «Aviso de privacidad» del alumno que no ha aceptado la versión vigente (EnsurePrivacyNoticeAccepted).
    Route::get('/aviso-de-privacidad/aceptar', [AcceptPrivacyNoticePage::class, 'show'])->name('privacy-notice.accept');
    Route::post('/aviso-de-privacidad/aceptar', [AcceptPrivacyNoticePage::class, 'accept'])->name('privacy-notice.accept.store');
    Route::livewire('/campus', 'core::pages.campuses')->name('core.campuses');
    Route::livewire('/modalidades', 'core::pages.modalities')->name('core.modalities');
    Route::livewire('/notificaciones', 'core::pages.notifications')->name('core.notifications');
    Route::livewire('/periodos', 'core::pages.terms')->name('core.terms');
    Route::livewire('/periodos/{term}', 'core::pages.term')->name('core.terms.show');
    Route::livewire('/personas', 'core::pages.people')->name('core.people');
    Route::livewire('/personas/{user}', 'core::pages.person')->name('core.people.show');
    Route::livewire('/organigrama', 'core::pages.org-chart')->name('core.org-chart');
    // Panel de configuración (1.22): cada paquete agrega sus rutas debajo de su marca, con el prefijo /configuracion.
    // 1.22-B Puestos y permisos
    Route::livewire('/configuracion/puestos-y-permisos', 'core::pages.permissions')->name('core.permissions');
    // 1.22-D Bitácora
    Route::livewire('/configuracion/bitacora', 'core::pages.activity')->name('core.activity');
    // 1.22-E Avisos y atajos del login
    Route::livewire('/configuracion/avisos-y-atajos', 'core::pages.login-content')->name('core.login-content');
    // 1.22-F Parámetros
    Route::livewire('/configuracion/parametros', 'core::pages.settings')->name('core.settings');
    // 1.22-G Correos y colas
    Route::livewire('/configuracion/correos-y-colas', 'core::pages.mail-and-queues')->name('core.mail-and-queues');

    // Buzones de puesto (CE-02, tarea 1.63): solo el admin.
    Route::livewire('/configuracion/buzones-de-puesto', 'core::pages.position-mailboxes')->name('core.position-mailboxes');
    // 1.29 El regreso de Microsoft al conectar la cuenta de envío (Redirect URI de la app de Azure; ADR-0032).
    Route::get('/configuracion/correo/microsoft/callback', MicrosoftMailCallback::class)->name('core.mail-connection.callback');
});

/*
| Las URL de antes de pasarlas al español (ADR-0045). Solo GET: los formularios se arman con route(). La invitación vieja
| con firma válida lleva a la nueva firmada otra vez; con la firma rota, a la nueva sin firmar, que muestra el enlace cerrado.
*/
LegacyUrlRedirect::from('/access/{user}/{hash}', 'access.accept');
LegacyUrlRedirect::from('/forgot-password', 'password.request');
LegacyUrlRedirect::from('/reset-password', 'password.reset');
LegacyUrlRedirect::from('/user/password', 'user-password.edit');
LegacyUrlRedirect::from('/notifications', 'core.notifications');
LegacyUrlRedirect::from('/terms', 'core.terms');
LegacyUrlRedirect::from('/terms/{term}', 'core.terms.show');
LegacyUrlRedirect::from('/people', 'core.people');
LegacyUrlRedirect::from('/people/{user}', 'core.people.show');
LegacyUrlRedirect::from('/org-chart', 'core.org-chart');

/*
| Reemplaza la ruta con la que MaryUI guarda en la sesión si la barra lateral está colapsada: la
| suya guarda cualquier texto y <x-main> lo imprime dentro de x-data, donde Alpine lo ejecuta. Esta
| solo guarda 'true' o 'false'. Se registra después que la de MaryUI (los paquetes arrancan antes
| que los módulos), así que la sustituye con el mismo método, URI y nombre.
*/
Route::prefix(config('mary.route_prefix'))->get('/mary/toogle-sidebar', function (Request $request): void {
    $request->session()->put('mary-sidebar-collapsed', $request->boolean('collapsed') ? 'true' : 'false');
})->name('mary.toogle-sidebar');
