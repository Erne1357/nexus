<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\MapElementDeleted;
use App\Modules\Facilities\Models\MapElement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Elimina un elemento del borrador del mapa (soft delete, recuperable solo desde la base; MP-07). No se eliminan el
 * terreno, los edificios ni los espacios (`MapElementKind::deletable`). Eliminar un estacionamiento elimina también
 * sus filas de cajones. Deja una actividad por elemento y, después del commit, avisa con MapElementDeleted del principal.
 */
final class DeleteMapElement
{
    /**
     * @return int cuántos elementos eliminó, el principal incluido
     *
     * @throws ValidationException si el elemento no se elimina desde el editor
     */
    public function handle(MapElement $element): int
    {
        return DB::transaction(function () use ($element): int {
            Campus::withTrashed()->lock('for no key update')->find($element->campus_id);

            if (! $element->kind->deletable($element->building_id)) {
                throw ValidationException::withMessages(['element' => 'Este elemento no se elimina desde el editor; se oculta.']);
            }

            $doomed = $element->kind === MapElementKind::Parking
                ? $element->children()->where('kind', MapElementKind::StallRow)->get()->prepend($element)
                : collect([$element]);

            foreach ($doomed as $item) {
                $item->delete();

                activity()->performedOn($item)->event(ActivityEvent::Deleted)->log("Eliminó del mapa: {$item->label}");
            }

            MapElementDeleted::dispatch($element);

            return $doomed->count();
        });
    }
}
