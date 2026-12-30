<?php

namespace App\Modules\Imports\Actions\StudentUploads;

use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\StudentUploadFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deja fallida una subida en la que trabajaba la cola, con su motivo, y borra sus archivos y sus renglones de paso. No toca una
 * que ya terminó.
 */
final class FailStudentUpload
{
    public function handle(StudentUpload $upload, string $failure): void
    {
        DB::transaction(function () use ($upload, $failure): void {
            $locked = StudentUpload::query()->lockForUpdate()->findOrFail($upload->id);

            if (! $locked->status->inProgress()) {
                return;
            }

            $locked->update(['status' => StudentUploadStatus::Failed, 'failure' => $failure]);

            foreach (StudentUploadFile::cases() as $file) {
                DB::table($file->table())->where('student_upload_id', $locked->id)->delete();
            }

            DB::afterCommit(fn () => Storage::disk('imports')->deleteDirectory($locked->directory()));
        });
    }
}
