<?php

namespace App\Modules\Faculty\Enums;

use App\Modules\Core\Authorization\Dimension;
use App\Modules\Core\Authorization\LimitsStaffUnit;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Authorization\Permission;
use App\Modules\Core\Authorization\ReadsByAction;
use App\Modules\Core\Authorization\UnitApplicability;
use App\Modules\Core\Enums\OrgUnitKind;

/**
 * Permisos del módulo Faculty: docentes, sus asignaciones, su experiencia académica y sus usuarios. La clave es
 * `faculty.<recurso>.<accion>`. Los docentes son de todo el Tec: lo que es de un departamento declara la unidad y
 * nada declara campus. `faculty.teacher.view_all` no declara dimensiones: ve a todo docente, también al que no tiene
 * departamento. Solo lee; con él, las acciones que el puesto tiene alcanzan a todos (TeacherPolicy): es la regla
 * confirmada el 30 de octubre de 2026 de que la Subdirección ve y administra a todo docente. El directivo, que solo lo
 * tiene para leer, no administra a nadie (AZ-03).
 */
enum FacultyPermission: string implements LimitsStaffUnit, Permission
{
    use ReadsByAction;

    case TeacherViewAll = 'faculty.teacher.view_all';
    case TeacherView = 'faculty.teacher.view';
    case TeacherCreate = 'faculty.teacher.create';
    case TeacherUpdate = 'faculty.teacher.update';
    case TeacherManagePositions = 'faculty.teacher.manage_positions';
    case TeacherManageAvailability = 'faculty.teacher.manage_availability';
    case TeacherManageExternalLoads = 'faculty.teacher.manage_external_loads';
    case TeacherAdscribe = 'faculty.teacher.adscribe';
    case TeacherDeactivate = 'faculty.teacher.deactivate';
    case TeacherDisable = 'faculty.teacher.disable';
    case TeacherAddPosition = 'faculty.teacher.add_position';
    case TeacherQualificationManage = 'faculty.teacher_qualification.manage';
    case TeacherDepartmentRemove = 'faculty.teacher_department.remove';
    case TeacherDepartmentRemoveLast = 'faculty.teacher_department.remove_last';
    case TeacherDepartmentSetPrimary = 'faculty.teacher_department.set_primary';
    case TeacherUserProvision = 'faculty.teacher_user.provision';
    case TeacherUserInvite = 'faculty.teacher_user.invite';
    case TeacherStaffEmailUpdate = 'faculty.teacher_user.update_staff_email';

    public function label(): string
    {
        return match ($this) {
            self::TeacherViewAll => 'Ver a todos los docentes, también sin departamento',
            self::TeacherView => 'Ver docentes',
            self::TeacherCreate => 'Dar de alta docentes',
            self::TeacherUpdate => 'Editar los datos de un docente',
            self::TeacherManagePositions => 'Administrar las plazas de un docente',
            self::TeacherAddPosition => 'Agregar plazas a un docente',
            self::TeacherManageAvailability => 'Administrar la disponibilidad de un docente',
            self::TeacherManageExternalLoads => 'Administrar la carga académica en otra modalidad de un docente',
            self::TeacherAdscribe => 'Asignar a un docente que ya existe',
            self::TeacherDeactivate => 'Dar de baja o reactivar a un docente',
            self::TeacherDisable => 'Inhabilitar a un docente (fallecido o sin saber qué pasó)',
            self::TeacherQualificationManage => 'Administrar la experiencia académica en materias de un docente',
            self::TeacherDepartmentRemove => 'Desasignar a un docente de un departamento',
            self::TeacherDepartmentRemoveLast => 'Desasignar a un docente de su último departamento (lo da de baja)',
            self::TeacherDepartmentSetPrimary => 'Hacer principal una asignación',
            self::TeacherUserProvision => 'Dar de alta los usuarios de los docentes',
            self::TeacherUserInvite => 'Capturar el correo institucional de un docente y reenviar su invitación de acceso',
            self::TeacherStaffEmailUpdate => 'Cambiar el correo institucional de un docente que tiene otro puesto',
        };
    }

    public function dimensions(): array
    {
        return match ($this) {
            self::TeacherView,
            self::TeacherCreate,
            self::TeacherUpdate,
            self::TeacherManagePositions,
            self::TeacherManageAvailability,
            self::TeacherManageExternalLoads,
            self::TeacherDisable,
            self::TeacherAddPosition,
            self::TeacherQualificationManage,
            self::TeacherDepartmentRemove,
            self::TeacherDepartmentRemoveLast,
            self::TeacherDepartmentSetPrimary,
            self::TeacherUserInvite => [Dimension::Unit],
            default => [],
        };
    }

    public function isPersonal(): bool
    {
        return false;
    }

    /**
     * Lo académico (AZ-02, AZ-S16): a los departamentos académicos y a la Subdirección Académica. Lo de bajas y plazas
     * nuevas (CV25, confirmado el 30 de diciembre de 2026) no es de la jefatura de un departamento académico: aplica a la
     * Subdirección Académica y a Recursos Humanos, sin el tipo `DepartamentoAcademico`. Recursos Humanos además ve a los
     * docentes.
     */
    public function appliesTo(): ?UnitApplicability
    {
        return match ($this) {
            self::TeacherDisable,
            self::TeacherDepartmentRemove,
            self::TeacherDepartmentRemoveLast,
            self::TeacherAddPosition,
            self::TeacherViewAll => UnitApplicability::of(codes: [OrgTree::ACADEMIC, OrgTree::HUMAN_RESOURCES]),
            self::TeacherView => UnitApplicability::of([OrgUnitKind::DepartamentoAcademico], [OrgTree::ACADEMIC, OrgTree::HUMAN_RESOURCES]),
            default => UnitApplicability::academic(),
        };
    }

    /**
     * El `personal` solo aporta lo de Recursos Humanos desde Recursos Humanos (CV25).
     */
    public function staffUnitCode(): ?string
    {
        return match ($this) {
            self::TeacherViewAll,
            self::TeacherView,
            self::TeacherDisable,
            self::TeacherDepartmentRemove,
            self::TeacherDepartmentRemoveLast,
            self::TeacherAddPosition => OrgTree::HUMAN_RESOURCES,
            default => null,
        };
    }
}
