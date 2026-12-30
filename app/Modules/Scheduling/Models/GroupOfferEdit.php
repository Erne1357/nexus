<?php

namespace App\Modules\Scheduling\Models;

use App\Modules\AcademicLoad\Models\OfferGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La marca de un grupo editado en Nexus después de la oferta del SII (tarea 1.234, OF-03). Solo la escribe RecordOfferEdit.
 */
#[Fillable(['group_id', 'offer_group_id', 'offer_state', 'edited_at'])]
class GroupOfferEdit extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['edited_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return BelongsTo<OfferGroup, $this>
     */
    public function offerGroup(): BelongsTo
    {
        return $this->belongsTo(OfferGroup::class);
    }
}
