<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\AcademicLoad\Queries\OfferClassesQuery;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupOfferEdit;
use Illuminate\Support\Facades\DB;

/**
 * Marca que un grupo se editó en Nexus con la oferta del SII ya cargada (OF-03): desde aquí el docente ve el de Nexus, y no
 * la clase del SII, hasta que el SII cambie esa clase. Sin oferta en el periodo no hace nada. La bitácora la lleva la
 * Action que editó el grupo.
 */
final class RecordOfferEdit
{
    public function __construct(private readonly OfferClassesQuery $offer) {}

    /**
     * @param  string|null  $code  la clave que el grupo tenía antes de editarse, si cambió
     */
    public function handle(Group $group, ?string $code = null): void
    {
        if (! $this->offer->exists($group->term_id)) {
            return;
        }

        DB::transaction(function () use ($group, $code): void {
            // La clase que ya reemplazaba sigue siendo la suya aunque después cambie de clave.
            $known = GroupOfferEdit::query()->where('group_id', $group->id)->with('offerGroup.sessions')->first()?->offerGroup;
            $class = $known !== null && $known->removed_at === null
                ? $known
                : $this->offer->current($group->term_id, $group->subject_id, $code ?? $group->code, $group->teacher?->rfc);

            GroupOfferEdit::query()->updateOrCreate(['group_id' => $group->id], [
                'offer_group_id' => $class?->id,
                'offer_state' => $class === null ? null : OfferClassesQuery::state($class),
                'edited_at' => now(),
            ]);
        });
    }
}
