<?php

namespace App\Modules\Scheduling\Rules;

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Facilities\Enums\RoomType;

/**
 * RC-01: los parámetros editables de los choques que ya existían (HC-03, HC-05, HC-06, HC-07 y HC-23) y los pesos de
 * los avisos (S3). Cada valor de fábrica reproduce el comportamiento de antes. Solo `core.rule.update` los cambia (R11).
 * Los lectores reciben el RuleConfig de la carga, no consultan la base.
 */
final class ConflictParameters
{
    public const string TYPICAL_STUDENT_UNIQUE_ONLY_SETTING = 'scheduling.typical_student_unique_only';

    public const string TYPICAL_STUDENT_PACKAGES_SETTING = 'scheduling.typical_student_first_semester_packages';

    public const string ROOM_OVERBOOKING_SETTING = 'scheduling.room_capacity_overbooking_pct';

    public const string PRACTICE_ROOM_TYPES_SETTING = 'scheduling.lab_space_types';

    public const string QUOTA_OVERBOOKING_SETTING = 'scheduling.quota_overbooking_pct';

    public const string MAX_DISTINCT_ROOMS_SETTING = 'scheduling.distinct_rooms_allowed';

    public const string WARN_WEIGHTS_SETTING = 'scheduling.warn_weights';

    /**
     * Peso de cada aviso por omisión (S3); campo (`hc_03`) => peso.
     *
     * @var array<string, int>
     */
    public const array DEFAULT_WARN_WEIGHTS = ['hc_03' => 50, 'hc_04' => 50, 'hc_05' => 50, 'hc_06' => 50, 'hc_09' => 50, 'hc_10' => 50, 'hc_11' => 50, 'hc_12' => 50];

    private const int DEFAULT_WARN_WEIGHT = 50;

    /**
     * @var array<string, bool>
     */
    private const array DEFAULT_PRACTICE_TYPES = ['laboratorio' => true, 'taller' => true, 'sala_computo' => true, 'aula' => false, 'auditorio' => false];

    /**
     * @return list<SettingDefinition>
     */
    public static function definitions(): array
    {
        $permission = CorePermission::RuleUpdate;
        $make = fn (string $key, string $label, string $help, SettingType $type, mixed $default, array $rules = [], array $fields = [], ?string $unit = null, ?string $notice = null) => new SettingDefinition(
            $key, 'scheduling', 'Horarios', label: $label, help: $help, type: $type, default: $default, rules: $rules, fields: $fields, unit: $unit,
            permission: $permission, savedNotice: $notice, permissionOnly: true,
        );

        return [
            $make(self::TYPICAL_STUDENT_UNIQUE_ONLY_SETTING, 'El alumno tipo solo cuenta materias con un único grupo (HC-03)',
                'Si está encendido, dos grupos del mismo semestre reticular solo chocan cuando son los únicos de esas materias. Apagado, chocan aunque la materia tenga otros grupos.',
                SettingType::Boolean, true),
            $make(self::TYPICAL_STUDENT_PACKAGES_SETTING, 'Los paquetes de primer semestre cuentan como alumno tipo (HC-03)',
                'Si está encendido, los grupos que forman el paquete de primer semestre no pueden empalmarse entre sí.',
                SettingType::Boolean, true),
            $make(self::ROOM_OVERBOOKING_SETTING, 'Sobrecupo permitido sobre la capacidad del salón (HC-05)',
                'Cuántos por ciento puede pasar un grupo de la capacidad de su salón antes de contar como choque. 0 es lo de siempre: no puede pasar.',
                SettingType::Integer, 0, ['min:0', 'max:100'], unit: '%'),
            $make(self::PRACTICE_ROOM_TYPES_SETTING, 'Tipos de espacio que cuentan para las prácticas (HC-06)',
                'Qué tipos de salón sirven para las prácticas de una materia con laboratorio.',
                SettingType::BooleanTable, self::DEFAULT_PRACTICE_TYPES, fields: self::practiceTypeFields()),
            $make(self::QUOTA_OVERBOOKING_SETTING, 'Sobrecupo permitido sobre la capacidad del grupo (HC-07)',
                'Cuántos por ciento pueden pasar los cupos por carrera (y lo que apartan las propuestas) la capacidad del grupo antes de contar como choque. 0 es sin sobrecupo.',
                SettingType::Integer, 0, ['min:0', 'max:100'], unit: '%'),
            $make(self::MAX_DISTINCT_ROOMS_SETTING, 'Salones distintos permitidos en un grupo (HC-23)',
                'Cuántos salones distintos pueden usar las sesiones de un grupo antes de que se marque. 1 es lo de siempre.',
                SettingType::Integer, 1, ['min:1', 'max:10'], unit: 'salones'),
            $make(self::WARN_WEIGHTS_SETTING, 'Peso de los choques en Avisa',
                'Cuánto pesa en el motor cada choque que está en Avisa, de 0 a 100. Aplica desde la siguiente corrida.',
                SettingType::IntegerTable, self::DEFAULT_WARN_WEIGHTS, ['min:0', 'max:100'], self::warnWeightFields(), 'puntos',
                'Los pesos aplican desde la siguiente corrida del motor.'),
        ];
    }

    /**
     * El sobrecupo permitido sobre la capacidad del salón, en porcentaje (HC-05).
     */
    public static function roomOverbookingPct(RuleConfig $config): int
    {
        return self::percent($config, self::ROOM_OVERBOOKING_SETTING);
    }

    /**
     * HC-03: solo cuentan los grupos que son la única opción de su materia (sí de fábrica).
     */
    public static function typicalStudentUniqueOnly(RuleConfig $config): bool
    {
        return self::param($config, self::TYPICAL_STUDENT_UNIQUE_ONLY_SETTING) !== false;
    }

    /**
     * HC-03: también se revisan los paquetes de primer semestre (sí de fábrica).
     */
    public static function typicalStudentPackages(RuleConfig $config): bool
    {
        return self::param($config, self::TYPICAL_STUDENT_PACKAGES_SETTING) !== false;
    }

    /**
     * Capacidad máxima de grupo que admite un salón con el sobrecupo (HC-05).
     */
    public static function roomLimit(RuleConfig $config, int $roomCapacity): int
    {
        return intdiv($roomCapacity * (100 + self::percent($config, self::ROOM_OVERBOOKING_SETTING)), 100);
    }

    /**
     * Suma máxima de cupos de un grupo con el sobrecupo (HC-07).
     */
    public static function quotaLimit(RuleConfig $config, int $groupCapacity): int
    {
        return intdiv($groupCapacity * (100 + self::percent($config, self::QUOTA_OVERBOOKING_SETTING)), 100);
    }

    /**
     * Los tipos de salón que cuentan como espacio de práctica (HC-06), en el orden de RoomType.
     *
     * @return list<RoomType>
     */
    public static function practiceTypes(RuleConfig $config): array
    {
        $table = self::table($config, self::PRACTICE_ROOM_TYPES_SETTING, self::DEFAULT_PRACTICE_TYPES);

        $types = array_values(array_filter(
            [RoomType::Laboratorio, RoomType::Taller, RoomType::SalaComputo, RoomType::Aula, RoomType::Auditorio],
            fn (RoomType $type): bool => (bool) ($table[$type->value] ?? false),
        ));

        // Una lista vacía no tendría dónde hacer prácticas: cae a los valores de fábrica (supuesto por confirmar).
        return $types !== [] ? $types : array_values(array_filter(RoomType::cases(), fn (RoomType $type): bool => $type->isPracticeSpace()));
    }

    public static function isPracticeSpace(RuleConfig $config, RoomType $type): bool
    {
        return in_array($type, self::practiceTypes($config), true);
    }

    /**
     * Los tipos de espacio de práctica en una frase para los mensajes (HC-06): «laboratorio, taller o sala de cómputo».
     */
    public static function practiceTypesPhrase(RuleConfig $config): string
    {
        $labels = array_map(fn (RoomType $type): string => mb_strtolower($type->label()), self::practiceTypes($config));

        return count($labels) > 1 ? implode(', ', array_slice($labels, 0, -1)).' o '.end($labels) : ($labels[0] ?? 'laboratorio');
    }

    /**
     * Salones distintos que admite un grupo (HC-23).
     */
    public static function maxDistinctRooms(RuleConfig $config): int
    {
        return max(1, self::int($config, self::MAX_DISTINCT_ROOMS_SETTING, 1));
    }

    /**
     * `HC-03` => peso, para el contrato v2 (`warn_weights`).
     *
     * @return array<string, int>
     */
    public static function warnWeightsByRule(RuleConfig $config): array
    {
        $table = self::table($config, self::WARN_WEIGHTS_SETTING, self::DEFAULT_WARN_WEIGHTS);
        $weights = [];

        foreach (self::DEFAULT_WARN_WEIGHTS as $field => $default) {
            $weights[strtoupper(str_replace('_', '-', $field))] = self::weight($table[$field] ?? $default);
        }

        return $weights;
    }

    /**
     * El peso del aviso de la regla; 50 si no tiene campo.
     */
    public static function warnWeight(RuleConfig $config, string $rule): int
    {
        return self::warnWeightsByRule($config)[$rule] ?? self::DEFAULT_WARN_WEIGHT;
    }

    /**
     * @return array<string, string>
     */
    private static function practiceTypeFields(): array
    {
        $fields = [];
        foreach ([RoomType::Laboratorio, RoomType::Taller, RoomType::SalaComputo, RoomType::Aula, RoomType::Auditorio] as $type) {
            $fields[$type->value] = $type->label();
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    private static function warnWeightFields(): array
    {
        $fields = [];
        foreach (array_keys(self::DEFAULT_WARN_WEIGHTS) as $field) {
            $fields[$field] = strtoupper(str_replace('_', '-', $field));
        }

        return $fields;
    }

    private static function percent(RuleConfig $config, string $key): int
    {
        return min(100, max(0, self::int($config, $key, 0)));
    }

    private static function weight(mixed $value): int
    {
        return is_int($value) && $value >= 0 && $value <= 100 ? $value : self::DEFAULT_WARN_WEIGHT;
    }

    private static function int(RuleConfig $config, string $key, int $fallback): int
    {
        $value = self::param($config, $key);

        return is_int($value) ? $value : $fallback;
    }

    /**
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private static function table(RuleConfig $config, string $key, array $fallback): array
    {
        $value = self::param($config, $key);

        return is_array($value) ? $value + $fallback : $fallback;
    }

    /**
     * Una configuración armada antes de declarar el parámetro no lo trae: vale lo de fábrica.
     */
    private static function param(RuleConfig $config, string $key): mixed
    {
        try {
            return $config->param($key);
        } catch (\OutOfBoundsException) {
            return null;
        }
    }
}
