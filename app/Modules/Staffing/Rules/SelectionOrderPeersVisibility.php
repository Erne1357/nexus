<?php

namespace App\Modules\Staffing\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Si el orden de selección le muestra al docente el detalle de sus compañeros (SEL-26, tarea 1.128): el parámetro
 * `staffing.selection_order_shows_peers`, apagado por omisión. Apagado, el docente ve de los demás el nombre, el lugar,
 * el turno y el estado; sus horas de elección previa, su confirmación, los criterios y la antigüedad solo los ven la
 * jefatura, el jefe de proyecto docente y el administrador (SelectionOrderQuery). De sí mismo lo ve todo. Un valor que
 * falta o no es booleano usa el apagado. Lo cambia el admin sin despliegue.
 */
final class SelectionOrderPeersVisibility
{
    public const string SETTING = 'staffing.selection_order_shows_peers';

    public const bool DEFAULT = false;

    public static function shown(): bool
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
        return new SettingDefinition(self::SETTING, 'staffing', 'Asignación docente', label: 'Mostrar al docente el detalle de sus compañeros en el orden de selección',
            help: 'Con Sí, en el orden de selección cada docente ve de sus compañeros los criterios, la antigüedad y, de quien ya trae sus grupos, sus horas y si confirmó. Con No, que es lo normal por ahora, ve de los demás solo el nombre, el lugar, el turno y el estado, y de sí mismo todo. La jefatura, el jefe de proyecto docente y el administrador lo ven todo siempre.',
            type: SettingType::Boolean, default: self::DEFAULT);
    }
}
