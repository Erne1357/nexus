<?php

namespace App\Modules\Staffing\Enums;

use App\Modules\Core\Authorization\Dimension;
use App\Modules\Core\Authorization\Permission;
use App\Modules\Core\Authorization\ReadsByAction;
use App\Modules\Core\Authorization\UnitApplicability;

/**
 * Permisos del módulo Staffing (docs/dominio/reglas-de-negocio.md, "Aprobaciones y permisos"): ver el ranking de un
 * grupo lo hacen los jefes, el jefe de proyecto docente y la Subdirección; asignar el docente, los jefes. La clave es
 * `staffing.<recurso>.<accion>`. El objetivo de los de gestión es un grupo: su modalidad y su departamento (unidad); lo que escribe sobre un grupo
 * (asignar el docente, pedir o aplicar un cambio) declara además su campus (AZ-S17, MS6; supuesto por confirmar).
 */
enum StaffingPermission: string implements Permission
{
    use ReadsByAction;

    case RankingView = 'staffing.ranking.view';
    case TeacherAssign = 'staffing.teacher.assign';
    case OfferView = 'staffing.offer.view';
    case MyLoadView = 'staffing.my_load.view';
    case TeacherLoadView = 'staffing.teacher_load.view';
    case ChangeRequestRequestOwn = 'staffing.change_request.request_own';
    case ChangeRequestRequest = 'staffing.change_request.request';
    case ChangeRequestView = 'staffing.change_request.view';
    case ChangeRequestDecide = 'staffing.change_request.decide';
    case ChangeRequestApplySchedule = 'staffing.change_request.apply_schedule';
    case ChangeRequestApplyRoom = 'staffing.change_request.apply_room';
    case SelectionManage = 'staffing.selection.manage';
    case SelectionView = 'staffing.selection.view';
    case SelectionPickOwn = 'staffing.selection.pick_own';
    case HonorariosAuthorize = 'staffing.honorarios.authorize';
    case LoadValidationCareer = 'staffing.load_validation.career';
    case LoadValidationDepartment = 'staffing.load_validation.department';

    public function label(): string
    {
        return match ($this) {
            self::RankingView => 'Ver el ranking de docentes de un grupo',
            self::TeacherAssign => 'Asignar el docente de un grupo',
            self::OfferView => 'Ver la oferta de mis departamentos',
            self::MyLoadView => 'Ver mi carga',
            self::TeacherLoadView => 'Ver la carga por docente de un departamento',
            self::ChangeRequestRequestOwn => 'Pedir un cambio en un grupo propio (docente)',
            self::ChangeRequestRequest => 'Pedir un cambio en un grupo de su carrera (coordinador)',
            self::ChangeRequestView => 'Ver las solicitudes de cambio de un departamento',
            self::ChangeRequestDecide => 'Aprobar o rechazar una solicitud de cambio',
            self::ChangeRequestApplySchedule => 'Aplicar un cambio de horario aprobado',
            self::ChangeRequestApplyRoom => 'Aplicar un cambio de salón aprobado',
            self::SelectionManage => 'Manejar el orden de selección de carga',
            self::SelectionView => 'Ver el orden de selección de carga de un departamento',
            self::SelectionPickOwn => 'Elegir mis grupos en mi turno de selección',
            self::HonorariosAuthorize => 'Autorizar las horas extra (honorarios) de los docentes de un departamento',
            self::LoadValidationCareer => 'Validar la carga de su carrera',
            self::LoadValidationDepartment => 'Validar la carga de un departamento',
        };
    }

    public function dimensions(): array
    {
        if ($this->isPersonal()) {
            return [];
        }

        return match ($this) {
            self::RankingView, self::TeacherLoadView, self::HonorariosAuthorize, self::ChangeRequestView, self::ChangeRequestDecide, self::SelectionManage, self::SelectionView => [Dimension::Modality, Dimension::Unit],
            self::TeacherAssign, self::ChangeRequestApplyRoom, self::LoadValidationDepartment => [Dimension::Modality, Dimension::Campus, Dimension::Unit],
            self::ChangeRequestRequest, self::ChangeRequestApplySchedule, self::LoadValidationCareer => [Dimension::Modality, Dimension::Campus, Dimension::Career],
            self::OfferView, self::MyLoadView, self::ChangeRequestRequestOwn, self::SelectionPickOwn => [],
        };
    }

    /**
     * «Mi espacio» (ADR-0018): la oferta de mis departamentos, mi carga y pedir un cambio en un grupo propio son del
     * docente sobre lo suyo (el dueño es el usuario del docente); no declaran dimensiones.
     */
    public function isPersonal(): bool
    {
        return match ($this) {
            self::OfferView, self::MyLoadView, self::ChangeRequestRequestOwn, self::SelectionPickOwn => true,
            default => false,
        };
    }

    /**
     * Lo académico (AZ-02, AZ-S16): a los departamentos académicos y a la Subdirección Académica.
     */
    public function appliesTo(): ?UnitApplicability
    {
        return $this->isPersonal() ? null : UnitApplicability::academic();
    }
}
