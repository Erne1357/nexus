<?php

namespace App\Modules\Imports\Models;

use App\Modules\Core\Models\User;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Sii\StudentUploadFile;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una subida de `alumnos_todos`, `historia_alumno` y `seleccion_materias` del SII (tarea 1.237). `files` guarda el nombre y la
 * huella de cada archivo; `summary`, lo que devolvió `sp.sii_student_review`; `failure`, por qué no se pudo cargar.
 *
 * @property-read bool $has_errors
 * @property array<string, array{name: string, sha256: string}> $files
 * @property array{counts: array<string, int>, students: array<string, int>, kardex: array<string, mixed>, errors: list<array{code: string, count: int, sample: list<string>}>, warnings: list<array{code: string, count: int, sample: list<string>}>, needs_confirmation: bool}|null $summary
 */
#[Fillable(['user_id', 'files', 'status', 'summary', 'failure', 'base_upload_id', 'applied_by', 'applied_at'])]
class StudentUpload extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'files' => 'array',
            'status' => StudentUploadStatus::class,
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
     * Los nombres de sus archivos, siempre en el mismo orden: alumnos, historia y selección.
     *
     * @return list<string>
     */
    public function fileNames(): array
    {
        return array_values(array_filter(array_map(fn (StudentUploadFile $file): ?string => $this->files[$file->value]['name'] ?? null, StudentUploadFile::cases())));
    }

    /** La carpeta de sus archivos en el disco `imports`, mientras existan. */
    public function directory(): string
    {
        return "student-uploads/{$this->id}";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
