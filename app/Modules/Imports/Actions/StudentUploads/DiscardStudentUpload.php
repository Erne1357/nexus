<?php

namespace App\Modules\Imports\Actions\StudentUploads;

use App\Modules\Core\Models\User;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\StudentUploadFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Descarta una subida de alumnos y kárdex que estaba por aplicar y borra su archivo y sus renglones. Ningún alumno cambia.
 */
final class DiscardStudentUpload
{
    /**
     * @throws ValidationException
     */
    public function handle(StudentUpload $upload, User $actor): void
    {
        DB::transaction(function () use ($upload, $actor): void {
            $locked = StudentUpload::query()->lockForUpdate()->findOrFail($upload->id);

            if ($locked->status !== StudentUploadStatus::Reviewed) {
                throw ValidationException::withMessages(['upload' => 'Esta subida ya no está por aplicar.']);
            }

            $locked->update(['status' => StudentUploadStatus::Discarded]);

            foreach (StudentUploadFile::cases() as $file) {
                DB::table($file->table())->where('student_upload_id', $locked->id)->delete();
            }

            activity()->performedOn($locked)->causedBy($actor)->event('student_upload_discarded')->log('Descartó una subida de alumnos y kárdex del SII');
            DB::afterCommit(fn () => Storage::disk('imports')->deleteDirectory($locked->directory()));
        });

        $upload->refresh();
    }
}
