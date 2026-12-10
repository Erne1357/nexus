{{--
    Activar el acceso con la invitación (AC-08), con la credencial de las pantallas de contraseña (tarea 1.30; DESIGN.md,
    "Pantallas de contraseña"), como el primer acceso y el restablecimiento: la credencial provisional cuelga en la escena
    del login con el nombre y el usuario en la ficha, y se imprime con cada requisito de la contraseña nueva (los del
    restablecimiento: aquí no se pide la actual). Con `$action`, el enlace sirve y el formulario se manda al mismo enlace
    firmado; el usuario va en un campo de texto escondido con `autocomplete="username"` para que el administrador de
    contraseñas del navegador la guarde con el usuario correcto. Sin `$action`, el enlace no sirve: la credencial se
    queda provisional, «Sin validez», y la página no dice por qué.
--}}
<x-core::layouts.guest title="Activar tu acceso" bare>
    <x-core::login.scene>
        @if ($action)
            <x-core::password.badge
                :credential="['name' => $name, 'username' => $username]"
                :requirements="\App\Modules\Core\Support\PasswordRequirements::forReset()"
                heading="Activa tu acceso"
                lead="Elige tu contraseña: con ella y tu usuario entras a Nexus desde hoy."
            >
                <form method="POST" action="{{ $action }}" class="flex flex-col gap-3.5" x-on:input="check($el)">
                    @csrf
                    <input type="text" name="username" value="{{ $username }}" autocomplete="username" readonly tabindex="-1" aria-hidden="true" class="sr-only">

                    <x-password label="Contraseña" name="password" error-field="password" autocomplete="new-password" autocapitalize="none" autocorrect="off" spellcheck="false" right autofocus required />
                    <x-password label="Confirma tu contraseña" name="password_confirmation" error-field="password_confirmation" autocomplete="new-password" autocapitalize="none" autocorrect="off" spellcheck="false" right required />

                    <x-core::password.requirements :requirements="\App\Modules\Core\Support\PasswordRequirements::forReset()" />

                    <x-button label="Activar mi acceso" type="submit" class="btn-primary mt-1 h-12 text-base" x-bind:disabled="! ready" />
                </form>
            </x-core::password.badge>
        @else
            <x-core::password.badge void heading="Este enlace ya no sirve" lead="Puede que haya vencido, que ya se haya usado o que te hayan mandado uno más nuevo. Pide a tu jefe de departamento que te reenvíe la invitación.">
                <x-button label="Ir a iniciar sesión" :link="route('login')" class="btn-primary h-12 w-full text-base" />
            </x-core::password.badge>
        @endif
    </x-core::login.scene>
</x-core::layouts.guest>
