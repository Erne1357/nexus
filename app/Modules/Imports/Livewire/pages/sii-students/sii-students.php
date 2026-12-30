<?php

use App\Modules\Imports\Actions\StudentUploads\DiscardStudentUpload;
use App\Modules\Imports\Actions\StudentUploads\StartStudentUploadApply;
use App\Modules\Imports\Actions\StudentUploads\StoreStudentUpload;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Queries\StudentUploadsQuery;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/**
 * «Alumnos y kárdex del SII» (tarea 1.237), con la forma de «Oferta del SII»: arriba lo vigente, debajo las subidas, y subir y
 * revisar en un drawer. Revisar y aplicar corren en la cola; mientras, la página se consulta sola cada tres segundos.
 *
 * Solo el administrador (StudentUploadPolicy); cada método vuelve a autorizar.
 */
new #[Title('Alumnos y kárdex del SII')] class extends Component
{
    use Toast, WithFileUploads;

    /** El tope de Livewire para un archivo temporal, en KB, como en Importaciones. */
    private const string FILE_RULE = 'max:19000';

    public bool $showPanel = false;

    /** La subida abierta en el drawer; '' es el formulario para subir. */
    public string $uploadId = '';

    /** @var TemporaryUploadedFile|null */
    public $students = null;

    /** @var TemporaryUploadedFile|null */
    public $history = null;

    /** @var TemporaryUploadedFile|null */
    public $selection = null;

    public bool $confirmRemovals = false;

    public function mount(): void
    {
        $this->authorize('viewAny', StudentUpload::class);
    }

    public function openUpload(): void
    {
        $this->authorize('create', StudentUpload::class);

        $this->resetPanel();
        $this->showPanel = true;
    }

    public function open(string $id, StudentUploadsQuery $query): void
    {
        $this->authorize('viewAny', StudentUpload::class);

        $upload = $query->find($id) ?? abort(404);
        $this->resetPanel();
        $this->uploadId = $upload->id;
        $this->showPanel = true;
    }

    /**
     * Guarda los archivos y manda la revisión a la cola. Lo que rechaza la Action sale en su campo.
     */
    public function review(StoreStudentUpload $store): void
    {
        $this->authorize('create', StudentUpload::class);

        $file = ['file', 'extensions:csv,txt,zip', self::FILE_RULE];
        $this->validate([
            'students' => ['required', ...$file],
            'history' => ['required', ...$file],
            'selection' => ['nullable', ...$file],
        ], [
            'students.required' => 'Elija el archivo de alumnos.',
            'history.required' => 'Elija el archivo de historia.',
            'extensions' => 'El archivo debe ser .csv, .txt o .zip.',
            'max' => 'El archivo pasa de 19 MB. Comprímalo en un ZIP y súbalo otra vez.',
        ]);

        try {
            $upload = $store->handle(auth()->user(), $this->students, $this->history, $this->selection);
        } finally {
            $this->deleteFiles();
        }

        $this->resetPanel();
        $this->uploadId = $upload->id;
        $this->showPanel = true;
    }

    public function apply(StartStudentUploadApply $start, StudentUploadsQuery $query): void
    {
        $upload = $query->find($this->uploadId) ?? abort(404);
        $this->authorize('apply', $upload);

        try {
            $start->handle($upload, auth()->user(), $this->confirmRemovals);
        } catch (ValidationException $exception) {
            $this->addError('upload', $exception->errors()['upload'][0]);
        }
    }

    public function discard(DiscardStudentUpload $discard, StudentUploadsQuery $query): void
    {
        $upload = $query->find($this->uploadId) ?? abort(404);
        $this->authorize('apply', $upload);

        try {
            $discard->handle($upload, auth()->user());
        } catch (ValidationException $exception) {
            $this->addError('upload', $exception->errors()['upload'][0]);

            return;
        }

        $this->showPanel = false;
        $this->success('Subida descartada', 'Ningún alumno cambió.');
    }

    /**
     * @return array<string, mixed>
     */
    public function with(StudentUploadsQuery $query): array
    {
        $uploads = $query->uploads();
        $upload = $this->showPanel && $this->uploadId !== '' ? $query->find($this->uploadId) : null;

        return [
            'current' => $query->current(),
            'uploads' => $uploads,
            'working' => $uploads->contains(fn (StudentUpload $row): bool => $row->status->inProgress()),
            'upload' => $upload,
            'pending' => $upload?->status === StudentUploadStatus::Reviewed,
            'errorsFound' => $upload === null ? [] : $query->findings($upload, 'errors'),
            'warnings' => $upload === null ? [] : $query->findings($upload, 'warnings'),
        ];
    }

    private function resetPanel(): void
    {
        $this->deleteFiles();
        $this->reset('uploadId', 'confirmRemovals');
        $this->resetErrorBag();
    }

    /** Borra los archivos temporales, que traen datos personales, también cuando se rechazan. */
    private function deleteFiles(): void
    {
        foreach ([$this->students, $this->history, $this->selection] as $file) {
            $file?->delete();
        }

        $this->reset('students', 'history', 'selection');
    }
};
