<?php

namespace App\Modules\Staffing\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * SEL-08 (enmienda, tarea 1.127): la duración del turno de una selección (`staffing_selections.slot_minutes`) nace del
 * parámetro `staffing.selection_slot_minutes`, de 10 a 120 minutos y 40 por omisión. Un valor que falta o sale del
 * rango usa el 40. Lo cambia el admin sin despliegue; las selecciones ya creadas conservan la suya.
 */
final class SelectionSlotMinutes
{
    public const string SETTING = 'staffing.selection_slot_minutes';

    public const int DEFAULT = 40;

    public const int MIN = 10;

    public const int MAX = 120;

    public static function current(): int
    {
        $value = Setting::query()
            ->where('scope', SettingScope::Global)
            ->whereNull('scope_id')
            ->where('key', self::SETTING)
            ->value('value');

        return is_int($value) && $value >= self::MIN && $value <= self::MAX ? $value : self::DEFAULT;
    }

    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(self::SETTING, 'staffing', 'Asignación docente', label: 'Duración del turno (minutos)',
            help: 'Lo que dura el turno de cada docente en el orden de selección. Es el valor con el que nace una selección nueva; el administrador lo cambia en el horario de la selección mientras es borrador.',
            type: SettingType::Integer, default: self::DEFAULT, rules: ['min:'.self::MIN, 'max:'.self::MAX], unit: 'minutos');
    }
}
