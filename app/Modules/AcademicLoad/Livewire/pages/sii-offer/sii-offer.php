<?php

use App\Modules\AcademicLoad\Actions\Offer\ApplyOfferUpload;
use App\Modules\AcademicLoad\Actions\Offer\DiscardOfferUpload;
use App\Modules\AcademicLoad\Actions\Offer\StoreOfferUpload;
use App\Modules\AcademicLoad\Enums\OfferChange;
use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\AcademicLoad\Queries\OfferUploadsQuery;
use App\Modules\Core\Models\Term;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/**
 * «Oferta del SII» (tarea 1.231; variante C «Historial y panel», elegida por el usuario el 28 de diciembre de 2026): los
 * grupos y horarios del SII que ven los alumnos. La página muestra la oferta vigente del periodo y sus subidas; subir y
 * revisar va en un drawer.
 *
 * 1. Se suben `grupos` y `horarios` juntos (StoreOfferUpload). La copia temporal, que trae RFC, se borra al terminar.
 * 2. El drawer enseña qué cambia contra la oferta vigente, los errores y los avisos. No se ha cambiado nada todavía.
 * 3. «Aplicar a la oferta» (ApplyOfferUpload) o «Descartar» (DiscardOfferUpload). Si quita más grupos de lo normal, pide
 *    marcar la casilla que dice cuántos.
 *
 * Solo el administrador (OfferUploadPolicy); cada método vuelve a autorizar.
 */
new #[Title('Oferta del SII')] class extends Component
{
    use Toast, WithFileUploads;

    /** El tope de Livewire para un archivo temporal, en KB, como en Importaciones. */
    private const string FILE_RULE = 'max:19000';

    /** La clave del periodo. */
    #[Url(as: 'periodo', except: '')]
    public string $term = '';

    public bool $showPanel = false;

    /** La subida abierta en el drawer; '' es el formulario para subir. */
    public string $uploadId = '';

    /** @var TemporaryUploadedFile|null */
    public $groups = null;

    /** @var TemporaryUploadedFile|null */
    public $sessions = null;

    /** Un valor de OfferChange. */
    public string $change = 'added';

    public bool $confirmRemovals = false;

    public function mount(OfferUploadsQuery $query): void
    {
        $this->authorize('viewAny', OfferUpload::class);

        $this->term = $query->chosenTerm($query->terms(), $this->term)->code ?? '';
    }

    public function openUpload(): void
    {
        $this->authorize('create', OfferUpload::class);

        $this->resetPanel();
        $this->showPanel = true;
    }

    public function open(string $id, OfferUploadsQuery $query): void
    {
        $this->authorize('viewAny', OfferUpload::class);

        $upload = $query->find($this->currentTerm($query), $id) ?? abort(404);
        $this->resetPanel();
        $this->show($upload);
    }

    /**
     * Sube y revisa los dos archivos. Lo que rechaza la Action sale en su campo.
     */
    public function review(StoreOfferUpload $store, OfferUploadsQuery $query): void
    {
        $this->authorize('create', OfferUpload::class);

        $this->validate([
            'groups' => ['required', 'file', 'extensions:csv,txt', self::FILE_RULE],
            'sessions' => ['required', 'file', 'extensions:csv,txt', self::FILE_RULE],
        ], [
            'groups.required' => 'Elija el archivo de grupos.',
            'sessions.required' => 'Elija el archivo de horarios.',
            'extensions' => 'El archivo debe ser .csv, como lo exporta el SII.',
            'max' => 'El archivo pasa de 19 MB.',
        ]);

        try {
            $upload = $store->handle(
                $this->currentTerm($query),
                $this->groups->getRealPath(), $this->groups->getClientOriginalName(),
                $this->sessions->getRealPath(), $this->sessions->getClientOriginalName(),
                auth()->user(),
            );
        } finally {
            $this->deleteFiles();
        }

        $this->resetPanel();
        $this->show($upload);
    }

    public function apply(ApplyOfferUpload $apply, OfferUploadsQuery $query): void
    {
        $upload = $query->find($this->currentTerm($query), $this->uploadId) ?? abort(404);
        $this->authorize('apply', $upload);

        try {
            $apply->handle($upload, auth()->user(), $this->confirmRemovals);
        } catch (ValidationException $exception) {
            $this->addError('upload', $exception->errors()['upload'][0]);

            return;
        }

        $this->showPanel = false;
        $this->success('Oferta aplicada', number_format($upload->summary['counts']['groups']).' grupos en la oferta de '.e($upload->term->name).'.');
    }

    public function discard(DiscardOfferUpload $discard, OfferUploadsQuery $query): void
    {
        $upload = $query->find($this->currentTerm($query), $this->uploadId) ?? abort(404);
        $this->authorize('apply', $upload);

        $discard->handle($upload, auth()->user());
        $this->showPanel = false;
        $this->success('Subida descartada', 'La oferta no cambió.');
    }

    public function updatedTerm(): void
    {
        $this->authorize('viewAny', OfferUpload::class);

        $this->showPanel = false;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(OfferUploadsQuery $query): array
    {
        $terms = $query->terms();
        $term = $terms->firstWhere('code', $this->term);
        $upload = $term !== null && $this->showPanel && $this->uploadId !== '' ? $query->find($term, $this->uploadId) : null;
        $change = OfferChange::tryFrom($this->change) ?? OfferChange::Added;

        return [
            'terms' => $terms,
            'chosenTerm' => $term,
            'current' => $term === null ? null : $query->current($term),
            'uploads' => $term === null ? collect() : $query->uploads($term),
            'upload' => $upload,
            'pending' => $upload?->status === OfferUploadStatus::Reviewed,
            'chosenChange' => $change,
            'changes' => $upload === null ? [] : $query->changes($upload, $change),
            'errorsFound' => $upload === null ? [] : $query->findings($upload, 'errors'),
            'warnings' => $upload === null ? [] : $query->findings($upload, 'warnings'),
        ];
    }

    private function currentTerm(OfferUploadsQuery $query): Term
    {
        return $query->terms()->firstWhere('code', $this->term) ?? abort(404);
    }

    /** Abre la revisión en el primer tipo de cambio que trae algo; si quita demasiados, en los quitados. */
    private function show(OfferUpload $upload): void
    {
        $this->uploadId = $upload->id;
        $changes = $upload->summary['changes'] ?? [];
        $first = collect(OfferChange::cases())->first(fn (OfferChange $change): bool => ($changes[$change->value] ?? 0) > 0);
        $this->change = (($upload->summary['needs_confirmation'] ?? false) ? OfferChange::Removed : ($first ?? OfferChange::Added))->value;
        $this->showPanel = true;
    }

    private function resetPanel(): void
    {
        $this->deleteFiles();
        $this->reset('uploadId', 'change', 'confirmRemovals');
        $this->resetErrorBag();
    }

    /** Borra los dos archivos temporales, que traen RFC, también cuando la revisión los rechaza. */
    private function deleteFiles(): void
    {
        $this->groups?->delete();
        $this->sessions?->delete();
        $this->reset('groups', 'sessions');
    }
};
