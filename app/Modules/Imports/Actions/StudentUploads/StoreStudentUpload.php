<?php

namespace App\Modules\Imports\Actions\StudentUploads;

use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\StoredProcedureStatusQuery;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Jobs\ReviewStudentUploadJob;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\StudentUploadFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Recibe los archivos de alumnos, historia y selección del SII (tarea 1.237, ADR-0044), los guarda en el disco `imports` y manda
 * su revisión a la cola. No cambia a ningún alumno. Hay una sola subida abierta a la vez: la que estaba por aplicar se descarta,
 * y si la cola está trabajando en otra, se rechaza.
 */
final class StoreStudentUpload
{
    /** Los procedimientos sin los que no se puede subir. */
    private const array PROCEDURES = ['sii_student_prepare', 'sii_student_review', 'sii_student_apply'];

    public function __construct(
        private readonly StoredProcedureStatusQuery $procedures,
        private readonly DiscardStudentUpload $discard,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $actor, UploadedFile $students, UploadedFile $history, ?UploadedFile $selection = null): StudentUpload
    {
        $missing = $this->procedures->firstUnavailable(self::PROCEDURES);

        if ($missing !== null) {
            throw ValidationException::withMessages(['students' => "Falta instalar o actualizar el procedimiento {$missing} en este servidor. Avise al administrador."]);
        }

        $upload = new StudentUpload(['user_id' => $actor->id, 'status' => StudentUploadStatus::Reviewing]);
        $upload->id = $upload->newUniqueId();

        try {
            $upload->files = $this->store($upload, array_filter(['students' => $students, 'history' => $history, 'selection' => $selection]));

            DB::transaction(function () use ($upload, $actor): void {
                DB::select("select pg_advisory_xact_lock(hashtext('student_upload'), 0)");
                $open = StudentUpload::query()->whereIn('status', [StudentUploadStatus::Reviewing, StudentUploadStatus::Reviewed, StudentUploadStatus::Applying])->first();

                if ($open?->status->inProgress()) {
                    throw ValidationException::withMessages(['upload' => 'Hay otra subida en proceso. Espere a que termine.']);
                }

                if ($open !== null) {
                    $this->discard->handle($open, $actor);
                }

                $upload->base_upload_id = StudentUpload::query()->where('status', StudentUploadStatus::Applied)->orderByDesc('applied_at')->orderByDesc('id')->value('id');
                $upload->save();
                ReviewStudentUploadJob::dispatch($upload)->afterCommit();
            });
        } catch (Throwable $exception) {
            Storage::disk('imports')->deleteDirectory($upload->directory());

            throw $exception;
        }

        return $upload;
    }

    /**
     * @param  array<string, UploadedFile>  $files
     * @return array<string, array{name: string, sha256: string}>
     *
     * @throws ValidationException
     */
    private function store(StudentUpload $upload, array $files): array
    {
        $stored = [];

        foreach ($files as $key => $file) {
            StudentUploadFile::from($key)->store($file, $upload->directory());
            $stored[$key] = [
                'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'sha256' => hash_file('sha256', StudentUploadFile::from($key)->path($upload->directory())),
            ];
        }

        return $stored;
    }
}
