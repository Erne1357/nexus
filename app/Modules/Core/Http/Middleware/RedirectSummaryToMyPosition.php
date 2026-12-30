<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Authorization\Actor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MN-12: el Resumen (`/resumen`) es del admin. Con otro puesto activo la petición va a «Mi puesto» (302), porque depende
 * del puesto activo; el admin y quien no tiene puesto activo siguen en el Resumen. Solo mira la ruta: el componente
 * `core::pages.home` no cambia.
 */
final class RedirectSummaryToMyPosition
{
    public function __construct(private readonly Actor $context) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $role = $this->context->activeRole();

        return $role !== null && $role->usesPositionMenu() ? redirect()->route('core.my-position') : $next($request);
    }
}
