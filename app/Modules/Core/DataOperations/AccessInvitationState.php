<?php

namespace App\Modules\Core\DataOperations;

use App\Modules\Core\Actions\CancelAccessInvitation;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;

/**
 * `core.access_invitation` (paquetes de datos, ADR-0042; tarea 1.141): deja sin efecto la invitación de acceso de un
 * usuario (CancelAccessInvitation): su enlace deja de servir y nadie queda con contraseña. Pedido del usuario del 8 de
 * diciembre de 2026, después de que la publicación de la OS de Sistemas mandó las invitaciones con el correo
 * automático encendido: «No quiero que todos entren». Quien ya activó su cuenta (tiene contraseña) no se toca y la
 * línea lo dice; quien no tiene invitación vigente tampoco. El acceso se da después uno por uno («Enviar
 * credenciales», «Restablecer sin correo» o una invitación nueva). El usuario va por su nombre de usuario (el RFC de
 * un docente), sin distinguir mayúsculas.
 */
final class AccessInvitationState implements DataOperation
{
    public function __construct(private readonly CancelAccessInvitation $cancel) {}

    public static function type(): string
    {
        return 'core.access_invitation';
    }

    public static function summary(): string
    {
        return 'Deja sin efecto la invitación de acceso de un usuario (su enlace deja de servir); no toca a quien ya tiene contraseña.';
    }

    public static function rules(): array
    {
        return [
            'usuario' => ['required', 'string'],
            'estado' => ['required', 'string', 'in:sin_efecto'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $user = User::query()->whereRaw('upper(username) = ?', [mb_strtoupper(trim($fields['usuario']))])->first()
            ?? throw new InvalidDataPackage("no existe el usuario {$fields['usuario']}");

        return new readonly class($this->cancel, $user) implements PreparedOperation
        {
            public function __construct(private CancelAccessInvitation $cancel, private User $user) {}

            public function apply(User $actor): OperationOutcome
            {
                $user = $this->user->fresh();
                $label = "{$user->username} ({$user->name})";

                if ($user->password !== null) {
                    return OperationOutcome::unchanged("{$label} ya tiene contraseña: su acceso no se toca");
                }

                if ($user->access_invited_at === null) {
                    return OperationOutcome::unchanged("{$label} no tiene invitación vigente");
                }

                $this->cancel->handle($user, $actor);

                return OperationOutcome::changed("{$label}: su invitación de acceso queda sin efecto");
            }
        };
    }
}
