<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una corrida de un paquete de datos (`php artisan data:apply`, ADR-0041), real o simulacro: archivo y huella, motivo,
 * quién, cómo terminó y el resultado por operación (`[{index, type, changed, line}]`). Solo la escribe ApplyDataPackage
 * y es inmutable en la base, como `activity_log`.
 *
 * @property list<array{index: int, type: string, changed: bool, line: string}> $outcomes
 */
#[Fillable(['file_name', 'file_sha256', 'reason', 'user_id', 'dry_run', 'status', 'started_at', 'finished_at', 'outcomes', 'error', 'failed_index'])]
class DataPackageRun extends Model
{
    use HasUuids;

    public const string SUCCEEDED = 'succeeded';

    public const string FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dry_run' => 'boolean',
            'outcomes' => 'array',
            'failed_index' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
