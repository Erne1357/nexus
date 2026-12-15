<?php

namespace App\Modules\Core\Rules\Conflicts;

use App\Modules\Core\Enums\ConflictRuleFamily as Family;
use App\Modules\Core\Enums\ConflictRuleKind as Kind;
use App\Modules\Core\Enums\RuleState as State;
use OutOfBoundsException;

/**
 * Catálogo en código de los choques configurables (RC-01 a RC-03): HC-01 a HC-13, HC-22 a HC-24 y SC-01 a SC-09.
 * Inmutable y sin estado mutable: build() memoiza en una variable estática local (objetos readonly, segura en Octane).
 */
final class ConflictRuleCatalog
{
    /** @return array<string, ConflictRuleDefinition> */
    public static function all(): array
    {
        return self::build();
    }

    public static function get(string $id): ConflictRuleDefinition
    {
        return self::build()[$id]
            ?? throw new OutOfBoundsException("La regla «{$id}» no está en el catálogo de choques.");
    }

    public static function has(string $id): bool
    {
        return isset(self::build()[$id]);
    }

    /**
     * Los ids de una familia (y, si se pide, solo de las reglas de ese tipo o de ese estado de fábrica), en el orden del
     * catálogo. Quien necesite «las reglas de salón» las pide aquí en vez de copiar una lista de ids.
     *
     * @return list<string>
     */
    public static function idsOf(Family $family, ?Kind $kind = null, ?State $defaultState = null): array
    {
        return array_values(array_map(
            fn (ConflictRuleDefinition $rule): string => $rule->id,
            array_filter(self::build(), fn (ConflictRuleDefinition $rule): bool => $rule->family === $family
                && ($kind === null || $rule->kind === $kind)
                && ($defaultState === null || $rule->defaultState === $defaultState)),
        ));
    }

    /**
     * Las reglas blandas (SC-xx), en el orden del catálogo.
     *
     * @return list<string>
     */
    public static function softIds(): array
    {
        return array_values(array_map(
            fn (ConflictRuleDefinition $rule): string => $rule->id,
            array_filter(self::build(), fn (ConflictRuleDefinition $rule): bool => $rule->kind === Kind::Soft),
        ));
    }

    /**
     * Las reglas con candado físico (RC-03): solo admiten Bloquea.
     *
     * @return list<string>
     */
    public static function physicalIds(): array
    {
        return array_values(array_map(
            fn (ConflictRuleDefinition $rule): string => $rule->id,
            array_filter(self::build(), fn (ConflictRuleDefinition $rule): bool => $rule->lock?->isPhysical() === true),
        ));
    }

    /**
     * Las reglas que se deciden por el departamento que imparte el grupo (RC-02): HC-04, HC-05, HC-06, HC-09 y HC-12.
     *
     * @return list<string>
     */
    public static function groupScopedIds(): array
    {
        return ['HC-04', 'HC-05', 'HC-06', 'HC-09', 'HC-12'];
    }

    /**
     * Reglas de proceso (HC-14 a HC-21) y umbrales que viven en el código: solo lectura, no configurables.
     *
     * @return list<array{id: string, label: string, summary: string}>
     */
    public static function processRules(): array
    {
        return [
            ['id' => 'HC-14', 'label' => 'Revisiones de catálogos antes de salir de borrador', 'summary' => 'La carga de un departamento no sale de borrador hasta que estén validadas las revisiones generales abiertas del periodo (y la de sus salones, si la modalidad usa salones).'],
            ['id' => 'HC-15', 'label' => 'Requisitos para cerrar y publicar', 'summary' => 'Cero choques duros, todos los grupos con horario, docente y salón (o una justificación del jefe) y sin solicitudes, acuerdos o compartidos pendientes.'],
            ['id' => 'HC-16', 'label' => 'Motivo al saltarse el ranking', 'summary' => 'Asignar a un docente que no es el primer lugar del ranking del grupo exige un motivo escrito; se guarda con la posición que tenía.'],
            ['id' => 'HC-17', 'label' => 'Oferta visible para los docentes', 'summary' => 'Toda la oferta de un departamento es visible para sus docentes activos desde que la carga entra a asignación; no hay forma de ocultar un grupo.'],
            ['id' => 'HC-18', 'label' => 'Bitácora inmutable', 'summary' => 'Ningún registro de bitácora, transición o foto se edita ni se borra.'],
            ['id' => 'HC-19', 'label' => 'Requisitos de inscripción (R3)', 'summary' => 'Un alumno inscribe una materia solo si aprobó su seriación, no la tiene aprobada, hay cupo en su carrera y no se empalma con sus otros grupos.'],
            ['id' => 'HC-20', 'label' => 'Propuesta de carrera aceptada antes de salir de borrador', 'summary' => 'La carga no sale de borrador sin al menos una parte aceptada del departamento en una propuesta de carrera del periodo y la modalidad.'],
            ['id' => 'HC-21', 'label' => 'Buscar docentes de otros departamentos', 'summary' => 'El jefe o el JPD asigna a un docente activo de cualquier departamento que halle por nombre o RFC. La búsqueda pide 3 caracteres y muestra 10 resultados.'],
            ['id' => 'SEL-03', 'label' => 'Margen de cupo en salas y laboratorios', 'summary' => 'Una sala o laboratorio se ofrece con hasta 10 lugares de sobra sobre el cupo; el umbral vive en el código.'],
            ['id' => 'SV-01', 'label' => 'Corrida del motor perdida', 'summary' => 'Una corrida en curso que no se movió en 20 minutos se da por perdida al lanzar otra; el umbral vive en el código.'],
        ];
    }

    /** @return array<string, ConflictRuleDefinition> */
    private static function build(): array
    {
        static $cache = null;

        return $cache ??= self::assemble();
    }

    /** @return array<string, ConflictRuleDefinition> */
    private static function assemble(): array
    {
        $blocks = [State::Blocks, State::Warns, State::Off];
        $soft = [State::Warns, State::Off];
        $all = ['editor', 'tablero', 'asignacion', 'seleccion', 'motor'];
        $hard = fn (
            string $id, Family $family, string $label, string $summary, string $origin, array $applies,
            array $parameters = [], State $default = State::Blocks, ?array $states = null, ?ConflictRuleLock $lock = null,
        ) => new ConflictRuleDefinition($id, Kind::Hard, $family, $label, $summary, $states ?? $blocks, $default, $lock, $parameters, $origin, $applies);
        $pref = fn (string $id, Family $family, string $label, string $summary, string $origin, array $parameters = ['solver.soft_weights']) => new ConflictRuleDefinition(
            $id, Kind::Soft, $family, $label, $summary, $soft, State::Warns, null, $parameters, $origin, ['tablero', 'motor'],
        );

        $c7 = 'Decisión del ITCJ (2026-12-14, C7)';
        $supuesto = 'Supuesto';
        $physical = 'Supuesto (la base lo impone con una restricción de exclusión; físico)';

        $rules = [
            $hard('HC-01', Family::Teachers, 'Docente en dos lugares a la vez', 'Un docente no puede tener dos sesiones que se empalmen el mismo día, en ningún campus.', $physical, $all, [], State::Blocks, [State::Blocks], ConflictRuleLock::physical()),
            $hard('HC-02', Family::Rooms, 'Salón doble', 'Un salón no puede tener dos sesiones que se empalmen el mismo día.', $physical, ['editor', 'tablero', 'seleccion', 'motor'], [], State::Blocks, [State::Blocks], ConflictRuleLock::physical()),
            $hard('HC-03', Family::Groups, 'Empalme del alumno tipo', 'Dos grupos del mismo semestre reticular, plan y campus no se empalman si son los únicos de esas materias; incluye los paquetes de primer semestre.', $c7, ['editor', 'tablero', 'motor'], ['scheduling.typical_student_unique_only', 'scheduling.typical_student_first_semester_packages', 'scheduling.warn_weights'], State::Warns),
            $hard('HC-04', Family::Groups, 'Ventana horaria de la modalidad', 'Las sesiones caen dentro de la ventana de la modalidad del grupo (los números viven en el perfil de la modalidad) y se alinean a su bloque.', $supuesto, ['editor', 'tablero', 'motor'], ['scheduling.warn_weights']),
            $hard('HC-05', Family::Rooms, 'Capacidad del salón', 'La capacidad del grupo no puede exceder la del salón de ninguna de sus sesiones.', $supuesto, ['editor', 'tablero', 'seleccion', 'motor'], ['scheduling.room_capacity_overbooking_pct', 'scheduling.warn_weights']),
            $hard('HC-06', Family::Rooms, 'Tipo de espacio de las prácticas', 'Una materia con laboratorio solo tiene sesiones prácticas en los tipos de espacio que cuentan como laboratorio.', $supuesto, ['editor', 'tablero', 'seleccion', 'motor'], ['scheduling.lab_space_types', 'scheduling.warn_weights']),
            $hard('HC-07', Family::Groups, 'Cupos por carrera dentro de la capacidad', 'La suma de los cupos por carrera y de los lugares que apartan los compartidos propuestos no excede la capacidad del grupo.', $supuesto, ['editor', 'tablero', 'asignacion', 'motor'], ['scheduling.quota_overbooking_pct']),
            $hard('HC-08', Family::Teachers, 'Horas del docente dentro de su banda', 'Las horas del docente en el periodo, de todos los campus, más las externas no pasan de sus horas base más la tolerancia.', 'Lineamiento: reglamento-docente-tecnm#art-147 (aviso por decisión del 2026-11-26)', ['tablero', 'asignacion', 'seleccion', 'motor'], ['staffing.extra_hours_tolerance', 'staffing.honorarios_max_hours', 'staffing.hours_over_appointment_before_honorarios'], State::Warns, [State::Blocks, State::Warns], ConflictRuleLock::guideline('reglamento-docente-tecnm#art-147')),
            $hard('HC-09', Family::Teachers, 'Docente en bloque no disponible', 'Un docente no puede ser asignado en bloques que marcó como no disponibles en el periodo.', $supuesto, ['editor', 'tablero', 'asignacion', 'motor'], ['scheduling.warn_weights']),
            $hard('HC-10', Family::Rooms, 'Salón de otro departamento sin préstamo', 'Un salón con departamento dueño solo se usa por otro departamento con un préstamo aceptado que cubra el día y la hora.', $supuesto, ['editor', 'tablero', 'seleccion', 'motor'], ['scheduling.warn_weights']),
            $hard('HC-11', Family::Rooms, 'Salón bloqueado', 'Un salón no puede usarse en los bloques que tiene bloqueados.', $supuesto, ['editor', 'tablero', 'seleccion', 'motor'], ['scheduling.warn_weights']),
            $hard('HC-12', Family::Groups, 'Horas semanales del grupo', 'Las horas semanales del grupo igualan las de teoría y práctica de la materia, con la tolerancia de la modalidad.', $c7, ['editor', 'tablero', 'motor'], ['scheduling.weekly_hours_tolerance', 'scheduling.warn_weights'], State::Warns),
            $hard('HC-13', Family::Structure, 'Grupos de materias y planes activos', 'Solo se crean grupos de materias activas, de planes activos y de carreras ofrecidas en el campus del grupo.', $supuesto, ['editor', 'tablero', 'motor']),
            $hard('HC-22', Family::Teachers, 'Tope de la plaza administrativa y de honorarios', 'Quien tiene plaza administrativa o honorarios no pasa del tope de horas de su plaza más las extra.', 'Decisión del ITCJ (2026-11-27)', ['tablero', 'asignacion', 'seleccion'], ['staffing.administrative_max_hours', 'staffing.max_hours_with_honorarios']),
            $hard('HC-23', Family::Rooms, 'Salones distintos en un grupo', 'Marca los grupos cuyas sesiones usan más de un salón distinto.', 'Decisión del ITCJ (2026-12-08)', ['tablero', 'seleccion'], ['scheduling.distinct_rooms_allowed'], State::Warns, $soft),
            $hard('HC-24', Family::Teachers, 'Materias distintas del docente', 'Un docente de asignatura o de carrera no tiene más de 3 materias distintas en su carga (arts. 155 y 156 del Reglamento docente).', 'Lineamiento: reglamento-docente-tecnm#art-156 (C6)', ['tablero', 'asignacion', 'seleccion'], [], State::Warns, [State::Blocks, State::Warns], ConflictRuleLock::guideline('reglamento-docente-tecnm#art-156')),
            $pref('SC-01', Family::Groups, 'Materias del semestre en horas consecutivas', 'Las materias de un semestre reticular quedan en horas seguidas para el alumno tipo.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-02', Family::Groups, 'Sesiones en días distintos', 'Las sesiones de un grupo se reparten en días distintos.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-03', Family::Rooms, 'Salón por defecto de la materia', 'La materia se imparte en su salón por defecto o sugerido.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-04', Family::Teachers, 'Bloques preferidos del docente', 'El docente imparte en sus bloques preferidos.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-05', Family::Teachers, 'Sesiones compactas del docente', 'Un docente tiene sus sesiones compactas, con pocos huecos por día.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-06', Family::Teachers, 'Sin cambio de edificio entre horas seguidas', 'Un docente no cambia de edificio entre horas consecutivas.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-07', Family::Groups, 'Semestres consecutivos sin empalme', 'Materias de semestres consecutivos de una carrera no se empalman, para alumnos irregulares.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-08', Family::Teachers, 'Honorarios en turnos con disponibilidad', 'Un grupo con docente de honorarios se programa en los turnos donde declaró disponibilidad.', 'Decisión del ITCJ (2026-11-17)'),
            $pref('SC-09', Family::Teachers, 'Traslado entre campus', 'Entre dos sesiones seguidas en campus distintos quedan al menos los minutos de traslado.', 'Decisión del ITCJ (2026-11-07)', ['solver.soft_weights', 'staffing.min_campus_travel_minutes']),
        ];

        $indexed = [];
        foreach ($rules as $rule) {
            $indexed[$rule->id] = $rule;
        }

        return $indexed;
    }
}
