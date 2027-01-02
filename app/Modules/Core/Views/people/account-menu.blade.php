{{--
    El menú «Acciones» de la cuenta en el encabezado de la ficha (1.22-C1 y C2; DESIGN.md, «Acciones de fila»): con la
    cuenta activa, «Editar datos», «Enviar invitación» o «Reenviar invitación» si no tiene contraseña (CF-07) o
    «Restablecer y enviar por correo» si la tiene (CF-08, sin cuenta de envío sale deshabilitada), «Restablecer sin
    correo» (CF-10, la contraseña por defecto con cambio obligatorio; cualquier cuenta activa menos la propia) y «Dar de baja»; dada de baja, «Editar datos» y «Reactivar». Lo que
    no se puede queda deshabilitado con su motivo en un segundo renglón (UserAccountQuery) y sin los atributos de acción.
    Invitar, Restablecer y Reactivar se confirman con `x-confirm`, que dice a qué correo va el enlace (también el de la
    invitación que sale al reactivar, CF-06); Editar abre un `x-modal` y Dar de baja un `x-drawer` (ADR-0023). Con el envío de su correo apagado (D2, `$mailOn`), «Enviar invitación» y «Restablecer y enviar por correo» salen deshabilitadas con `x-core::dispatch-off-hint`; «Reactivar» sigue y su confirmación dice que la invitación no sale. Espera $account, $abilities, $mailOn, $resetMinutes y $inviteDays.
--}}
@php($person = $account->person)

<x-core::row-menu :name="$person->name" size="md" data-testid="account-menu">
    @if ($abilities['update'])
        @if ($account->updateBlocker === null)
            <x-core::row-menu-item label="Editar datos" wire:click="openProfile" spinner="openProfile" data-testid="account-edit" />
        @else
            <x-core::row-menu-item label="Editar datos" :reason="$account->updateBlocker" disabled />
        @endif
    @endif

    @if ($person->is_active && ! $account->access->hasPassword())
        @if ($abilities['invite'])
            @php($resend = $account->access === \App\Modules\Core\Enums\UserAccess::Invited)
            @php($inviteLabel = $resend ? 'Reenviar invitación' : 'Enviar invitación')
            @if ($account->inviteBlocker === null && ! $mailOn['invite'])
                <x-core::row-menu-item :label="$inviteLabel" disabled data-testid="account-invite" />
                <x-core::dispatch-off-hint :can-see-log="$canSeeLog" class="px-3 pb-2" data-testid="account-invite-off" />
            @elseif ($account->inviteBlocker === null)
                <x-core::row-menu-item
                    :label="$inviteLabel"
                    wire:click="invite"
                    spinner="invite"
                    x-confirm="Le llegan a {{ $person->email }} su usuario y un enlace para elegir su contraseña. Vale {{ $inviteDays }} días.{{ $resend ? ' El enlace anterior deja de servir.' : '' }}"
                    data-confirm-title="¿{{ $inviteLabel }} a {{ $person->username }}?"
                    data-confirm-button="{{ $resend ? 'Reenviar' : 'Enviar' }}"
                    data-confirm-tone="primary"
                    data-testid="account-invite"
                />
            @else
                <x-core::row-menu-item :label="$inviteLabel" :reason="$account->inviteBlocker" disabled data-testid="account-invite" />
            @endif
        @endif
    @endif

    @if ($person->is_active)
        @if ($abilities['resetPassword'] && $account->access->hasPassword())
            @if ($account->resetBlocker === null && ! $mailOn['reset'])
                <x-core::row-menu-item label="Restablecer y enviar por correo" disabled data-testid="account-reset" />
                <x-core::dispatch-off-hint :can-see-log="$canSeeLog" class="px-3 pb-2" data-testid="account-reset-off" />
            @elseif ($account->resetBlocker === null)
                <x-core::row-menu-item
                    label="Restablecer y enviar por correo"
                    wire:click="sendPasswordReset"
                    spinner="sendPasswordReset"
                    x-confirm="Le llega a {{ $person->email }} un enlace para elegir una contraseña nueva. Vale {{ $resetMinutes }} minutos."
                    data-confirm-title="¿Mandar el enlace a {{ $person->username }}?"
                    data-confirm-button="Mandar enlace"
                    data-confirm-tone="primary"
                    data-testid="account-reset"
                />
            @else
                <x-core::row-menu-item label="Restablecer y enviar por correo" :reason="$account->resetBlocker" disabled />
            @endif
        @endif

        @if ($abilities['resetPassword'])
            @if ($account->resetDefaultBlocker === null)
                <x-core::row-menu-item
                    label="Restablecer sin correo"
                    wire:click="resetPasswordToDefault"
                    spinner="resetPasswordToDefault"
                    x-confirm="Se le pone la contraseña por defecto y tendrá que cambiarla al entrar. No se manda ningún correo y no la verá: entréguesela en persona. Se cierran sus sesiones abiertas."
                    data-confirm-title="¿Restablecer la contraseña de {{ $person->username }} sin correo?"
                    data-confirm-button="Restablecer"
                    data-confirm-tone="warning"
                    data-testid="account-reset-default"
                />
            @else
                <x-core::row-menu-item label="Restablecer sin correo" :reason="$account->resetDefaultBlocker" disabled data-testid="account-reset-default" />
            @endif
        @endif

        @if ($abilities['deactivate'])
            @if ($account->deactivateBlocker === null)
                <x-core::row-menu-item label="Dar de baja" danger wire:click="openDeactivate" spinner="openDeactivate" data-testid="account-deactivate" />
            @else
                <x-core::row-menu-item label="Dar de baja" danger :reason="$account->deactivateBlocker" disabled />
            @endif
        @endif
    @elseif ($abilities['reactivate'])
        @if ($account->reactivateBlocker === null)
            {{-- El mensaje va aparte: unas comillas dobles dentro del atributo de un componente lo dejan sin compilar. --}}
            @php($reactivateMessage = 'La cuenta vuelve activa y sin puestos: nómbrelo otra vez si hace falta. '.($abilities['invite'] && $account->reactivationEmail !== null ? ($mailOn['invite'] ? "Le llega una invitación a {$account->reactivationEmail}." : 'La invitación no sale: su envío está apagado en Correos y colas.') : 'Queda sin acceso; captura su correo institucional.'))
            <x-core::row-menu-item
                label="Reactivar"
                wire:click="reactivate"
                spinner="reactivate"
                x-confirm="{{ $reactivateMessage }}"
                data-confirm-title="¿Reactivar la cuenta de {{ $person->username }}?"
                data-confirm-button="Reactivar"
                data-confirm-tone="warning"
                data-testid="account-reactivate"
            />
        @else
            <x-core::row-menu-item label="Reactivar" :reason="$account->reactivateBlocker" disabled />
        @endif
    @endif
</x-core::row-menu>
