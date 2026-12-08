<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Authorization\Permission;
use App\Modules\Core\Authorization\PermissionRegistry;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Authorization\UnitTab;
use App\Modules\Core\Authorization\UnitTabs;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use Illuminate\Validation\ValidationException;

/**
 * CO-14: qué pestañas de su unidad puede dar o quitar quien reparte las del personal de área, y el límite que resulta.
 *
 * Una pestaña se puede dar o quitar si cada uno de sus permisos (a) lo concede hoy el puesto «Personal de área»
 * (GrantTable; si el admin se lo quitó al puesto, la pestaña ya no sirve), (b) quien reparte lo tiene sobre la unidad
 * (Actor::allows(), así que el admin puede todo) y (c) no es candado del admin (CF-03) ni «Personal»
 * (`core.unit_staff.appoint`, CO-02), que nunca se reparten. Si la jefa pierde un permiso, la pestaña que ya dio se
 * queda como está, pero ya no la puede dar ni quitar (supuesto por confirmar).
 */
final class UnitTabRules
{
    public function __construct(
        private readonly UnitTabs $tabs,
        private readonly GrantTable $grants,
        private readonly PermissionRegistry $registry,
    ) {}

    /**
     * Las pestañas de la unidad, cada una con el motivo por el que `$actor` no la puede dar ni quitar (null si puede).
     *
     * @return list<array{tab: UnitTab, reason: ?string}>
     */
    public function options(Actor $actor, OrgUnit $unit): array
    {
        return array_map(fn (UnitTab $tab): array => ['tab' => $tab, 'reason' => $this->blocker($actor, $unit, $tab)], $this->tabs->forUnit($unit->code));
    }

    /**
     * Por qué `$actor` no puede dar ni quitar la pestaña en la unidad; null si puede.
     */
    public function blocker(Actor $actor, OrgUnit $unit, UnitTab $tab): ?string
    {
        foreach ($tab->permissions as $permission) {
            if ($this->neverDelegated($permission)) {
                return 'No se reparte.';
            }

            if (! $this->grants->grants(Role::Personal, $permission)) {
                return 'El puesto Personal de área ya no la tiene.';
            }

            if (! $actor->allows($permission, Target::of(unit: $unit->getKey()))) {
                return 'No la tienes en tu unidad.';
            }
        }

        return null;
    }

    /**
     * El límite nuevo (claves de permiso) de un nombramiento de personal de área de la unidad que tenía `$current` (nulo:
     * todo lo del puesto; para uno nuevo, []), si `$actor` deja dadas las pestañas `$tabKeys`. Las que no puede dar ni
     * quitar se quedan como estaban. El límite solo lleva claves de pestañas de la unidad.
     *
     * @param  list<string>|null  $current
     * @param  list<string>  $tabKeys
     * @return list<string>
     *
     * @throws ValidationException bajo `tabs` si pide una pestaña que no existe o cambia una que no puede
     */
    public function limitFor(Actor $actor, OrgUnit $unit, ?array $current, array $tabKeys): array
    {
        $tabs = $this->tabs->forUnit($unit->code);
        $known = array_map(fn (UnitTab $tab): string => $tab->key, $tabs);

        if (array_diff($tabKeys, $known) !== []) {
            throw ValidationException::withMessages(['tabs' => 'Esa pestaña no existe.']);
        }

        $keys = [];

        foreach ($tabs as $tab) {
            $had = $tab->isIn($current);
            $wanted = in_array($tab->key, $tabKeys, true);

            if ($wanted !== $had && ($reason = $this->blocker($actor, $unit, $tab)) !== null) {
                throw ValidationException::withMessages(['tabs' => 'No puedes '.($wanted ? 'dar' : 'quitar')." «{$tab->label}»: {$reason}"]);
            }

            if ($wanted) {
                array_push($keys, ...$tab->keys());
            }
        }

        return array_values(array_unique($keys));
    }

    private function neverDelegated(Permission $permission): bool
    {
        return $permission === CorePermission::UnitStaffAppoint || $this->registry->isAdminOnly($permission);
    }
}
