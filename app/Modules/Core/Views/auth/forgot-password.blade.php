{{--
    «¿Olvidó su contraseña?» (AC-16; DESIGN.md, "Pantallas de contraseña"): la credencial oficial en la escena del
    login, sin ficha, pide el usuario (nunca el correo). Después de mandar, cuelga el talón «Solicitud recibida» y dice
    siempre lo mismo, exista o no el usuario y pueda o no restablecer por correo. `$minutes` es cuánto vale el enlace.
    Con su envío apagado (D2) no hay formulario: `$unavailable` dice que por ahora no se puede restablecer por correo.
--}}
<x-core::layouts.guest title="Restablecer contraseña" bare>
    <x-core::login.scene>
        <x-core::password.badge printed heading="¿Olvidó su contraseña?" lead="Le mandamos un enlace a su correo institucional para elegir otra.">
            @if ($unavailable)
                <p class="text-[14.5px] text-pretty" role="status" data-testid="forgot-unavailable">{{ $unavailable }}</p>
            @else
            <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-3.5">
                @csrf

                <x-input
                    label="Usuario"
                    name="username"
                    :value="old('username')"
                    error-field="username"
                    hint="Su RFC o su número de control"
                    autocomplete="username"
                    autocapitalize="characters"
                    spellcheck="false"
                    class="uppercase"
                    autofocus
                    required
                />

                <x-button label="Mandar enlace" type="submit" icon="o-envelope" class="btn-primary mt-1 h-12 text-base" />
            </form>
            @endif

            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 self-start py-1 text-[14.5px] underline decoration-base-300 underline-offset-[3px] hover:decoration-current">
                <x-icon name="o-arrow-left" class="h-4 w-4" />Volver a iniciar sesión
            </a>

            @if (session('status') === 'password-reset-link-requested')
                <x-slot:receipt>
                    <x-core::password.receipt title="Solicitud recibida">
                        <p class="mt-2 text-[14.5px] text-pretty" role="status">Si su usuario puede restablecer su contraseña por correo, en unos minutos le llegará un enlace a su correo institucional.</p>
                        <p class="mt-1 text-[13.5px] text-pretty text-neutral">Vence en {{ $minutes }} minutos. Si no llega, revise el correo no deseado o pídale al administrador del sistema que restablezca su contraseña.</p>
                    </x-core::password.receipt>
                </x-slot:receipt>
            @endif
        </x-core::password.badge>
    </x-core::login.scene>
</x-core::layouts.guest>
