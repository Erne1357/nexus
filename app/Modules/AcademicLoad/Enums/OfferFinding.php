<?php

namespace App\Modules\AcademicLoad\Enums;

/**
 * Lo que encuentra la revisión de una subida de la oferta del SII (`sp.sii_offer_review`): los errores impiden aplicarla y
 * los avisos no.
 */
enum OfferFinding: string
{
    case EmptyFile = 'empty_file';
    case OtherTerm = 'other_term';
    case DuplicateGroup = 'duplicate_group';
    case IncompleteSchedules = 'incomplete_schedules';
    case UnknownSubject = 'unknown_subject';
    case MissingParent = 'missing_parent';
    case WithoutSchedule = 'without_schedule';
    case SessionWithoutGroup = 'session_without_group';
    case UnusableSession = 'unusable_session';
    case SecondBlock = 'second_block';
    case UnknownRoom = 'unknown_room';
    case UnknownTeacher = 'unknown_teacher';
    case RoomClash = 'room_clash';
    case TeacherClash = 'teacher_clash';

    public function label(): string
    {
        return match ($this) {
            self::EmptyFile => 'El archivo de grupos no trae ningún grupo',
            self::OtherTerm => 'Renglones de otro periodo',
            self::DuplicateGroup => 'Grupos repetidos en el archivo',
            self::IncompleteSchedules => 'Grupos sin horario: el archivo de horarios parece incompleto o de otro día',
            self::UnknownSubject => 'Grupos con una clave que no está en Nexus. No entran a la oferta',
            self::MissingParent => 'Paralelos cuyo grupo principal no viene en el archivo',
            self::WithoutSchedule => 'Grupos sin horario',
            self::SessionWithoutGroup => 'Clases de grupos que no vienen en el archivo de grupos. No entran a la oferta',
            self::UnusableSession => 'Clases con un día o una hora que no se reconoce. No entran a la oferta',
            self::SecondBlock => 'Clases con día 9 a 13 del SII, leídas como segundo bloque de lunes a viernes',
            self::UnknownRoom => 'Clases en salones que no están en Nexus',
            self::UnknownTeacher => 'Docentes que no están en Nexus',
            self::RoomClash => 'Pares de clases en el mismo salón y hora',
            self::TeacherClash => 'Pares de clases con el mismo docente y hora',
        };
    }
}
