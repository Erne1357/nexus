<?php

namespace App\Modules\CatalogValidation\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Si validar el catálogo de docentes da acceso a los docentes (AC-09, tarea 1.96): el parámetro
 * `catalog_validation.invite_on_validation`. Desde el 2 de diciembre de 2026 (confirmado) viene apagado: ni la
 * validación ni sus invitaciones automáticas (correo capturado, adscripción, usuario nuevo) ni el jefe desde la ficha
 * (AC-07) mandan invitaciones, y solo el admin da acceso (CF-07). Un valor que falta o no es booleano usa el apagado.
 * Lo cambia el admin sin despliegue.
 */
final class TeacherAccessSettings
{
    public const string SETTING = 'catalog_validation.invite_on_validation';

    public const bool DEFAULT = false;

    public static function invitesOnValidation(): bool
    {
        $value = Setting::query()
            ->where('scope', SettingScope::Global)
            ->whereNull('scope_id')
            ->where('key', self::SETTING)
            ->value('value');

        return is_bool($value) ? $value : self::DEFAULT;
    }

    /**
     * @return list<SettingDefinition>
     */
    public static function definitions(): array
    {
        return [
            new SettingDefinition(self::SETTING, 'catalog_validation', 'Validación de catálogos', label: 'Invitar a los docentes al validar su catálogo',
                help: 'Con Sí, validar el catálogo de docentes de un departamento manda la invitación de acceso a sus docentes (y a los que quedan en condiciones después) y su jefe puede enviarla o reenviarla desde la ficha (AC-09, AC-07). Con No, que es lo normal por ahora, ni la validación ni el jefe invitan: solo el admin da acceso.',
                type: SettingType::Boolean, default: self::DEFAULT),
        ];
    }
}
