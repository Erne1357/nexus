<?php

namespace App\Modules\Core\Authorization;

/**
 * Una pestaña que la jefa de una unidad reparte entre su personal de área (CO-14): una entrada de su espacio de trabajo
 * con los permisos de gestión que la hacen funcionar. La declara el módulo dueño de la pantalla (unitTabs() de su
 * provider) para la unidad `unitCode`. En `role_assignments.permission_limit` se guardan las claves de permiso, no la
 * clave de la pestaña: Core no conoce a los módulos de la derecha. Una pestaña está dada si todas sus claves están en el
 * límite.
 */
final readonly class UnitTab
{
    /**
     * @param  list<Permission>  $permissions
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $icon,
        public array $permissions,
        public string $unitCode,
    ) {}

    /**
     * Las claves de sus permisos.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(fn (Permission $permission): string => (string) $permission->value, $this->permissions);
    }

    /**
     * Si el límite la da: nulo (todo lo del puesto) o con todas sus claves.
     *
     * @param  list<string>|null  $limit
     */
    public function isIn(?array $limit): bool
    {
        return $limit === null || array_all($this->keys(), fn (string $key): bool => in_array($key, $limit, true));
    }
}
