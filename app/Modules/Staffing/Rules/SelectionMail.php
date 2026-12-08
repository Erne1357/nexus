<?php

namespace App\Modules\Staffing\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Si el orden de selección manda correo por su cuenta (SEL-24, tarea 1.125): el parámetro
 * `staffing.selection_mail_automatic`, encendido por omisión. Apagado, al publicar no sale la invitación de SEL-13
 * (PublishSelection) y ningún aviso de la selección (SelectionNotice) va por correo; la campana, las marcas de aviso del
 * reloj y la invitación a mano desde el monitor o la ficha (CF-07) siguen igual. Un valor que falta o no es booleano usa
 * el encendido. Lo cambia el admin sin despliegue.
 */
final class SelectionMail
{
    public const string SETTING = 'staffing.selection_mail_automatic';

    public const bool DEFAULT = true;

    public static function automatic(): bool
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
        return new SettingDefinition(self::SETTING, 'staffing', 'Asignación docente', label: 'Correos automáticos del orden de selección',
            help: 'Apagado, Nexus no manda por su cuenta las invitaciones ni ningún aviso del orden de selección por correo, ni a docentes ni a jefaturas; la campana sigue igual y el administrador invita a cada docente desde el monitor.',
            type: SettingType::Boolean, default: self::DEFAULT);
    }
}
