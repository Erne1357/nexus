<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Authorization\SessionTimeout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /sesion/estado` (AC-25): cuántos segundos le quedan a la sesión antes de cerrarse por inactividad. El navegador lo
 * pregunta al cumplirse su cuenta regresiva o al volver a la pestaña, con `X-Nexus-Passive` para no renovar el plazo (si
 * otra pestaña lo renovó, sigue contando desde ahí), y sin ella cuando la persona se movió o escribió sin mandar nada al
 * servidor. Lo renueva o cierra la sesión CloseIdleSession, antes de llegar aquí.
 */
final class SessionStatus
{
    public function __invoke(Request $request, SessionTimeout $timeout): JsonResponse
    {
        $last = $request->session()->get(SessionTimeout::LAST_ACTIVITY);

        return response()->json(['remaining' => max(0, $timeout->secondsLeft(is_int($last) ? $last : null))]);
    }
}
