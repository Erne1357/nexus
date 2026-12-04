<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Vuelve viva una publicación anterior del mapa de su campus y apaga la que lo estaba (MP-05): el mapa público regresa
 * a esa versión. El borrador no cambia, ni la fecha en que estuvo al día con esa publicación (`synced_at`): lo editado
 * desde entonces vuelve a contar como sin publicar. Quién puede lo decide la policy antes de llamarla.
 *
 * En una transacción bloquea el campus (una publicación o activación a la vez por campus) y vuelve a leer la
 * publicación, así decide con lo confirmado aunque `$publication` llegue vieja. Si ya es la viva no escribe ni
 * registra. Si no, apaga primero la viva (el índice único parcial solo deja una por campus), prende esta y deja
 * bitácora. Después del commit olvida de la caché el hash de la viva del campus.
 */
final class ActivateMapPublication
{
    /**
     * @throws ModelNotFoundException si la publicación ya no existe (solo se conservan las 20 más nuevas)
     */
    public function handle(MapPublication $publication): MapPublication
    {
        return DB::transaction(function () use ($publication): MapPublication {
            $campusId = $publication->campus_id;
            // FOR NO KEY UPDATE: el mismo candado de CreateMapElement, que no detiene las llaves foráneas al campus.
            Campus::withTrashed()->lock('for no key update')->find($campusId);
            $publication->refresh();

            if ($publication->is_live) {
                return $publication;
            }

            MapPublication::query()->where('campus_id', $campusId)->where('is_live', true)->update(['is_live' => false]);
            $publication->update(['is_live' => true]);

            activity()
                ->performedOn($publication)
                ->event(ActivityEvent::Updated)
                ->withChanges(['attributes' => ['is_live' => true], 'old' => ['is_live' => false]])
                ->log('Activó la publicación del mapa del '.$publication->created_at->timezone('America/Ciudad_Juarez')->format('d/m/Y H:i'));

            DB::afterCommit(fn (): bool => Cache::forget(CampusMapPublicationQuery::liveKey($campusId)));

            return $publication;
        });
    }
}
