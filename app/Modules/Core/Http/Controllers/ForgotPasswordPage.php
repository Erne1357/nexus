<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Jobs\SendPasswordResetLinkJob;
use App\Modules\Core\Notifications\PasswordResetLink;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Core\Support\PasswordResetTokens;
use App\Modules\Core\Support\Username;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «¿Olvidaste tu contraseña?» (AC-16): la pantalla pide el usuario (RFC o número de control), nunca el correo. Al
 * mandarla encola SendPasswordResetLinkJob con lo escrito, sin buscar al usuario, y responde siempre lo mismo: así no
 * delata, ni por la respuesta ni por el tiempo, si el usuario existe o puede restablecer. El límite de solicitudes por
 * usuario y por IP (AC-17) es el limitador `password-reset-link` (FortifyServiceProvider).
 *
 * D2 (confirmada el 11 de diciembre de 2026): con su envío (`core.password_reset_self`) apagado la pantalla lo dice
 * (UNAVAILABLE), sin formulario, y mandarla a mano no encola nada ni crea token.
 */
final class ForgotPasswordPage
{
    public const string UNAVAILABLE = 'Por ahora no se puede restablecer por correo; pide ayuda a tu administrador.';

    public function show(PasswordResetTokens $tokens): View
    {
        return view('core::auth.forgot-password', ['minutes' => $tokens->minutes(), 'unavailable' => ! MailDispatches::enabled(PasswordResetLink::SELF) ? self::UNAVAILABLE : null]);
    }

    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate(['username' => ['required', 'string', 'max:255']]);

        if (! MailDispatches::enabled(PasswordResetLink::SELF)) {
            return redirect()->route('password.request');
        }

        SendPasswordResetLinkJob::dispatch(Username::normalize($validated['username']));

        return redirect()->route('password.request')->with('status', 'password-reset-link-requested');
    }
}
