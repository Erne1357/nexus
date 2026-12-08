<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Enums\MembershipSource;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\PeopleQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Adscribe a una persona del personal a una unidad del organigrama (CO-13). La llama la ficha de «Personas y puestos»
 * (el admin, `manual`); el importador del SII escribe las suyas aparte (FillStaffUnitMemberships). Dentro de una
 * transacción bloquea a la persona; si ya tiene un renglón en esa unidad lo reactiva (y queda con el origen nuevo) y, si
 * ya estaba activo, no hace nada y devuelve false. La unidad debe estar activa y la cuenta no puede ser solo de alumno:
 * si no, ValidationException bajo `unit` o `user`. Deja la bitácora sobre la persona. Quién puede lo decide
 * StaffUnitMembershipPolicy.
 */
final class AddStaffUnitMembership
{
    /**
     * @return bool si cambió algo
     *
     * @throws ValidationException
     */
    public function handle(User $user, OrgUnit $unit, MembershipSource $source = MembershipSource::Manual): bool
    {
        return DB::transaction(function () use ($user, $unit, $source): bool {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $unit = OrgUnit::query()->whereKey($unit->getKey())->first();

            if (! PeopleQuery::staffOnly(User::query()->whereKey($locked->getKey()))->exists()) {
                throw ValidationException::withMessages(['user' => 'Un alumno no se adscribe a una unidad.']);
            }

            if ($unit === null || ! $unit->is_active) {
                throw ValidationException::withMessages(['unit' => 'La unidad no existe o está inactiva.']);
            }

            $membership = StaffUnitMembership::query()->where('user_id', $locked->getKey())->where('org_unit_id', $unit->getKey())->first();

            if ($membership?->is_active) {
                return false;
            }

            if ($membership === null) {
                StaffUnitMembership::query()->create(['user_id' => $locked->getKey(), 'org_unit_id' => $unit->getKey(), 'source' => $source, 'is_active' => true]);
            } else {
                $membership->update(['source' => $source, 'is_active' => true]);
            }

            activity()
                ->performedOn($locked)
                ->event(ActivityEvent::Updated)
                ->withProperties(['org_unit_id' => $unit->getKey(), 'source' => $source->value])
                ->log("Adscribió a {$locked->name} a {$unit->name}");

            return true;
        });
    }
}
