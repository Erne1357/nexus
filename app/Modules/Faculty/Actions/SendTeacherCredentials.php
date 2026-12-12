<?php

namespace App\Modules\Faculty\Actions;

use App\Modules\Core\Actions\SendTemporaryCredentials;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Enviar credenciales» a un docente (CF-11, decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar):
 * la de Core (SendTemporaryCredentials) a su correo institucional, el mismo al que va la invitación del admin
 * (InviteTeacherAccess::byAdmin()), con lo que esa revisa del docente (InviteTeacherAccess::adminBlocker()) y el mismo
 * bloqueo: el docente y después su usuario. Quién puede lo decide Core: quien puede invitar a su usuario
 * (`core.user.invite`, el admin). D2: con el envío `core.temporary_credentials` apagado se rechaza sin cambiar nada.
 */
final class SendTeacherCredentials
{
    public function __construct(private readonly SendTemporaryCredentials $sendTemporaryCredentials) {}

    /**
     * Devuelve el correo al que fue y si reemplazó una contraseña que el docente ya había elegido.
     *
     * @return array{email: string, replacedOwnPassword: bool}
     *
     * @throws ValidationException sobre `access` (inactivo, sin usuario, sin correo institucional) o la de Core sobre `user`
     * @throws AuthorizationException si `$actor` no puede invitar a su usuario
     */
    public function byAdmin(Teacher $teacher, User $actor): array
    {
        MailDispatches::ensureEnabled(TemporaryCredentials::DISPATCH, 'access');

        return DB::transaction(function () use ($teacher, $actor): array {
            $locked = Teacher::withTrashed()->lockForUpdate()->findOrFail($teacher->getKey());
            $user = $locked->user_id === null ? null : $locked->user()->first();

            if (($reason = InviteTeacherAccess::adminBlocker($locked, $user)) !== null) {
                throw ValidationException::withMessages(['access' => $reason]);
            }

            return $this->sendTemporaryCredentials->handle($user, $actor, $locked->institutional_email);
        });
    }
}
