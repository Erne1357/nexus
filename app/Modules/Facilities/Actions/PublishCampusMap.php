<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\CampusMapPublished;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\CampusMapPayload;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Publica el borrador del mapa de un campus: lo arma como el JSON que lee el visor (CampusMapPayload), lo guarda como
 * la publicación viva del campus y apaga la anterior. Desde entonces es lo que muestra el mapa público; nada de lo que
 * se edita se ve antes (MP-05). Quién puede lo decide la policy antes de llamarla.
 *
 * - Sin terreno activo no publica.
 * - MP-12: si algún elemento de los que se publicarían rompe una regla (`MapElementQuery::violationsOf`), no publica
 *   y dice cuáles: un mensaje «<etiqueta> <nombre>: <falta>» por cada falta.
 * - Si el JSON es igual al de la publicación viva no hay nada que publicar: devuelve la viva y solo le anota que el
 *   borrador está al día con ella (`synced_at`, de donde sale «Cambios sin publicar»), sin registrar ni avisar.
 * - Conserva las 20 publicaciones más nuevas del campus y borra las demás; la viva no se borra nunca.
 *
 * En una transacción bloquea el campus (una publicación o activación a la vez por campus: el índice único parcial solo
 * deja una viva) y lee el borrador una sola vez (`MapElementQuery::publishable`): de esa lectura salen el terreno, las
 * faltas y lo que se publica, así nada se publica sin revisar aunque alguien edite mientras tanto. Luego guarda y deja
 * bitácora. Después del commit olvida de la caché el hash de la viva del campus y avisa con CampusMapPublished.
 */
final class PublishCampusMap
{
    private const int KEPT = 20;

    public function __construct(private readonly MapElementQuery $elements, private readonly CampusMapPayload $payload) {}

    /**
     * @throws ValidationException en `map`: sin terreno, o con un mensaje por cada falta del borrador (MP-12)
     */
    public function handle(Campus $campus): MapPublication
    {
        return DB::transaction(function () use ($campus): MapPublication {
            $campusId = $campus->getKey();
            // FOR NO KEY UPDATE: el mismo candado de CreateMapElement, que no detiene las llaves foráneas al campus.
            Campus::withTrashed()->lock('for no key update')->find($campusId);

            // La hora se toma antes de leer: lo que se edite después de esta lectura cuenta como cambio sin publicar.
            $readAt = now();
            $publishable = $this->elements->publishable($campusId);
            $draft = $this->elements->draftOf($publishable);

            if (! $draft->contains('kind', MapElementKind::Terrain)) {
                throw ValidationException::withMessages(['map' => 'Falta el terreno del campus.']);
            }

            $violations = $this->elements->violationsOf($publishable);

            if ($violations !== []) {
                throw ValidationException::withMessages(['map' => array_map(
                    fn (array $violation): string => $this->label($violation['element']).': '.$violation['message'],
                    $violations,
                )]);
            }

            $json = $this->payload->encode($this->payload->build($draft));
            $hash = $this->payload->hash($json);
            $live = MapPublication::query()->where('campus_id', $campusId)->where('is_live', true);
            $unchanged = (clone $live)->where('hash', $hash)->first();

            if ($unchanged !== null) {
                // Solo cambia `synced_at`: ni `updated_at` se mueve.
                MapPublication::withoutTimestamps(fn (): bool => $unchanged->update(['synced_at' => $readAt]));

                return $unchanged;
            }

            // Primero se apaga la anterior: el índice único parcial no deja dos vivas ni por un instante.
            $live->update(['is_live' => false]);
            $publication = MapPublication::create([
                'campus_id' => $campusId,
                'hash' => $hash,
                'payload' => $json,
                'published_by' => auth()->id(),
                'is_live' => true,
                'synced_at' => $readAt,
            ]);

            MapPublication::query()
                ->where('campus_id', $campusId)
                ->where('is_live', false)
                ->whereNotIn('id', MapPublication::query()->select('id')->where('campus_id', $campusId)->latest()->orderByDesc('id')->limit(self::KEPT))
                ->delete();

            activity()
                ->performedOn($publication)
                ->event(ActivityEvent::Created)
                ->withChanges(['attributes' => ['campus_id' => $campusId, 'hash' => $hash]])
                ->log("Publicó el mapa del campus {$campus->code} ({$draft->count()} elementos)");

            DB::afterCommit(fn (): bool => Cache::forget(CampusMapPublicationQuery::liveKey($campusId)));
            CampusMapPublished::dispatch($publication);

            return $publication;
        });
    }

    /**
     * Cómo se nombra un elemento en un mensaje: su etiqueta y su nombre o, sin nombre, su llave.
     */
    private function label(MapElement $element): string
    {
        return "{$element->kind->label()} ".($element->name ?? $element->key);
    }
}
