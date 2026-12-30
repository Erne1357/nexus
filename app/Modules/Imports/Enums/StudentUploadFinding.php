<?php

namespace App\Modules\Imports\Enums;

/**
 * Lo que encuentra la revisión de una subida de alumnos y kárdex (`sp.sii_student_review`): los errores impiden aplicarla y los
 * avisos no.
 */
enum StudentUploadFinding: string
{
    case EmptyStudents = 'empty_students';
    case EmptyHistory = 'empty_history';
    case MissingStudents = 'missing_students';
    case UnknownPlan = 'unknown_plan';
    case UnknownCampus = 'unknown_campus';
    case UnknownStatus = 'unknown_status';
    case UnknownSpecialty = 'unknown_specialty';
    case HistoryWithoutStudent = 'history_without_student';
    case UnknownSubject = 'unknown_subject';
    case UnknownMark = 'unknown_mark';
    case InvalidTerm = 'invalid_term';

    public function label(): string
    {
        return match ($this) {
            self::EmptyStudents => 'El archivo de alumnos no trae ningún alumno',
            self::EmptyHistory => 'El archivo de historia no trae ningún renglón',
            self::MissingStudents => 'Alumnos de Nexus que no vienen en el archivo. No cambian',
            self::UnknownPlan => 'Alumnos de una retícula que no está en Nexus. No se cargan',
            self::UnknownCampus => 'Alumnos con un campus que no se reconoce. No se cargan',
            self::UnknownStatus => 'Alumnos con un estatus del SII que Nexus no conoce. Quedan inactivos',
            self::UnknownSpecialty => 'Alumnos con una especialidad que no está en su plan',
            self::HistoryWithoutStudent => 'Calificaciones de alumnos que no se cargan',
            self::UnknownSubject => 'Calificaciones de una clave que no está en Nexus. No se cargan',
            self::UnknownMark => 'Calificaciones sin resultado del SII. No se cargan',
            self::InvalidTerm => 'Calificaciones con un periodo que no existe. Se cargan sin periodo',
        };
    }
}
