{{-- El formulario de cambio de contraseña dentro de la credencial (core::auth.change-password): manda a Fortify
(`PUT /user/password`, UpdateUserPassword). Cada tecla revisa los requisitos (`nexusPassword`). Con `$privacyNotice`
(quien no ha aceptado el aviso vigente, AC-22), antes de Guardar van el aviso simplificado en su recuadro y la
casilla obligatoria para aceptarlo. --}}
<form method="POST" action="{{ route('user-password.update') }}" class="flex flex-col gap-3.5" x-on:input="check($el)">
    @csrf
    @method('PUT')

    <x-password label="Contraseña actual" name="current_password" error-field="current_password" autocomplete="current-password" autocapitalize="none" autocorrect="off" spellcheck="false" right required />
    <x-password label="Nueva contraseña" name="password" error-field="password" autocomplete="new-password" autocapitalize="none" autocorrect="off" spellcheck="false" right required />
    <x-password label="Confirma la nueva contraseña" name="password_confirmation" error-field="password_confirmation" autocomplete="new-password" autocapitalize="none" autocorrect="off" spellcheck="false" right required />

    <x-core::password.requirements :requirements="$requirements" />

    @if ($privacyNotice)
        <div class="flex flex-col gap-2.5 border-t border-base-300 pt-3.5" data-testid="password-privacy-notice-box">
            <x-core::privacy-notice.box />
            <x-checkbox
                name="privacy_notice"
                value="1"
                error-field="privacy_notice"
                label="He leído el aviso de privacidad y acepto el tratamiento de mis datos personales"
                :checked="(bool) old('privacy_notice')"
                class="mt-0.5 self-start"
                required
            />
        </div>
    @endif

    <x-button label="Guardar contraseña" type="submit" class="btn-primary mt-1 h-12 text-base" x-bind:disabled="! ready" />
</form>

{{-- Abajo, salir (primer acceso) o volver (cambio voluntario) y el aviso de privacidad del TecNM (AC-23), que se abre en otra pestaña para no perder lo escrito --}}
@php($privacyLink = 'inline-flex items-center gap-1.5 py-1 text-[14.5px] text-neutral underline decoration-base-300 underline-offset-[3px] hover:text-base-content hover:decoration-current')

<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
    @if ($firstAccess)
        <a href="{{ route('privacy-notice') }}" target="_blank" rel="noopener" data-testid="password-privacy-notice" class="{{ $privacyLink }}">
            Aviso de privacidad<span class="sr-only"> (se abre en otra pestaña)</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="py-1 text-[14.5px] underline decoration-base-300 underline-offset-[3px] hover:decoration-current">Cerrar sesión</button>
        </form>
    @else
        <a href="{{ $backTo }}" class="inline-flex items-center gap-1.5 py-1 text-[14.5px] underline decoration-base-300 underline-offset-[3px] hover:decoration-current">
            <x-icon name="o-arrow-left" class="h-4 w-4" />Volver sin cambiarla
        </a>
        <a href="{{ route('privacy-notice') }}" target="_blank" rel="noopener" data-testid="password-privacy-notice" class="{{ $privacyLink }}">
            Aviso de privacidad<span class="sr-only"> (se abre en otra pestaña)</span>
        </a>
    @endif
</div>
