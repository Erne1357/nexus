<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Models\StaffUnitMembership;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Quita una adscripción del personal (CO-13): la desactiva, nunca la borra, así que el importador del SII no la vuelve a
 * poner (solo agrega las que faltan). No termina los nombramientos que ya tenga la persona en esa unidad: eso es de
 * «Terminar…». Relee con bloqueo; si ya estaba inactiva devuelve false. Deja la bitácora sobre la persona. Quién puede
 * lo decide StaffUnitMembershipPolicy.
 */
final class RemoveStaffUnitMembership
{
    public function handle(StaffUnitMembership $membership): bool
    {
        return DB::transaction(function () use ($membership): bool {
            $locked = StaffUnitMembership::query()->with(['user', 'orgUnit'])->lockForUpdate()->findOrFail($membership->getKey());

            if (! $locked->is_active) {
                return false;
            }

            $locked->update(['is_active' => false]);

            activity()
                ->performedOn($locked->user)
                ->event(ActivityEvent::Updated)
                ->withProperties(['org_unit_id' => $locked->org_unit_id, 'source' => $locked->source->value])
                ->log("Quitó la adscripción de {$locked->user->name} a {$locked->orgUnit->name}");

            return true;
        });
    }
}
