<?php

namespace App\Modules\AcademicLoad\Models;

use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una subida de los archivos `grupos` y `horarios` del SII para la oferta de un periodo (tarea 1.231). `summary` es lo que
 * devolvió `sp.sii_offer_review`; `base_upload_id`, la que estaba aplicada al revisarla.
 *
 * @property-read bool $has_errors
 * @property array{counts: array<string, int>, changes: array<string, mixed>, errors: list<array{code: string, count: int, sample: list<string>}>, warnings: list<array{code: string, count: int, sample: list<string>}>, needs_confirmation: bool}|null $summary
 */
#[Fillable(['term_id', 'user_id', 'groups_file', 'groups_sha256', 'sessions_file', 'sessions_sha256', 'status', 'summary', 'base_upload_id', 'applied_by', 'applied_at'])]
class OfferUpload extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OfferUploadStatus::class,
            'summary' => 'array',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /** Si la revisión encontró algo que impide aplicarla. */
    protected function hasErrors(): Attribute
    {
        return Attribute::get(fn (): bool => ($this->summary['errors'] ?? []) !== []);
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
