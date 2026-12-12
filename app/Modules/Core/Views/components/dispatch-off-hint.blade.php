{{--
    El aviso de un botón o enlace cuyo envío de correo está apagado (D2, confirmada el 11 de diciembre de 2026; CE-03):
    «Envío apagado en Correos y colas» y, solo para quien ve el registro de correos (MailLogPolicy::viewAny), el enlace a
    «Correos y colas» para encenderlo. Quien no ve la pestaña lee el aviso sin enlace. `text` cambia la frase cuando la
    pantalla es pública («¿Olvidaste tu contraseña?»: sin pestaña ni enlace, `public`). Quien lo pone ya sabe, por un
    booleano de su componente, que el envío está apagado; este componente no consulta el envío. Los atributos (un
    `data-testid`, clases) pasan al contenedor.
--}}
@props(['text' => 'Envío apagado en Correos y colas', 'public' => false])
<span {{ $attributes->class('flex flex-wrap items-center gap-x-1.5 text-xs text-neutral') }} data-dispatch-off>
    <span>{{ $text }}</span>
    @if (! $public)
        @can('viewAny', \App\Modules\Core\Models\MailLog::class)
            <a href="{{ route('core.mail-and-queues') }}" class="link underline-offset-2" data-testid="dispatch-off-link">Ver envíos</a>
        @endcan
    @endif
</span>
