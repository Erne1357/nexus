<?php

namespace App\Modules\Scheduling\Rules;

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * Los choques duros que de momento no detienen pasar a asignación, volver a ella, cerrar ni publicar una carga (HC-15): el empalme del alumno
 * tipo (HC-03) y las horas semanales del grupo (HC-12). Pedido del usuario del 5 de diciembre de 2026: «que así como ya
 * se planeó, así ya se quede, entonces esos choques existirán». Siguen siendo choques: el validador los calcula, quedan
 * en `schedule_conflicts` y se ven en el tablero de choques y en el editor; solo dejan de contar en el veto
 * (BlockStaffingWithHardConflicts, StaffingBlockersQuery, ClosingBlockersQuery) y en el avance del cierre (GroupClosingFlagsQuery). El parámetro
 * `scheduling.closing_waives_planned_conflicts` viene encendido; con No vuelven a vetar. Un valor que falta o no es
 * booleano usa el encendido. Lo cambia el admin sin despliegue.
 */
final class ClosingWaivedRules
{
    public const string SETTING = 'scheduling.closing_waives_planned_conflicts';

    public const bool DEFAULT = true;

    /** @var list<string> */
    public const array RULES = ['HC-03', 'HC-12'];

    /**
     * Las reglas que hoy no vetan el cierre: HC-03 y HC-12 con el parámetro encendido, ninguna con él apagado.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        $value = Setting::query()
            ->where('scope', SettingScope::Global)
            ->whereNull('scope_id')
            ->where('key', self::SETTING)
            ->value('value');

        return (is_bool($value) ? $value : self::DEFAULT) ? self::RULES : [];
    }

    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(self::SETTING, 'scheduling', 'Horarios', label: 'Asignar, cerrar y publicar la carga con choques del alumno tipo (HC-03) y de horas semanales (HC-12)',
            help: 'Con Sí, que es lo normal por ahora, los empalmes del alumno tipo y los grupos con horas semanales distintas a las de su materia se siguen marcando como choque, pero no impiden pasar la carga a asignación, volver a ella, cerrarla ni publicarla: el horario se queda como se planeó. Con No, la detienen como los demás choques duros (HC-15).',
            type: SettingType::Boolean, default: self::DEFAULT);
    }
}
