<?php

namespace App\Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

/**
 * Las URL de antes de pasarlas al español (ADR-0044): cada una lleva con 301 a la de su ruta, con los mismos parámetros
 * del camino y toda la consulta, porque hay correos, avisos y marcadores con ellas. Solo GET y HEAD; las rutas viejas no
 * llevan nombre. `Route::permanentRedirect` no sirve: tira la consulta.
 *
 * Una URL vieja con firma válida (la foto del alumno, la invitación de acceso) lleva a la nueva firmada otra vez, con la
 * misma caducidad: la firma cubre el camino, así que la vieja no sirve en la nueva. Con la firma rota o vencida lleva a la
 * nueva sin firmar, y la nueva responde como respondía la vieja; la que pedía `signed` lo pide también en su ruta vieja
 * y responde 403 sin redirigir.
 */
final class LegacyUrlRedirect
{
    /**
     * Registra la URL vieja `$uri` (con los mismos nombres de parámetro que la nueva) hacia la ruta `$name`.
     */
    public static function from(string $uri, string $name): RoutingRoute
    {
        return Route::get($uri, ['uses' => self::class, 'legacy_to' => $name]);
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $route = $request->route();
        $name = $route->getAction('legacy_to');
        // La consulta no pisa los parámetros del camino.
        $parameters = [...$request->query(), ...$route->parameters()];

        if (! $request->hasValidSignature()) {
            return redirect()->route($name, $parameters, 301);
        }

        unset($parameters['signature'], $parameters['expires']);
        $expires = $request->query('expires');

        $url = $expires === null
            ? URL::signedRoute($name, $parameters)
            : URL::temporarySignedRoute($name, Carbon::createFromTimestamp((int) $expires), $parameters);

        return redirect()->to($url, 301);
    }
}
