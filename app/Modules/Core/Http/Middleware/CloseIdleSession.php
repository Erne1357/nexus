<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Authorization\SessionTimeout;
use App\Modules\Core\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * AC-25: cierra la sesión que pasó más minutos sin actividad que los de su puesto activo, su perfil o el general
 * (SessionTimeout). Guarda en la sesión la hora de la última actividad: cada petición con sesión la renueva, salvo las de
 * fondo, que el navegador marca con `X-Nexus-Passive` (la campana y lo que se repite solo, o la pregunta por el estado de
 * la sesión) porque no son de la persona. Si ya pasó el plazo, cierra la sesión (logout, invalida y nuevo token CSRF),
 * deja la cookie corta con que el login dice por qué volvió (SessionTimeout::COOKIE) y responde: a Livewire, 419 con `X-Nexus-Session-Idle`,
 * que resources/js/app.js atiende llevando al login (como el 419 del cambio de perfil, ActiveRoleHook); a otra petición
 * JSON, 401 con el aviso y la misma cabecera; a las demás, el login.
 *
 * «Recordarme» no salta el cierre (supuesto por confirmar): la sesión dura por lo menos el tope configurable
 * (config/session.php), así que la que vuelve con la cookie de recordar estuvo inactiva más que cualquier plazo, y se
 * cierra igual. Va en el grupo `web` (bootstrap/app.php), justo después de AuthenticateSession.
 */
final class CloseIdleSession
{
    public const string HEADER = 'X-Nexus-Session-Idle';

    public const string PASSIVE_HEADER = 'X-Nexus-Passive';

    public function __construct(private readonly SessionTimeout $timeout) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof User || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $now = now()->getTimestamp();
        $last = $session->get(SessionTimeout::LAST_ACTIVITY);
        $last = is_int($last) ? $last : null;
        $guard = Auth::guard(config('fortify.guard'));

        if ($guard->viaRemember() || ($last !== null && $this->expired($now - $last))) {
            return $this->close($request);
        }

        if ($last === null || ! $request->headers->has(self::PASSIVE_HEADER)) {
            $session->put(SessionTimeout::LAST_ACTIVITY, $now);
        }

        return $next($request);
    }

    /**
     * Si `$idle` segundos sin actividad ya cierran la sesión. Antes del mínimo configurable no lee los parámetros.
     */
    private function expired(int $idle): bool
    {
        return $idle >= SessionTimeout::MIN_MINUTES * 60 && $idle >= $this->timeout->minutes() * 60;
    }

    private function close(Request $request): Response
    {
        Auth::guard(config('fortify.guard'))->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Cookie::queue(SessionTimeout::COOKIE, '1', SessionTimeout::COOKIE_MINUTES);

        if ($request->hasHeader('X-Livewire')) {
            return response('', 419, [self::HEADER => '1']);
        }

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => SessionTimeout::NOTICE], Response::HTTP_UNAUTHORIZED, [self::HEADER => '1']);
        }

        return redirect()->route('login');
    }
}
