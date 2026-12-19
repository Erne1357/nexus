<?php

namespace App\Modules\Core\Enums;

/**
 * Sección de trabajo del menú por puesto (MN-10, spec del menú por puesto §5.1). El orden de los casos es el orden del
 * menú. Cada entrada la deriva de su área y su grupo (`forPlacement`) y solo la declara si es una excepción.
 */
enum WorkSection: string
{
    case Validacion = 'validacion';
    case CargaSemestre = 'carga_semestre';
    case Unidad = 'unidad';
    case Comunicacion = 'comunicacion';
    case Configuracion = 'configuracion';
    case Personal = 'personal';

    /**
     * La sección de una entrada según su área y su grupo (criterio de §5.1; supuesto por confirmar).
     */
    public static function forPlacement(NavigationArea $area, ?NavigationGroup $group): self
    {
        return match (true) {
            $area === NavigationArea::MiEspacio => self::Personal,
            $area === NavigationArea::CargaAcademica => self::CargaSemestre,
            $area === NavigationArea::Comunicacion => self::Comunicacion,
            $area === NavigationArea::Academico && $group === NavigationGroup::Validacion => self::Validacion,
            $area === NavigationArea::Administracion && $group === NavigationGroup::Configuracion => self::Configuracion,
            default => self::Unidad,
        };
    }

    /** Palabras que no caben en la franja, con su guion suave (U+00AD). */
    private const array SOFT_HYPHENS = [
        'departamento' => 'depar­tamento',
        'Institución' => 'Insti­tución',
        'Comunicación' => 'Comuni­cación',
        'Configuración' => 'Configu­ración',
    ];

    /**
     * Encabezado de la sección; `Unidad` se nombra por el alcance del puesto y `Personal` va sin encabezado.
     */
    public function label(?ScopeKind $scope = null): string
    {
        return match ($this) {
            self::Validacion => 'Validación',
            self::CargaSemestre => 'Carga del semestre',
            self::Unidad => match ($scope ?? ScopeKind::Institution) {
                ScopeKind::Unit => 'Mi departamento',
                ScopeKind::Career => 'Mi carrera',
                ScopeKind::Institution => 'Institución',
            },
            self::Comunicacion => 'Comunicación y Difusión',
            self::Configuracion => 'Configuración',
            self::Personal => '',
        };
    }

    /**
     * El nombre en la franja de la tableta (64 px): el mismo, con guiones suaves en las palabras que no caben en una línea,
     * para que se partan con guion y no a media sílaba. La sección personal se llama «Mi espacio» (supuesto por confirmar).
     */
    public function railLabel(?ScopeKind $scope = null): string
    {
        if ($this === self::Personal) {
            return 'Mi espacio';
        }

        return strtr($this->label($scope), self::SOFT_HYPHENS);
    }

    /**
     * Heroicon de MaryUI de la sección, para la franja de la tableta (maquetas D del menú por puesto).
     */
    public function icon(): string
    {
        return match ($this) {
            self::Validacion => 'o-check-badge',
            self::CargaSemestre => 'o-table-cells',
            self::Unidad => 'o-building-office-2',
            self::Comunicacion => 'o-megaphone',
            self::Configuracion => 'o-cog-6-tooth',
            self::Personal => 'o-user-circle',
        };
    }
}
