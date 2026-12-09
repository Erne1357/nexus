<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * CE-03 (tarea 1.140; decisión del usuario del 8 de diciembre de 2026: «que en toda la app no haya ni un solo correo
 * automático, todo tenga que ser manual»): el parámetro `core.mail_automatic`, encendido por omisión. Apagado, ningún
 * aviso de Nexus sale por correo salvo los que alguien manda a propósito (SentByHand): los botones del administrador y
 * «¿Olvidaste tu contraseña?». La campana sigue igual. Un valor que falta o no es booleano usa el encendido. Lo cambia
 * quien administra la cuenta de correo (`core.mail.connect`), sin despliegue. SEL-24 sigue aparte para la selección.
 */
final class AutomaticMail
{
    public const string SETTING = 'core.mail_automatic';

    public const bool DEFAULT = true;

    public static function enabled(): bool
    {
        $value = Setting::query()
            ->where('scope', SettingScope::Global)
            ->whereNull('scope_id')
            ->where('key', self::SETTING)
            ->value('value');

        return is_bool($value) ? $value : self::DEFAULT;
    }

    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(self::SETTING, 'mail', 'Correo', label: 'Correos automáticos',
            help: 'Apagado, ningún aviso de Nexus sale por correo: solo la campana. Siguen saliendo los que manda alguien a propósito: «Enviar credenciales», «Enviar» o «Reenviar invitación», la prueba de la cuenta de correo y el enlace de «¿Olvidaste tu contraseña?». Lo que no salió no se reenvía al encenderlo.',
            type: SettingType::Boolean, default: self::DEFAULT, permission: CorePermission::MailConnect, permissionOnly: true);
    }
}
