<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * AC-25 (tarea 1.102, decisión del usuario del 2 de diciembre de 2026): cuántos minutos sin actividad aguanta la sesión de
 * quien está en esta petición. Gana el más específico: el valor de su puesto activo (`core.session_idle_by_role`), si no el
 * de su perfil (`core.session_idle_by_profile`: alumno si actúa como alumno, personal en cualquier otro caso, también sin
 * puesto) y si no el general (`core.session_idle_minutes`, 15 por omisión). Un valor guardado que no es un entero de
 * MIN_MINUTES a MAX_MINUTES no cuenta: vale el siguiente. Lo aplica CloseIdleSession en el servidor y lo usa el navegador
 * para su cuenta regresiva (resources/js/app.js).
 *
 * Sin estado: lee los parámetros en cada pregunta (una consulta), así que no hay que olvidar nada entre peticiones (Octane);
 * se resuelve del contenedor con el Actor de la petición.
 */
final class SessionTimeout
{
    public const string GENERAL_SETTING = 'core.session_idle_minutes';

    public const string PROFILE_SETTING = 'core.session_idle_by_profile';

    public const string ROLE_SETTING = 'core.session_idle_by_role';

    public const int DEFAULT_MINUTES = 15;

    /** El mínimo y el tope que acepta la pantalla (supuesto por confirmar). La sesión de Laravel dura por lo menos el tope. */
    public const int MIN_MINUTES = 5;

    public const int MAX_MINUTES = 480;

    /** El perfil de quien actúa como alumno. */
    public const string PROFILE_STUDENT = 'alumno';

    /** El perfil de todo el personal: con cualquier otro puesto o sin ninguno. */
    public const string PROFILE_STAFF = 'personal';

    /** Clave de sesión con la hora (Unix) de la última actividad. */
    public const string LAST_ACTIVITY = 'core.last_activity_at';

    /**
     * La cookie corta con que el login dice por qué volvió. No es un dato de la sesión (`flash`) porque otra petición de la
     * misma persona (la campana de otra pestaña, ya sin sesión) lo gastaría antes de llegar al login.
     */
    public const string COOKIE = 'nexus_session_idle';

    /** Minutos que dura esa cookie si no llega al login. */
    public const int COOKIE_MINUTES = 10;

    /** Minutos que sigue valiendo la cookie después de que el login la leyó (una segunda carga seguida todavía lleva el aviso). */
    public const int COOKIE_GRACE_MINUTES = 1;

    public const string NOTICE = 'Tu sesión se cerró por inactividad. Vuelve a entrar.';

    public function __construct(private readonly Actor $actor) {}

    /**
     * Los minutos de quien está en esta petición, según su puesto activo.
     */
    public function minutes(): int
    {
        $stored = Setting::query()
            ->where('scope', SettingScope::Global)->whereNull('scope_id')
            ->whereIn('key', [self::GENERAL_SETTING, self::PROFILE_SETTING, self::ROLE_SETTING])
            ->pluck('value', 'key');

        return self::minutesFor(
            $this->actor->activeRole(),
            $stored[self::GENERAL_SETTING] ?? null,
            $stored[self::PROFILE_SETTING] ?? null,
            $stored[self::ROLE_SETTING] ?? null,
        );
    }

    /**
     * Los segundos que le quedan a una sesión cuya última actividad fue `$lastActivity` (hora Unix); el plazo completo si
     * no la tiene.
     */
    public function secondsLeft(?int $lastActivity): int
    {
        $limit = $this->minutes() * 60;

        return $lastActivity === null ? $limit : $limit - (now()->getTimestamp() - $lastActivity);
    }

    /**
     * La regla sin la base: los minutos de quien actúa con `$role` (null sin puesto) con lo guardado en cada parámetro.
     */
    public static function minutesFor(?Role $role, mixed $general, mixed $profiles, mixed $roles): int
    {
        $profile = $role === Role::Alumno ? self::PROFILE_STUDENT : self::PROFILE_STAFF;
        $byRole = $role !== null && is_array($roles) ? ($roles[$role->value] ?? null) : null;
        $byProfile = is_array($profiles) ? ($profiles[$profile] ?? null) : null;

        foreach ([$byRole, $byProfile, $general] as $value) {
            if (is_int($value) && $value >= self::MIN_MINUTES && $value <= self::MAX_MINUTES) {
                return $value;
            }
        }

        return self::DEFAULT_MINUTES;
    }

    /**
     * Los perfiles: el alumno y todo el personal.
     *
     * @return array<string, string>
     */
    public static function profileFields(): array
    {
        return [self::PROFILE_STUDENT => 'Alumno', self::PROFILE_STAFF => 'Personal'];
    }

    /**
     * Los puestos del personal, en el orden del enum; el del alumno es su perfil.
     *
     * @return array<string, string>
     */
    public static function roleFields(): array
    {
        $fields = [];

        foreach (Role::cases() as $role) {
            if ($role !== Role::Alumno) {
                $fields[$role->value] = $role->listLabel();
            }
        }

        return $fields;
    }

    /**
     * Los parámetros de la tarjeta «Sesión» de «Parámetros» (CF-S7). Los cambia quien tiene `core.setting.update`.
     *
     * @return list<SettingDefinition>
     */
    public static function definitions(): array
    {
        $common = ['session', 'Sesión'];
        $bounds = ['min:'.self::MIN_MINUTES, 'max:'.self::MAX_MINUTES];

        return [
            new SettingDefinition(self::GENERAL_SETTING, ...$common,
                label: 'Cierre de sesión por inactividad',
                help: 'Minutos sin actividad tras los que la sesión se cierra y Nexus vuelve al login con el aviso «'.self::NOTICE.'». Mientras la persona trabaja, la sesión sigue abierta. Vale para todos, salvo el perfil o el puesto que tenga su propio valor. De '.self::MIN_MINUTES.' a '.self::MAX_MINUTES.' minutos.',
                type: SettingType::Integer, default: self::DEFAULT_MINUTES, rules: $bounds, unit: 'minutos'),
            new SettingDefinition(self::PROFILE_SETTING, ...$common,
                label: 'Cierre por inactividad por perfil',
                help: 'Si lo llenas, le gana al valor general: el del alumno, o el de todo el personal, con o sin puesto. Vacío, vale el general.',
                type: SettingType::IntegerTable, default: array_fill_keys(array_keys(self::profileFields()), null), rules: $bounds,
                fields: self::profileFields(), unit: 'minutos', optionalFields: true),
            new SettingDefinition(self::ROLE_SETTING, ...$common,
                label: 'Cierre por inactividad por puesto',
                help: 'Si lo llenas, le gana al del perfil y al general mientras la persona actúa con ese puesto. Vacío, vale el de su perfil o el general.',
                type: SettingType::IntegerTable, default: array_fill_keys(array_keys(self::roleFields()), null), rules: $bounds,
                fields: self::roleFields(), unit: 'minutos', optionalFields: true),
        ];
    }
}
