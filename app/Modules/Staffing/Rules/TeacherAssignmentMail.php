<?php

namespace App\Modules\Staffing\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Si el aviso de VC-06 (la jefatura asigna, quita o reemplaza al docente de un grupo) también sale por correo: el
 * parámetro `staffing.notify_teacher_on_assignment`, encendido por omisión. Controla solo el correo; la campana sale
 * siempre, y el correo exige además `staffing.selection_mail_automatic` (SelectionMail), el interruptor general de los
 * correos al docente. Un valor que falta o no es booleano usa el encendido.
 */
final class TeacherAssignmentMail
{
    public const string SETTING = 'staffing.notify_teacher_on_assignment';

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
        return new SettingDefinition(self::SETTING, 'staffing', 'Asignación docente', label: 'Correo al docente cuando la jefatura cambia sus grupos',
            help: 'Encendido, cuando la jefatura asigna, quita o reemplaza al docente de un grupo, el docente recibe también un correo (la campana sale siempre). Necesita encendido «Correos automáticos del orden de selección», que es el interruptor general de los correos al docente.',
            type: SettingType::Boolean, default: self::DEFAULT);
    }
}
