<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Navigation\NavigationItem;

/**
 * El enfoque del jefe de departamento (MN-08, tarea 1.97): con su perfil activo de jefe de departamento, el menú no le
 * muestra las áreas de Recursos humanos (Docentes) ni de Servicios escolares (Alumnos, Materias por colocar), aunque sean
 * las de su propio departamento (también el jefe de Servicios Escolares y el de Recursos Humanos). Sus otros perfiles y el
 * admin no cambian.
 *
 * Solo oculta: las entradas salen del menú, del buscador (Ctrl K), de la banda, de los atajos de Inicio y de las páginas
 * recientes, todos por NavigationItem::isVisibleTo. Las rutas no se bloquean: la validación de catálogos enlaza a la ficha
 * del docente, a su disponibilidad y a la lista, y abren con su permiso.
 *
 * Sin estado (Octane): todo se decide con lo que trae el contexto; la lista de áreas es constante. Una sola decisión,
 * hides(), para que la tarea 1.98 («jefe enfocado») la amplíe con una lista de lo permitido.
 */
final class DepartmentHeadFocus
{
    /**
     * Las áreas del menú que no ve el jefe de departamento (MN-08).
     *
     * @var list<NavigationArea>
     */
    public const array HIDDEN_AREAS = [NavigationArea::RecursosHumanos, NavigationArea::ServiciosEscolares];

    /**
     * Si el enfoque oculta la entrada al usuario del contexto: su perfil activo es jefe de departamento y la entrada es de
     * un área oculta (MN-08).
     */
    public function hides(Actor $context, NavigationItem $item): bool
    {
        return $this->appliesTo($context) && in_array($item->area, self::HIDDEN_AREAS, true);
    }

    /**
     * Si el enfoque aplica al contexto: su perfil activo es jefe de departamento.
     */
    public function appliesTo(Actor $context): bool
    {
        return $context->activeRole() === Role::JefeDepartamento;
    }
}
