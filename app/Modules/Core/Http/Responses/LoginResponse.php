<?php

namespace App\Modules\Core\Http\Responses;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\CredentialQuery;
use App\Modules\Core\Queries\HomeDestination;
use App\Modules\Core\Queries\PageTrailQuery;
use App\Modules\Core\Rules\AccessRequirements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Respuesta de Fortify al entrar. El formulario de la pantalla de acceso se manda pidiendo JSON (resources/js/login.js,
 * tarea 1.23): la respuesta trae la ficha de la credencial (CredentialQuery, la misma de la banda) para llenarla y
 * llevarla a la banda, la dirección a la que sigue (la que se había pedido o el inicio, como la redirección) y si la
 * siguiente página tiene banda, con su ruta (PageTrailQuery: el área y la pantalla, como las pinta la banda), que ocupa su
 * lugar en la banda de llegada para que la credencial caiga donde estará (#694). Sin banda: con cambio de contraseña
 * pendiente (también el del NIP del SII, AC-12) o con el aviso de privacidad por aceptar (AC-22), porque la siguiente
 * página es la de cambiarla o la del aviso, o si la página no la tiene (una descarga, una página pública, una de otro puesto). Sin JSON redirige como
 * siempre. Quien está en su orden de selección y entra al Inicio llega a la Oferta (SEL-23, HomeDestination); quien entra con otro puesto que no es admin, a «Mi puesto» (MN-12).
 *
 * No guarda estado: el contexto se pide en cada respuesta (Octane).
 */
final class LoginResponse implements LoginResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $target = redirect()->intended(Fortify::redirects('login'));
        $user = $request->user();
        $pending = $user instanceof User
            && (AccessRequirements::mustChangePassword($user) || AccessRequirements::mustAcceptPrivacyNotice($user));

        // SEL-23: llegar al Inicio de quien está en su orden de selección es llegar a la Oferta, para que la banda de
        // llegada caiga en la página que de verdad se abre y no en el mapa del que lo sacaría el redirect. Con una página
        // pedida, o con una pantalla pendiente (contraseña, aviso), no cambia nada.
        if (! $pending && $target->getTargetUrl() === route('home')) {
            $arrival = app(HomeDestination::class)->urlFor(app(Actor::class));
            $target = $arrival === null ? $target : redirect($arrival);

            // MN-12: quien entra con un puesto que no es admin llega a «Mi puesto» (SEL-23 va primero).
            $role = app(Actor::class)->activeRole();

            if ($arrival === null && $role !== null && $role->usesPositionMenu()) {
                $target = redirect()->route('core.my-position');
            }
        }

        if (! $request->wantsJson()) {
            return $target;
        }

        $page = $pending ? null : app(PageTrailQuery::class)->forUrl($target->getTargetUrl(), app(Actor::class));

        return new JsonResponse([
            'redirect' => $target->getTargetUrl(),
            'band' => $page !== null,
            'page' => $page,
            'credential' => app(CredentialQuery::class)->of(app(Actor::class), withPhoto: true),
        ]);
    }
}
