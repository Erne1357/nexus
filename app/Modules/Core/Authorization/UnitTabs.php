<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\ModuleServiceProvider;
use LogicException;

/**
 * Registro inmutable de las pestañas que se reparten entre el personal de área (CO-14), las que declaran los módulos en
 * unitTabs(), en el orden de bootstrap/providers.php. Rechaza claves de pestaña repetidas y dos pestañas de una unidad
 * con un mismo permiso (quitar una no lo quitaría). No sabe nada del usuario.
 */
final readonly class UnitTabs
{
    /**
     * @param  list<UnitTab>  $tabs
     */
    public function __construct(private array $tabs)
    {
        $keys = array_map(fn (UnitTab $tab): string => $tab->key, $tabs);

        if (count($keys) !== count(array_unique($keys))) {
            throw new LogicException('Hay pestañas de personal de área con la misma clave.');
        }

        foreach (array_unique(array_map(fn (UnitTab $tab): string => $tab->unitCode, $tabs)) as $unitCode) {
            $permissions = array_merge(...array_map(fn (UnitTab $tab): array => $tab->keys(), array_values(array_filter($tabs, fn (UnitTab $tab): bool => $tab->unitCode === $unitCode))));

            if (count($permissions) !== count(array_unique($permissions))) {
                throw new LogicException("Dos pestañas de la unidad {$unitCode} comparten un permiso: quitar una no lo quitaría.");
            }
        }
    }

    /**
     * @param  iterable<ModuleServiceProvider>  $modules
     */
    public static function fromModules(iterable $modules): self
    {
        $tabs = [];

        foreach ($modules as $module) {
            array_push($tabs, ...$module->unitTabs());
        }

        return new self($tabs);
    }

    /**
     * Las pestañas de la unidad con esa clave, en su orden.
     *
     * @return list<UnitTab>
     */
    public function forUnit(string $unitCode): array
    {
        return array_values(array_filter($this->tabs, fn (UnitTab $tab): bool => $tab->unitCode === $unitCode));
    }

    /**
     * Las pestañas de la unidad que da el límite (nulo: todas), en su orden.
     *
     * @param  list<string>|null  $limit
     * @return list<UnitTab>
     */
    public function given(string $unitCode, ?array $limit): array
    {
        return array_values(array_filter($this->forUnit($unitCode), fn (UnitTab $tab): bool => $tab->isIn($limit)));
    }
}
