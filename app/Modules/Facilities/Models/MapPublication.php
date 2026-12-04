<?php

namespace App\Modules\Facilities\Models;

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Database\Factories\MapPublicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * JSON publicado del mapa de un campus; `payload` es el texto exacto que se sirve. Solo una está viva por campus (MP-05).
 * `synced_at` es la última vez que el borrador quedó igual a esta publicación: al crearla y al publicar sin cambios.
 */
#[Fillable(['campus_id', 'hash', 'payload', 'published_by', 'is_live', 'synced_at'])]
#[UseFactory(MapPublicationFactory::class)]
class MapPublication extends Model
{
    /** @use HasFactory<MapPublicationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_live' => 'boolean', 'synced_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
