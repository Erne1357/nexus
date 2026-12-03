<?php

namespace App\Modules\Staffing\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Si la Oferta le muestra al docente su lugar en el ranking (SEL-21, tarea 1.104): el parámetro
 * `staffing.offer_shows_ranking`. Por omisión viene apagado (pedido del usuario del 2 de diciembre de 2026: «quiero que
 * no salga cuál sería su lugar en el ranking para elegir la materia»; que sea un parámetro y no un cambio fijo es supuesto
 * por confirmar): la Oferta no muestra «Tu mejor lugar», el lugar de cada ficha, el filtro «Entre tus 3 primeros» ni el
 * lugar y el desglose del panel. Las marcas (choque, no disponible, horas extra) y sus horas siguen. No cambia el
 * ranking, la asignación ni lo que ven la jefatura y el admin. Un valor que falta o no es booleano usa el apagado. Lo
 * cambia el admin sin despliegue.
 */
final class OfferRankingVisibility
{
    public const string SETTING = 'staffing.offer_shows_ranking';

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
        return new SettingDefinition(self::SETTING, 'staffing', 'Asignación docente', label: 'Mostrar al docente su lugar en el ranking (Oferta Académica)',
            help: 'Con Sí, en «Mi espacio › Oferta» el docente ve su lugar en el ranking de cada grupo («3 de 18»), su mejor lugar por materia, el filtro «Entre tus 3 primeros» y su desglose con puntos. Con No, que es lo normal por ahora, ve los grupos, su horario, quién los tiene y sus avisos (choque, no disponible, horas extra), sin su lugar. No cambia el ranking, la asignación ni lo que ven la jefatura y el admin.',
            type: SettingType::Boolean, default: self::DEFAULT);
    }
}
