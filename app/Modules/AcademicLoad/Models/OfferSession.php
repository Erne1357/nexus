<?php

namespace App\Modules\AcademicLoad\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una sesión semanal de un grupo de la oferta: día 1 (lunes) a 6 (sábado), horas, aula y docente como texto.
 */
class OfferSession extends Model
{
    use HasUuids;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['day' => 'integer'];
    }

    /**
     * @return BelongsTo<OfferGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OfferGroup::class, 'offer_group_id');
    }
}
