<?php

namespace App\Modules\Imports\Actions\StudentUploads;

use App\Modules\Core\Support\PostgresCopy;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\SiiCsvReader;
use App\Modules\Imports\Sii\StudentUploadFile;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pasa los archivos de una subida a las tablas de paso y la revisa con `sp.sii_student_review`. No cambia a ningún alumno. Borra
 * la historia y la selección; el archivo de alumnos se queda hasta aplicar o descartar, porque de él salen los NIP de las cuentas.
 */
final class ReviewStudentUpload
{
    public function __construct(private readonly FailStudentUpload $fail) {}

    public function handle(StudentUpload $upload): void
    {
        try {
            DB::transaction(function () use ($upload): void {
                $locked = StudentUpload::query()->lockForUpdate()->findOrFail($upload->id);

                if ($locked->status !== StudentUploadStatus::Reviewing) {
                    return;
                }

                DB::statement('truncate '.implode(', ', array_map(fn (StudentUploadFile $file): string => $file->table(), StudentUploadFile::cases())));

                foreach (StudentUploadFile::cases() as $file) {
                    if (isset($locked->files[$file->value])) {
                        $this->stage($locked, $file);
                    }
                }

                $locked->update([
                    'summary' => json_decode(DB::scalar('select sp.sii_student_review(?)', [$locked->id]), true, flags: JSON_THROW_ON_ERROR),
                    'status' => StudentUploadStatus::Reviewed,
                ]);
            });
        } catch (ValidationException $exception) {
            $this->fail->handle($upload, $exception->getMessage());

            return;
        }

        Storage::disk('imports')->delete(array_map(fn (StudentUploadFile $file): string => "{$upload->directory()}/{$file->value}.csv", [StudentUploadFile::History, StudentUploadFile::Selection]));
    }

    /**
     * Un renglón que no se puede leer detiene la subida: al alumno le faltaría una calificación sin que nadie lo note.
     *
     * @throws ValidationException
     */
    private function stage(StudentUpload $upload, StudentUploadFile $file): void
    {
        $reader = new SiiCsvReader($file->path($upload->directory()), $file->file());
        PostgresCopy::into($file->table(), ['student_upload_id', 'line', ...$file->columns()], $this->rows($reader, $file->columns(), $upload));

        if ($reader->malformed() !== []) {
            throw ValidationException::withMessages(['upload' => "En el archivo {$upload->files[$file->value]['name']} no se pudieron leer ".count($reader->malformed()).' renglones; el primero es el '.$reader->malformed()[0].'.']);
        }
    }

    /**
     * @param  list<string>  $columns
     * @return Generator<list<string|int|null>>
     */
    private function rows(SiiCsvReader $reader, array $columns, StudentUpload $upload): Generator
    {
        foreach ($reader->rows($columns) as $line => $row) {
            yield [$upload->id, $line, ...array_map(fn (string $column): string => $row[$column] ?? '', $columns)];
        }
    }
}
