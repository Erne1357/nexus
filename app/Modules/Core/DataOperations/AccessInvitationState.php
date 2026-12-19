<?php

namespace App\Modules\Core\DataOperations;

use App\Modules\Core\Actions\CancelAccessInvitation;
use App\Modules\Core\Actions\RevokeUserAccess;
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
 *
 * `estado: sin_acceso` (tarea 1.145, pedido del usuario del 9 de diciembre de 2026: una invitación que se reenvió por
 * accidente y alguien activó) deja además sin acceso a quien ya activó: RevokeUserAccess quita su contraseña, su
 * invitación y sus credenciales temporales, sin darlo de baja, y en la OS vuelve a salir con «Enviar invitación».
 */
final class AccessInvitationState implements DataOperation
{
    public function __construct(private readonly CancelAccessInvitation $cancel, private readonly RevokeUserAccess $revoke) {}

    public static function type(): string
    {
        return 'core.access_invitation';
    }

    public static function summary(): string
    {
        return 'Deja sin efecto la invitación de acceso de un usuario (sin_efecto; no toca a quien ya tiene contraseña) o lo deja sin acceso aunque ya la haya activado (sin_acceso, sin baja).';
    }

    public static function rules(): array
    {
        return [
            'usuario' => ['required', 'string'],
            'estado' => ['required', 'string', 'in:sin_efecto,sin_acceso'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $user = User::query()->whereRaw('upper(username) = ?', [mb_strtoupper(trim($fields['usuario']))])->first()
            ?? throw new InvalidDataPackage("no existe el usuario {$fields['usuario']}");

        return new readonly class($this->cancel, $this->revoke, $user, $fields['estado'] === 'sin_acceso') implements PreparedOperation
        {
            public function __construct(private CancelAccessInvitation $cancel, private RevokeUserAccess $revoke, private User $user, private bool $withoutAccess) {}

            public function apply(User $actor): OperationOutcome
            {
                $user = $this->user->fresh();
                $label = "{$user->username} ({$user->name})";

                if ($this->withoutAccess) {
                    return $this->revoke->handle($user, $actor)
                        ? OperationOutcome::changed("{$label}: queda sin contraseña ni invitación (sin baja); entra con una invitación nueva")
                        : OperationOutcome::unchanged("{$label} ya no tiene contraseña ni invitación");
                }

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
