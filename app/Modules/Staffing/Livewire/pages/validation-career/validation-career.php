<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Livewire\Concerns\WithModalityScope;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Staffing\Actions\Validation\RecordLoadObservation;
use App\Modules\Staffing\Actions\Validation\UpdateLoadObservation;
use App\Modules\Staffing\Actions\Validation\ValidateCareerLoad;
use App\Modules\Staffing\Actions\Validation\WithdrawLoadObservation;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Queries\CareerLoad;
use App\Modules\Staffing\Queries\CareerLoadQuery;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Validar la carga (tarea 1.93, VC-01 y VC-02; maqueta 1-coord-b «Lista y panel»): el coordinador revisa las materias,
 * los grupos y los lugares de su carrera en el periodo de carga y la modalidad (de todos los departamentos y campus,
 * VC-S1), observa lo que falta o sobra en un cajón y valida con confirmación. Lee con CareerLoadQuery y escribe con las
 * Actions de Staffing/Validation. Quién la abre lo decide StaffingPermission::LoadValidationCareer con la carrera
 * (CareerLoadQuery::careersFor); la modalidad se resuelve como en las demás pantallas de la carga. No se oculta con la
 * carga académica (VC-01).
 */
new #[Title('Validar la carga')] class extends Component
{
    use Toast;
    use WithModalityScope;

    /** Clave de la carrera; '' es la primera que puede validar. */
    #[Url(as: 'carrera')]
    public string $carrera = '';

    #[Url(as: 'semestre')]
    public string $semestre = '';

    #[Url(as: 'q')]
    public string $q = '';

    /** 'todas' o 'con-observacion'. */
    #[Url(as: 'segmento')]
    public string $segmento = 'todas';

    public bool $showObservation = false;

    public bool $showValidate = false;

    public string $kind = 'missing_group';

    public string $quantity = '1';

    public string $note = '';

    /** Materia de la observación (id); en «Falta la materia», la que se elige. */
    public string $subjectId = '';

    /** Grupo de «Cambiar lugares»; '' son todos los de la materia. */
    public string $groupId = '';

    #[Locked]
    public ?string $editingId = null;

    #[Locked]
    public ?string $termId = null;

    #[Locked]
    public ?string $modalityId = null;

    #[Locked]
    public ?string $message = null;

    /** Carreras que puede validar en la modalidad (id y nombre), resueltas al entrar y al cambiar de modalidad. */
    #[Locked]
    public array $careerOptions = [];

    protected ?Career $career = null;

    public function mount(Actor $context): void
    {
        abort_unless($context->allowsAny(StaffingPermission::LoadValidationCareer), 403);

        $this->updatedSegmento();
        $this->resolve($context, app(CareerLoadQuery::class));
    }

    public function updatedModalidad(Actor $context, CareerLoadQuery $query): void
    {
        $this->reset('carrera', 'semestre', 'q', 'showObservation');
        $this->resolve($context, $query);
    }

    public function updatedCarrera(Actor $context, CareerLoadQuery $query): void
    {
        $this->reset('semestre', 'q', 'showObservation');
        $this->resolve($context, $query);
    }

    public function updatedSegmento(): void
    {
        $this->segmento = $this->segmento === 'con-observacion' ? 'con-observacion' : 'todas';
    }

    /** VC-02: abre el cajón para observar una materia de la carga, o uno de sus grupos. */
    public function openObservation(string $subjectId, ?string $groupId = null): void
    {
        $board = $this->board(app(CareerLoadQuery::class));
        $subject = collect($board->subjects)->first(fn ($row): bool => $row->subject->getKey() === $subjectId);
        abort_if($subject === null, 404);

        $this->resetForm();
        $this->subjectId = $subjectId;
        $this->groupId = $groupId !== null && collect($subject->groups)->contains(fn (array $row): bool => $row['group']->getKey() === $groupId) ? $groupId : '';
        $this->kind = $this->groupId !== '' ? LoadObservationKind::ChangeSeats->value : LoadObservationKind::MissingGroup->value;
        $this->showObservation = true;
    }

    /** VC-02: «Falta una materia que no está en la carga». */
    public function openMissingSubject(): void
    {
        $this->resetForm();
        $this->kind = LoadObservationKind::MissingSubject->value;
        $this->showObservation = true;
    }

    public function updatedKind(): void
    {
        if (LoadObservationKind::tryFrom($this->kind) === null) {
            $this->kind = LoadObservationKind::MissingGroup->value;
        }

        $this->resetErrorBag();
    }

    public function editObservation(string $id): void
    {
        $observation = $this->observationOrFail($id);

        if (! $observation->isPending()) {
            $this->error('La observación ya no está pendiente.');

            return;
        }

        $this->resetForm();
        $this->editingId = $observation->getKey();
        $this->subjectId = $observation->subject_id;
        $this->groupId = (string) $observation->group_id;
        $this->kind = $observation->kind->value;
        $this->quantity = (string) ($observation->quantity ?? '1');
        $this->note = (string) $observation->note;
        $this->showObservation = true;
    }

    public function saveObservation(CareerLoadQuery $query, RecordLoadObservation $record, UpdateLoadObservation $update): void
    {
        $board = $this->board($query);
        $kind = LoadObservationKind::tryFrom($this->kind) ?? LoadObservationKind::MissingGroup;
        $quantity = ctype_digit(trim($this->quantity)) && trim($this->quantity) !== '' ? (int) trim($this->quantity) : null;
        $this->resetErrorBag();

        if ($kind->needsQuantity() && $quantity === null) {
            $this->addError('quantity', 'Indica la cantidad, mayor que cero.');

            return;
        }

        try {
            if ($this->editingId !== null) {
                $update->handle($this->observationOrFail($this->editingId), Auth::user(), $kind, $quantity, $this->note);
            } else {
                $subject = null;
                $group = null;

                if ($kind === LoadObservationKind::MissingSubject) {
                    $subject = $query->missingSubjects((string) $this->termId, (string) $this->modalityId, (string) $this->career?->getKey())->firstWhere('id', $this->subjectId);
                } else {
                    $row = collect($board->subjects)->first(fn ($line): bool => $line->subject->getKey() === $this->subjectId);
                    $subject = $row?->subject;
                    $group = $kind === LoadObservationKind::ChangeSeats && $this->groupId !== ''
                        ? collect($row?->groups ?? [])->first(fn (array $line): bool => $line['group']->getKey() === $this->groupId)['group'] ?? null
                        : null;
                }

                if ($subject === null) {
                    $this->addError($kind === LoadObservationKind::MissingSubject ? 'kind' : 'observation', $kind === LoadObservationKind::MissingSubject ? 'Elige la materia que falta.' : 'Esa materia ya no está en la carga.');

                    return;
                }

                $record->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, $this->career, $subject, $group, $kind, $quantity, $this->note);
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, (string) $messages[0]);
            }

            return;
        }

        $this->showObservation = false;
        $this->resetForm();
        $this->success('Observación guardada', 'La atiende el departamento de la materia.');
    }

    public function withdraw(string $id, WithdrawLoadObservation $action): void
    {
        $observation = $this->observationOrFail($id);

        try {
            $action->handle($observation, Auth::user());
        } catch (ValidationException $e) {
            $this->error((string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->success('Observación retirada');
    }

    public function confirmValidate(CareerLoadQuery $query): void
    {
        $this->board($query);
        $this->showValidate = true;
    }

    public function validateLoad(CareerLoadQuery $query, ValidateCareerLoad $action): void
    {
        $this->board($query);
        $action->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, $this->career);

        $this->showValidate = false;
        $this->success('Carga validada', 'Si después cambia, puedes volver a validar.');
    }

    public function with(CareerLoadQuery $query): array
    {
        $scope = ['modalityOptions' => $this->modalityOptions(), 'shownModality' => $this->requiredModality(), 'careerOptions' => $this->careerOptions];

        if ($this->termId === null || $this->modalityId === null || $this->message !== null) {
            return ['board' => null, ...$scope];
        }

        // Una petición puede llegar de una página que ya perdió el alcance: se vuelve a autorizar.
        $board = $this->board($query);
        $visible = $board->filtered($this->semestre, $this->segmento, $this->q);
        $board->validation?->loadMissing('validator');

        $departments = collect($board->subjects)->countBy(fn ($row): string => (string) $row->department->getKey());
        $semesters = collect($board->subjects)->pluck('semester')->unique()->sort()->values();
        $missing = $this->showObservation && $this->kind === LoadObservationKind::MissingSubject->value && $this->editingId === null
            ? $query->missingSubjects((string) $this->termId, (string) $this->modalityId, (string) $this->career?->getKey())->all()
            : [];
        $missing = EloquentCollection::make($missing)->load('department');
        $kindSubject = collect($board->subjects)->first(fn ($row): bool => $row->subject->getKey() === $this->subjectId);

        return [
            ...$scope,
            'board' => $board,
            'visible' => $visible,
            'majorityDepartment' => $departments->sortDesc()->keys()->first(),
            'withObservation' => count(array_filter($board->subjects, fn ($row): bool => $row->observation !== null)),
            'semesterOptions' => $semesters->map(fn (int $semester): array => ['id' => (string) $semester, 'name' => "Semestre {$semester}"])->prepend(['id' => '', 'name' => 'Todos los semestres'])->all(),
            'missing' => $missing,
            'kinds' => LoadObservationKind::cases(),
            'needsQuantity' => LoadObservationKind::tryFrom($this->kind)?->needsQuantity() ?? false,
            'formSubject' => $kindSubject,
            'formDepartment' => $this->kind === LoadObservationKind::MissingSubject->value
                ? $missing->firstWhere('id', $this->subjectId)?->department
                : $kindSubject?->department,
            'validatedBy' => $board->validation?->validator,
        ];
    }

    /**
     * La carga de la carrera elegida, con el alcance vuelto a revisar: la carrera debe seguir entre las que el
     * usuario valida (CareerLoadQuery::careersFor), o 403.
     */
    private function board(CareerLoadQuery $query): CareerLoad
    {
        abort_if($this->termId === null || $this->modalityId === null || $this->carrera === '', 403);

        $this->career ??= $query->careersFor(app(Actor::class), $this->modalityId)->first(fn (Career $career): bool => $career->code === $this->carrera);
        abort_if($this->career === null, 403);

        return $query->board($this->termId, $this->modalityId, $this->career->getKey());
    }

    private function observationOrFail(string $id): LoadObservation
    {
        /** @var LoadObservation $observation */
        $observation = KeyLookup::findOrFail(LoadObservation::query()->visible()->where('term_id', $this->termId)->where('modality_id', $this->modalityId), $id);
        $this->authorize('update', $observation);

        return $observation;
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'kind', 'quantity', 'note', 'subjectId', 'groupId');
        $this->resetErrorBag();
    }

    private function resolve(Actor $context, CareerLoadQuery $query): void
    {
        $this->termId = $this->modalityId = null;
        $this->career = null;
        $this->careerOptions = [];
        $modality = $this->requiredModality();
        $this->modalidad = $modality->code;
        $term = $context->loadTerm();

        if ($term === null) {
            $this->message = 'No hay un periodo activo: elige uno en tu credencial.';

            return;
        }

        $careers = $query->careersFor($context, $modality->getKey());
        $this->careerOptions = $careers->map(fn (Career $option): array => ['id' => $option->code, 'name' => "{$option->code} · {$option->name}"])->values()->all();
        $career = $this->carrera === '' ? $careers->first() : $careers->first(fn (Career $option): bool => $option->code === $this->carrera);

        abort_if($this->carrera !== '' && $career === null, 403);

        if ($career === null) {
            $this->message = "No coordinas una carrera con carga en {$modality->name}.";

            return;
        }

        $this->carrera = $career->code;
        $this->career = $career;
        $this->termId = $term->getKey();
        $this->modalityId = $modality->getKey();
        $this->message = null;
    }
};
