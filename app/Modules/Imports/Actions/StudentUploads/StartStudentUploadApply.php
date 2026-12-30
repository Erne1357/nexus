<?php

namespace App\Modules\Imports\Actions\StudentUploads;

use App\Modules\Core\Models\User;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Jobs\ApplyStudentUploadJob;
use App\Modules\Imports\Models\StudentUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manda a la cola la aplicación de una subida revisada. Se niega si tiene errores o si falta confirmar lo que quita.
 */
final class StartStudentUploadApply
{
    /**
     * @throws ValidationException
     */
    public function handle(StudentUpload $upload, User $actor, bool $confirmRemovals = false): void
    {
        DB::transaction(function () use ($upload, $actor, $confirmRemovals): void {
            $locked = StudentUpload::query()->lockForUpdate()->findOrFail($upload->id);

            $reason = match (true) {
                $locked->status !== StudentUploadStatus::Reviewed => 'Esta subida ya no está por aplicar.',
                $locked->has_errors => 'La subida tiene errores y no se puede aplicar.',
                $locked->summary['needs_confirmation'] && ! $confirmRemovals => 'Falta confirmar lo que quita esta subida.',
                default => null,
            };

            if ($reason !== null) {
                throw ValidationException::withMessages(['upload' => $reason]);
            }

            $locked->update(['status' => StudentUploadStatus::Applying, 'applied_by' => $actor->id]);
            ApplyStudentUploadJob::dispatch($locked, $actor, $confirmRemovals)->afterCommit();
        });

        $upload->refresh();
    }
}
