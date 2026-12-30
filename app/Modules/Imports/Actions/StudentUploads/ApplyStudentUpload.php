<?php

namespace App\Modules\Imports\Actions\StudentUploads;

use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRejection;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\SiiCsvReader;
use App\Modules\Imports\Sii\Steps\StudentAccountsStep;
use App\Modules\Imports\Sii\StudentUploadFile;
use App\Modules\Students\Jobs\RecomputeStudentProgress;
use App\Modules\Students\Jobs\SyncStudentAccountsJob;
use App\Modules\Students\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Aplica una subida revisada con `sp.sii_student_apply` (tarea 1.237, ADR-0044), en una transacción, y deja la bitácora de la
 * corrida. Después recalcula el avance y pone de acuerdo las cuentas de los alumnos nuevos y de los que cambiaron de vigencia
 * (SyncStudentAccounts); sus NIP salen del archivo y viajan cifrados en la cola, y el archivo se borra. El NIP de un alumno que ya
 * tiene su cuenta en orden no se vuelve a leer.
 */
final class ApplyStudentUpload
{
    public function __construct(private readonly FailStudentUpload $fail) {}

    public function handle(StudentUpload $upload, User $actor, bool $confirmRemovals = false): void
    {
        try {
            $applied = DB::transaction(function () use ($upload, $actor, $confirmRemovals): bool {
                $locked = StudentUpload::query()->lockForUpdate()->findOrFail($upload->id);

                if ($locked->status !== StudentUploadStatus::Applying) {
                    return false;
                }

                DB::select('select sp.sii_student_apply(?, ?)', [$locked->id, $confirmRemovals]);
                $summary = $locked->refresh()->summary;

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('student_upload_applied')
                    ->withProperties([
                        'files' => array_map(fn (array $file): string => $file['sha256'], $locked->files),
                        'students' => $summary['students'],
                        'kardex' => array_diff_key($summary['kardex'], ['terms' => true]),
                    ])
                    ->log('Aplicó los alumnos y el kárdex del SII: '.number_format($summary['kardex']['added']).' calificaciones nuevas, '.number_format($summary['kardex']['changed']).' cambiadas y '.number_format($summary['kardex']['removed']).' quitadas');

                return true;
            });
        } catch (QueryException $exception) {
            $this->fail->handle($upload, ProcedureRejection::reason($exception) ?? throw $exception);

            return;
        }

        if ($applied) {
            try {
                RecomputeStudentProgress::dispatch();
                $this->syncAccounts($upload, $actor);
            } finally {
                Storage::disk('imports')->deleteDirectory($upload->directory());
            }
        }
    }

    private function syncAccounts(StudentUpload $upload, User $actor): void
    {
        $pending = Student::query()
            ->leftJoin('users', 'users.id', '=', 'students.user_id')
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereNull('students.user_id')->where('students.is_active', true))
                ->orWhere(fn ($query) => $query->whereNotNull('students.user_id')->whereNull('users.deactivated_at')->whereColumn('users.is_active', '<>', 'students.is_active')))
            ->toBase()
            ->pluck('students.control_number')
            ->flip();

        if ($pending->isEmpty()) {
            return;
        }

        $nips = [];

        foreach ((new SiiCsvReader(StudentUploadFile::Students->path($upload->directory()), StudentUploadFile::Students->file()))->rows(StudentAccountsStep::COLUMNS) as $row) {
            if ($pending->has($row['no_de_control'])) {
                $nips[$row['no_de_control']] ??= $row['nip'];
            }
        }

        if ($nips !== []) {
            Bus::batch(array_map(fn (array $chunk): SyncStudentAccountsJob => new SyncStudentAccountsJob($chunk, $actor), array_chunk($nips, SyncStudentAccountsJob::CHUNK, preserve_keys: true)))
                ->name('Cuentas de alumnos del SII')
                ->onQueue(StudentAccountsStep::QUEUE)
                ->allowFailures()
                ->dispatch();
        }
    }
}
