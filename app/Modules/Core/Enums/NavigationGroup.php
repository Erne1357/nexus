<?php

namespace App\Modules\Core\Enums;

/**
 * Grupo del menú dentro de un área (DESIGN.md "Navigation", MN-01): Académico lleva la validación de catálogos y, después, la experiencia académica (las equivalencias de materias, tarea 1.118), Carga
 * académica se agrupa por etapa del semestre, en el orden de Stage (tarea 1.24.6), y Administración por propósito. El orden de los casos es el orden del
 * menú dentro de su área. El encabezado del grupo solo se muestra si el área tiene al menos dos grupos
 * visibles y suficientes entradas (Navigation::visibleByArea).
 */
enum NavigationGroup: string
{
    case Validacion = 'validacion';
    case Experiencia = 'experiencia';
    case Propuesta = 'propuesta';
    case Horarios = 'horarios';
    case Asignacion = 'asignacion';
    case CierrePublicacion = 'cierre_publicacion';
    case Institucion = 'institucion';
    case Catalogos = 'catalogos';
    case Datos = 'datos';
    case Configuracion = 'configuracion';

    /**
     * Nombre para la interfaz.
     */
    public function label(): string
    {
        return match ($this) {
            self::Validacion => 'Validación',
            self::Experiencia => 'Experiencia académica',
            self::Propuesta => 'Propuesta',
            self::Horarios => 'Horarios',
            self::Asignacion => 'Asignación',
            self::CierrePublicacion => 'Cierre y publicación',
            self::Institucion => 'Institución',
            self::Catalogos => 'Catálogos',
            self::Datos => 'Datos',
            self::Configuracion => 'Configuración',
        };
    }

    /**
     * El área a la que pertenece: una entrada solo puede ir en un grupo de su área.
     */
    public function area(): NavigationArea
    {
        return match ($this) {
            self::Validacion, self::Experiencia => NavigationArea::Academico,
            self::Propuesta, self::Horarios, self::Asignacion, self::CierrePublicacion => NavigationArea::CargaAcademica,
            self::Institucion, self::Catalogos, self::Datos, self::Configuracion => NavigationArea::Administracion,
        };
    }
}
