<?php

namespace App\Modules\Faculty\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Si «Según su plaza» deja al jefe la carga de quien solo tiene plazas de honorarios (SEL-27): el parámetro
 * `faculty.head_loads_by_position`, apagado por omisión (decisión delegada por el usuario el 8 de diciembre de 2026; por
 * confirmar). Apagado, «Según su plaza» es como «Elige en su turno»; «Lo carga el jefe» en la ficha aplica siempre. Así
 * desplegar no le quita el turno a nadie sin que el admin lo decida. Lo lee Teacher::loadedByHead. Un valor que falta o
 * no es booleano usa el apagado. Lo cambia el admin sin despliegue.
 */
final class HeadLoadsByPosition
{
    public const string SETTING = 'faculty.head_loads_by_position';

    public const bool DEFAULT = false;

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
        return new SettingDefinition(self::SETTING, 'faculty', 'Docentes', label: 'Los de honorarios los carga el jefe',
            help: 'Con Sí, al docente cuya ficha dice «Según su plaza» y cuyas plazas vigentes al inicio del periodo son todas de honorarios lo carga el jefe en el orden de selección: sigue en la cola sin turno, no recibe avisos de turno ni la invitación automática, y el jefe o el JPD le asignan sus grupos. Con No, que es lo normal, «Según su plaza» elige en su turno. «Lo carga el jefe» en la ficha aplica siempre.',
            type: SettingType::Boolean, default: self::DEFAULT);
    }
}
