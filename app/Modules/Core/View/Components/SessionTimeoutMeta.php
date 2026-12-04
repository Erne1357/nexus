<?php

namespace App\Modules\Core\View\Components;

use App\Modules\Core\Authorization\SessionTimeout;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

/**
 * `<x-session-timeout />` en el `<head>` del layout (AC-25): con sesión, el `<meta name="nexus-session-timeout">` con los
 * segundos sin actividad que aguanta la sesión de quien la ve (SessionTimeout), la URL del estado de la sesión y la del
 * login; resources/js/app.js lleva con eso la cuenta regresiva. Sin sesión no pinta nada.
 */
final class SessionTimeoutMeta extends Component
{
    public function __construct(private readonly SessionTimeout $timeout) {}

    public function shouldRender(): bool
    {
        return Auth::check();
    }

    public function render(): string
    {
        $seconds = $this->timeout->minutes() * 60;

        return '<meta name="nexus-session-timeout" content="'.$seconds.'" data-status-url="'.e(route('core.session.status')).'" data-login-url="'.e(route('login')).'">';
    }
}
