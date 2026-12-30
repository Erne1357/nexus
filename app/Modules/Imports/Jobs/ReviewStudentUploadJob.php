<?php

namespace App\Modules\Imports\Jobs;

use App\Modules\Imports\Actions\StudentUploads\FailStudentUpload;
use App\Modules\Imports\Actions\StudentUploads\ReviewStudentUpload;
use App\Modules\Imports\Models\StudentUpload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Revisa en la cola una subida de alumnos y kárdex: son dos millones de renglones y tarda cerca de un minuto. Un solo intento: si falla o pasa del tiempo máximo, la transacción se revierte y la subida queda fallida, sin tocar a
 * ningún alumno. `timeout` queda por debajo del `retry_after` de la cola, como en ValidateQueuedBatch.
 */
final class ReviewStudentUploadJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = ValidateQueuedBatch::TIMEOUT;

    public bool $failOnTimeout = true;

    public function __construct(public StudentUpload $upload) {}

    public function handle(ReviewStudentUpload $action): void
    {
        $action->handle($this->upload);
    }

    public function failed(?Throwable $exception): void
    {
        app(FailStudentUpload::class)->handle($this->upload, 'Ocurrió un error en el servidor. Ningún alumno cambió. Suba los archivos otra vez y, si se repite, avise al administrador.');
    }
}
