<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\EmailAddress;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de las cuentas que el admin maneja en «Personas y puestos» (tarea 1.22-C1), compartidas por las Actions y la
 * pantalla, que con ellas deshabilita cada acción con su motivo:
 *
 * - CF-S3: el correo institucional es opcional, va en minúsculas, es único sin importar mayúsculas y solo vale del
 *   dominio `nexus.institutional_email_domain` (la misma forma que AC-06).
 * - CF-S4 (supuesto por confirmar): la cuenta de un alumno no se edita, no se da de baja ni se reactiva en el panel
 *   (RoleAssignmentRules::isStudentAccount()); solo se le restablece la contraseña. Una que dio de baja el panel no
 *   cuenta como de alumno.
 * - CF-06 (supuesto por confirmar): solo se reactiva una cuenta que dio de baja el panel.
 * - CF-05: nadie se da de baja a sí mismo (supuesto por confirmar) y no se da de baja a quien dejaría algún día sin admin
 *   vigente (AZ-S12, RoleAssignmentRules::deactivationGap()).
 * - CF-08: el restablecimiento sigue AC-16 (PasswordResetRules) sin pedir el correo confirmado; `resetBlocker()` dice
 *   por qué no.
 * - CF-10: «Restablecer sin correo» (contraseña por defecto, sin correo) sirve a toda cuenta activa que no sea la de quien lo
 *   pide; `defaultResetBlocker()` dice por qué no.
 * - CF-07: el admin invita a una cuenta activa, sin contraseña y con correo institucional, tenga o no un puesto;
 *   `invitationBlocker()` dice por qué no.
 * - CF-11: el admin manda credenciales temporales con las condiciones de la invitación, con o sin contraseña, no a
 *   su propia cuenta y, a una cuenta que ya se usa, solo al correo de esa cuenta; `credentialsBlocker()` dice por qué no.
 */
final class UserAccountRules
{
    public const string STUDENT = 'Es alumno: su cuenta se activa y se desactiva con su estatus en el SII.';

    public const string SELF = 'No puedes darte de baja a ti mismo.';

    public const string ALREADY_INACTIVE = 'La cuenta ya está dada de baja.';

    public const string ALREADY_ACTIVE = 'La cuenta ya está activa.';

    public const string FROM_TEACHERS = 'Se reactiva desde Docentes.';

    public const string NOT_FROM_PANEL = 'No la dio de baja el panel: no se reactiva aquí.';

    public const string ACTOR_INACTIVE = 'Tu cuenta ya no está activa.';

    public const string RESET_INACTIVE = PasswordResetRules::INACTIVE;

    public const string RESET_NO_PASSWORD = PasswordResetRules::NO_PASSWORD;

    public const string RESET_NO_EMAIL = PasswordResetRules::NO_EMAIL;

    public const string RESET_RECENT = 'Ya se le mandó un enlace hace menos de un minuto.';

    public const string DEFAULT_RESET_SELF = 'No puedes restablecer tu propia contraseña.';

    public const string INVITE_INACTIVE = PasswordResetRules::INACTIVE;

    public const string INVITE_HAS_ACCESS = 'Ya tiene acceso.';

    public const string INVITE_NO_EMAIL = 'Captura su correo institucional.';

    public const string CREDENTIALS_OTHER_EMAIL = 'Ya usa su cuenta, que tiene otro correo: corrige el correo o usa «Restablecer y enviar por correo».';

    /**
     * Lo que ya respondió isStudent() para cada usuario: la ficha pregunta varias veces por el mismo en un render. Vive
     * lo que vive esta instancia, que el contenedor crea en cada resolución (no es singleton).
     *
     * @var array<string, bool>
     */
    private array $students = [];

    public function __construct(
        private readonly RoleAssignmentRules $assignments,
        private readonly PasswordResetRules $passwordReset,
    ) {}

    /**
     * El correo institucional normalizado: sin espacios y en minúsculas, con el dominio institucional si solo trae la parte
     * antes de la arroba, y con letras con acento y «ñ» permitidas; vacío es ninguno.
     *
     * @throws ValidationException sobre `email` si no es un correo del dominio institucional
     */
    public function institutionalEmail(?string $email): ?string
    {
        $domain = mb_strtolower((string) config('nexus.institutional_email_domain'));
        $email = EmailAddress::complete($email, $domain);

        if ($email === '') {
            return null;
        }

        $problem = EmailAddress::institutionalProblem($email, $domain);

        if ($problem !== null) {
            throw ValidationException::withMessages(['email' => $problem]);
        }

        return $email;
    }

    /**
     * @throws ValidationException sobre `email` si otro usuario ya lo tiene, sin importar mayúsculas
     */
    public function ensureEmailIsFree(string $email, ?User $except = null): void
    {
        $taken = User::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();

        if ($taken) {
            throw $this->emailTaken($email);
        }
    }

    public function emailTaken(string $email): ValidationException
    {
        return ValidationException::withMessages(['email' => 'Otro usuario ya tiene el correo '.mb_strtolower($email).'.']);
    }

    /**
     * CF-S4: si la cuenta es de un alumno para el panel. Una que dio de baja el panel (`deactivated_at`) nunca lo es: la
     * baja pudo quitar el puesto del personal que todavía no empezaba y dejarle solo el de alumno, pero el panel la dio de
     * baja y el panel la reactiva.
     */
    public function isStudent(User $user): bool
    {
        if ($user->deactivated_at !== null) {
            return false;
        }

        return $this->students[$user->getKey()] ??= $this->assignments->isStudentAccount($user);
    }

    /**
     * Por qué no se editan el nombre y el correo; nulo si sí.
     */
    public function updateBlocker(User $user): ?string
    {
        return $this->isStudent($user) ? self::STUDENT : null;
    }

    /**
     * Por qué `$actor` no da de baja a `$user` (CF-05, CF-S4); nulo si sí. El último admin se revisa con `adminGap()`,
     * que lee la cobertura: quien escribe lo pregunta bajo RoleAssignmentRules::ADMIN_SEATS_LOCK.
     */
    public function deactivationBlocker(User $user, User $actor): ?string
    {
        return $this->deactivationStateBlocker($user, $actor) ?? $this->adminGap($user);
    }

    /**
     * Lo que no depende de los demás admin: uno mismo, un alumno o una cuenta ya dada de baja.
     */
    public function deactivationStateBlocker(User $user, User $actor): ?string
    {
        return match (true) {
            $user->is($actor) => self::SELF,
            $this->isStudent($user) => self::STUDENT,
            ! $user->is_active => self::ALREADY_INACTIVE,
            default => null,
        };
    }

    /**
     * AZ-S12: si dar de baja a `$user` dejaría algún día sin admin vigente, el texto con ese día; nulo si no. Hoy cuenta:
     * la cuenta inactiva deja de cubrir desde que se da de baja.
     */
    public function adminGap(User $user): ?string
    {
        $day = $this->assignments->deactivationGap($user);

        if ($day === null) {
            return null;
        }

        return $day->isToday()
            ? 'Es el último admin vigente hoy: nombra a otra persona antes de darlo de baja.'
            : 'El '.$day->format('d/m/Y').' nadie tendría un nombramiento de Administración vigente: nombra a otra persona antes de darlo de baja.';
    }

    /**
     * Por qué no se reactiva (CF-06, CF-S4); nulo si sí. Solo se reactiva una cuenta que dio de baja el panel
     * (`deactivated_at`, supuesto por confirmar): la de un docente inactivo la desactivó Faculty y se reactiva en
     * Docentes, la de un alumno sigue su estatus, y otra que esté inactiva no la dio de baja el panel.
     */
    public function reactivationBlocker(User $user): ?string
    {
        return match (true) {
            $user->is_active => self::ALREADY_ACTIVE,
            $user->deactivated_at !== null => null,
            $this->isStudent($user) => self::STUDENT,
            $this->assignments->isTeacher($user) => self::FROM_TEACHERS,
            default => self::NOT_FROM_PANEL,
        };
    }

    /**
     * Si quien da de baja sigue activo, releído de la base: dos admin que se dan de baja uno al otro a la vez no se
     * quitan los dos (CF-05). Quien escribe lo pregunta bajo RoleAssignmentRules::ADMIN_SEATS_LOCK.
     */
    public function actorStillActive(User $actor): bool
    {
        return (bool) User::query()->whereKey($actor->getKey())->value('is_active');
    }

    /**
     * CF-08: por qué el admin no le manda el enlace de AC-16; nulo si sí: PasswordResetRules::denial() del enlace del
     * admin, que no pide el correo confirmado (confirmado el 14 de noviembre de 2026). Que ya se le mandara uno hace
     * menos de un minuto (AC-17) se sabe al mandarlo.
     */
    public function resetBlocker(User $user): ?string
    {
        return $this->passwordReset->denial($user, issuedByAdmin: true);
    }

    /**
     * CF-10: por qué `$actor` no restablece a la contraseña por defecto la de `$user`, sin mandar correo; nulo si puede.
     * Sirve a cualquier cuenta activa, tenga o no contraseña y correo, salvo la propia.
     */
    public function defaultResetBlocker(User $user, User $actor): ?string
    {
        return match (true) {
            ! $user->is_active => PasswordResetRules::INACTIVE,
            $user->is($actor) => self::DEFAULT_RESET_SELF,
            default => null,
        };
    }

    /**
     * CF-06 y CF-07: el correo al que le llegará la invitación al reactivar la cuenta dada de baja `$user`, para que el
     * admin lo vea antes de confirmar; nulo si no saldrá, porque no tiene correo institucional o, ya reactivada, sería la
     * cuenta de un alumno (CF-S4).
     */
    public function reactivationInviteEmail(User $user): ?string
    {
        return $this->passwordReset->isInstitutionalEmail($user->email) && ! $this->assignments->isStudentAccount($user)
            ? mb_strtolower((string) $user->email)
            : null;
    }

    /**
     * CF-07: por qué el admin no le manda la invitación de acceso a `$user`; nulo si sí. La cuenta tiene que estar activa
     * (una dada de baja se reactiva antes, CF-06), sin contraseña y no ser de un alumno (CF-S4: su acceso sigue su
     * estatus), y el correo al que va (`$email`, o el suyo) tiene que ser del dominio institucional. Que tenga un puesto
     * no lo impide: la invitación del admin es para todo el personal.
     */
    public function invitationBlocker(User $user, ?string $email = null): ?string
    {
        return $user->is_active && $user->password !== null && ! $this->isStudent($user)
            ? self::INVITE_HAS_ACCESS
            : $this->mailAccessBlocker($user, $email);
    }

    /**
     * CF-11: por qué `$actor` no le manda a `$user` su usuario y una contraseña temporal (SendTemporaryCredentials); nulo
     * si sí. Lo mismo que la invitación del admin (invitationBlocker()), salvo que tener contraseña no lo impide (se
     * reemplaza), y nunca a la propia cuenta, como CF-10. A una cuenta que ya se usa (con una contraseña que eligió o con
     * su correo confirmado), solo al correo de esa cuenta, sin importar mayúsculas: un correo de la ficha del docente que
     * alguien cambió o capturó mal no se lleva una cuenta viva (decisión del 8 de diciembre de 2026). A una que nunca se
     * usó, al correo que se da, como la invitación.
     */
    public function credentialsBlocker(User $user, User $actor, ?string $email = null): ?string
    {
        if ($user->is($actor)) {
            return self::DEFAULT_RESET_SELF;
        }

        $inUse = ($user->password !== null && $user->password_origin === PasswordOrigin::User) || $user->email_verified_at !== null;
        $otherEmail = $email !== null && mb_strtolower(trim($email)) !== mb_strtolower(trim((string) $user->email));

        return $this->mailAccessBlocker($user, $email) ?? ($inUse && $otherEmail ? self::CREDENTIALS_OTHER_EMAIL : null);
    }

    /**
     * Lo que piden la invitación del admin (CF-07) y las credenciales temporales (CF-11): cuenta activa, que no sea de un
     * alumno (CF-S4) y un correo del dominio institucional a dónde mandarlo (`$email`, o el suyo; CE-01).
     */
    private function mailAccessBlocker(User $user, ?string $email): ?string
    {
        return match (true) {
            ! $user->is_active => self::INVITE_INACTIVE,
            $this->isStudent($user) => self::STUDENT,
            ! $this->passwordReset->isInstitutionalEmail($email ?? $user->email) => self::INVITE_NO_EMAIL,
            default => null,
        };
    }
}
