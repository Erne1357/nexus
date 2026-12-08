<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\UnitTab;
use App\Modules\Core\Authorization\UnitTabs;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Rules\UnitTabRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * CO-14: deja a un nombramiento de personal de área con las pestañas `$tabKeys` de su unidad. Lo llaman «Personal» (la
 * jefa) y la ficha de «Personas y puestos» (el admin); quién puede lo deciden antes RoleAssignmentPolicy
 * (appointUnitStaff o create). Dentro de una transacción relee el nombramiento con bloqueo: debe ser de `personal` y no
 * haber terminado. El límite nuevo lo calcula UnitTabRules::limitFor() con lo que `$actor` puede dar (las que no puede
 * dar ni quitar se quedan igual) y se guarda en `permission_limit`; con las mismas pestañas no escribe y devuelve
 * false. Cero pestañas es válido: la persona queda «Sin pestañas». Deja la bitácora sobre la persona, con las pestañas
 * de antes y de después por su nombre, y recarga Actor. El trigger de `role_assignments` sube su `authz_version`, así
 * que cuenta desde su siguiente petición (CO-15).
 */
final class SetAssignmentPermissions
{
    public function __construct(
        private readonly UnitTabRules $rules,
        private readonly UnitTabs $tabs,
    ) {}

    /**
     * @param  list<string>  $tabKeys
     *
     * @throws ValidationException
     */
    public function handle(RoleAssignment $assignment, array $tabKeys, Actor $actor): bool
    {
        return DB::transaction(function () use ($assignment, $tabKeys, $actor): bool {
            $locked = RoleAssignment::query()->with('user')->lockForUpdate()->findOrFail($assignment->getKey());

            if ($locked->role !== Role::Personal || ($locked->valid_to !== null && $locked->valid_to->lt(today()))) {
                throw ValidationException::withMessages(['tabs' => 'Solo un nombramiento de personal de área que no ha terminado lleva pestañas.']);
            }

            $unit = OrgUnit::withTrashed()->findOrFail($locked->org_unit_id);
            $before = $this->tabs->given($unit->code, $locked->permission_limit);
            $limit = $this->rules->limitFor($actor, $unit, $locked->permission_limit, $tabKeys);
            $after = $this->tabs->given($unit->code, $limit);

            if ($locked->permission_limit !== null && $this->labels($before) === $this->labels($after)) {
                return false;
            }

            $old = $locked->permission_limit;
            $locked->update(['permission_limit' => $limit]);

            activity()
                ->performedOn($locked->user)
                ->event(ActivityEvent::Updated)
                ->withProperties(['role_assignment_id' => $locked->getKey(), 'before' => $this->labels($before), 'after' => $this->labels($after)])
                ->withChanges(['attributes' => ['permission_limit' => $limit], 'old' => ['permission_limit' => $old]])
                ->log("Cambió las pestañas de {$locked->user->name}: ".($after === [] ? 'ninguna' : implode(', ', $this->labels($after))));

            app(Actor::class)->refresh();

            return true;
        });
    }

    /**
     * @param  list<UnitTab>  $tabs
     * @return list<string>
     */
    private function labels(array $tabs): array
    {
        return array_map(fn (UnitTab $tab): string => $tab->label, $tabs);
    }
}
