<?php

namespace App\Modules\Communication;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Authorization\UnitTab;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Students\Enums\StudentsPermission;

/**
 * Módulo Communication: el espacio de trabajo del Departamento de Comunicación y Difusión (CO-01, tarea 1.34). Tiene sus
 * pantallas y su área del menú; los datos que maneja viven en su dueño (las fotos del personal en Core, las de los
 * alumnos y sus solicitudes de credencial en Students), y escribe con sus Actions. Va a la derecha de Students en el
 * mapa de dependencias (docs/dominio/modelo-de-datos.md).
 *
 * Sus permisos son de Core (y `students.photo.manage`, de Students) y aplican a la unidad COMUNICACION (appliesTo()); por eso no declara los suyos.
 */
final class CommunicationServiceProvider extends ModuleServiceProvider
{
    /**
     * CO-14: las pestañas que la jefa reparte entre su personal de área, con los permisos que verifica cada pantalla.
     * «Plazos» de las solicitudes va con «Solicitudes de credencial»; «Avisos» y «Atajos» son dos pestañas de la misma
     * pantalla (supuesto por confirmar). «Personal» (`core.unit_staff.appoint`) nunca se reparte (CO-02).
     *
     * @return list<UnitTab>
     */
    public function unitTabs(): array
    {
        return [
            new UnitTab('student_photos', 'Fotos de alumnos', 'Sube y cambia las fotos de los alumnos.', 'o-identification', [StudentsPermission::PhotoManage], OrgTree::COMMUNICATION),
            new UnitTab('staff_photos', 'Fotos del personal', 'Sube y quita las fotos del personal.', 'o-camera', [CorePermission::StaffPhotoManage], OrgTree::COMMUNICATION),
            new UnitTab('credential_requests', 'Solicitudes de credencial', 'Atiende las solicitudes y fija sus plazos.', 'o-inbox-arrow-down', [StudentsPermission::CredentialRequestManage], OrgTree::COMMUNICATION),
            new UnitTab('login_notices', 'Avisos', 'Crea, ordena y apaga los avisos de la pantalla de acceso.', 'o-megaphone', [CorePermission::LoginNoticeView, CorePermission::LoginNoticeManage], OrgTree::COMMUNICATION),
            new UnitTab('login_shortcuts', 'Atajos', 'Crea, ordena y apaga los atajos de la pantalla de acceso.', 'o-link', [CorePermission::LoginShortcutView, CorePermission::LoginShortcutManage], OrgTree::COMMUNICATION),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavigationItem('Personal', 'communication.staff', 'o-user-plus', NavigationArea::Comunicacion,
                visible: static fn (Actor $context): bool => $context->allowsAny(CorePermission::UnitStaffAppoint)),
            new NavigationItem('Fotos del personal', 'communication.staff-photos', 'o-camera', NavigationArea::Comunicacion,
                visible: static fn (Actor $context): bool => $context->allowsAny(CorePermission::StaffPhotoManage)),
            new NavigationItem('Fotos de alumnos', 'communication.student-photos', 'o-identification', NavigationArea::Comunicacion,
                visible: static fn (Actor $context): bool => $context->allowsAny(StudentsPermission::PhotoManage)),
            new NavigationItem('Solicitudes de credencial', 'communication.credential-requests', 'o-inbox-arrow-down', NavigationArea::Comunicacion,
                visible: static fn (Actor $context): bool => $context->allowsAny(StudentsPermission::CredentialRequestManage)),
            // La misma pantalla que «Avisos y atajos» de Configuración, que ve quien administra los puestos y permisos (el
            // admin): aquí, para los demás que la manejan, la jefa y el personal de Comunicación y Difusión.
            new NavigationItem('Avisos y atajos', 'core.login-content', 'o-megaphone', NavigationArea::Comunicacion,
                visible: static fn (Actor $context): bool => ! $context->allowsAny(CorePermission::AuthzView)
                    && ($context->allowsAny(CorePermission::LoginNoticeView) || $context->allowsAny(CorePermission::LoginShortcutView))),
        ];
    }
}
