<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Queries\DepartmentQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Livewire\Concerns\ReturnsToValidation;
use App\Modules\Core\Queries\PositionMailboxQuery;
use App\Modules\Faculty\Actions\AddAdscription;
use App\Modules\Faculty\Actions\CreateTeacher;
use App\Modules\Faculty\Actions\DischargeTeacherFromDepartment;
use App\Modules\Faculty\Actions\SetTeacherActive;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Enums\FacultyPermission;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Enums\TeacherDegree;
use App\Modules\Faculty\Jobs\ProvisionTeacherUsersJob;
use App\Modules\Faculty\Livewire\Concerns\EditsInstitutionalEmail;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Queries\TeacherQuery;
use App\Modules\Faculty\Rules\HumanResourcesReach;
use App\Modules\Faculty\Rules\TeacherRfc;
use App\Modules\Faculty\Rules\TeacherRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * Catálogo de Docentes (tarea 1.12, spec 4.3 con la adenda del 30 de octubre de 2026), con la forma de Campus y los
 * filtros de Materias: tabla con búsqueda por número o nombre y filtros de departamento, tipo de plaza y estado (por
 * omisión, los activos), más el aviso de cuántos activos no tienen correo institucional, que los filtra, y el estado
 * del acceso de cada uno (AC-04); alta y edición en un
 * modal, y al editar, el correo institucional con las reglas de la ficha (AC-06, EditsInstitutionalEmail); en
 * «Acciones», «Desasignar de <Departamento>» con su consecuencia (D10) y «Desactivar/Activar». Un docente no se borra: se
 * da de baja, y su usuario con él. Los docentes son de todo el Tec: la asignación es solo de un departamento.
 *
 * Lo ven el admin y la Subdirección, a todos, y los jefes de departamento y de proyecto docente, a los de su
 * departamento (TeacherPolicy; TeacherQuery lista con la misma regla). El alta lleva el departamento de quien da de
 * alta: el jefe, el suyo, sin elegirlo; el admin y la Subdirección lo eligen. Si el número ya existe, no se da de
 * alta otra vez: al admin y a la Subdirección se les ofrece asignarlo a ese departamento sin cambiar sus datos; a
 * un jefe solo se le dice que ya está registrado (S9, supuesto por confirmar). La baja es solo del admin y la
 * Subdirección; los jefes quitan al docente de su departamento y, con la última asignación, queda dado de baja
 * (DischargeTeacherFromDepartment, CV8). El admin además encola «Dar de
 * alta usuarios» (ProvisionTeacherUsersJob) desde «Más acciones».
 *
 * El componente lee con TeacherQuery, autoriza en mount() y en cada acción (una petición puede llegar con una página
 * que abrió otra sesión), valida la forma de los datos y llama a las Actions, que hacen cumplir las reglas. Los
 * campos se llaman como las columnas, así los errores de las Actions caen en su campo.
 */
new #[Title('Docentes')] class extends Component
{
    use EditsInstitutionalEmail, ReturnsToValidation, Toast, WithPagination;

    /** El número es de un docente borrado: no se reutiliza ni se adscribe. */
    private const string DELETED_RFC = 'Ese RFC pertenece a un docente borrado; pida a Subdirección que lo revise.';

    /** El número es de un docente dado de baja: primero se reactiva. */
    private const string INACTIVE_RFC = 'Ese RFC es de un docente dado de baja: reactívelo desde la lista antes de asignarlo.';

    /** A un jefe no se le dice de quién es un número que ya existe (S9, supuesto por confirmar). */
    private const string TAKEN_RFC = 'Ese RFC ya está registrado. Pida a Subdirección que lo adscriba a su departamento.';

    /** RFC o nombre; se recuerda en la sesión del usuario (DESIGN.md). */
    #[Session]
    public string $search = '';

    /** Id del departamento de una asignación; '' son todos. */
    #[Session]
    public string $departmentFilter = '';

    /** Valor de PositionKind; '' son todos. */
    #[Session]
    public string $kindFilter = '';

    /**
     * '' (activos e inactivos), 'active' o 'inactive'. Por omisión, los activos (tarea 1.21); la llave de la sesión es
     * otra que la de antes para que el nuevo valor por omisión llegue también a quien ya había abierto la lista.
     */
    #[Session(key: 'faculty.teachers.status.v2')]
    public string $status = 'active';

    /**
     * '' (con y sin correo institucional) o 'missing'. No va en la barra, donde no cabe un quinto filtro a 1440 px: lo
     * pone el aviso de cuántos docentes activos no tienen correo institucional (showMissingEmails()) y lo quita «Ver
     * todos».
     */
    #[Session]
    public string $emailFilter = '';

    public bool $showModal = false;

    /** El docente que se edita; null es un alta. El navegador no lo puede cambiar. */
    #[Locked]
    public ?string $editingId = null;

    /** En un alta, el docente que ya existe con el número capturado (S9); null si no hay. */
    #[Locked]
    public ?string $existingId = null;

    /** Su número y su nombre, para el aviso. */
    #[Locked]
    public string $existingLabel = '';

    public string $rfc = '';

    public string $name = '';

    public string $email = '';

    /** Valor de TeacherDegree; '' es sin grado. */
    public string $degree = '';

    /** `Y-m-d`; '' es sin fecha. */
    public string $hired_on = '';

    /** El departamento del alta. */
    public string $department_id = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Teacher::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(TeacherQuery $teachers, Actor $context, PositionMailboxQuery $mailboxes): array
    {
        $options = $teachers->filterOptions($context);
        $this->forgetFiltersOutside($options);
        $term = $context->loadTerm();
        $page = $teachers->forTable(
            $context,
            $this->search,
            $this->departmentFilter === '' ? null : $this->departmentFilter,
            PositionKind::tryFrom($this->kindFilter),
            match ($this->status) {
                'active' => true,
                'inactive' => false,
                default => null,
            },
            withInstitutionalEmail: $this->emailFilter === 'missing' ? false : null,
        );
        $editing = $this->showModal && $this->editingId !== null ? $teachers->findOrFail($this->editingId) : null;
        $targets = $this->showModal && $this->editingId === null ? $teachers->adscriptionTargets($context) : [];

        return [
            'teachers' => $page,
            'hours' => $teachers->baseHoursFor($term, $page),
            'access' => $teachers->accessFor($page),
            'rowActions' => $this->rowActions($page, $context),
            'term' => $term,
            'options' => $options,
            'targets' => $targets,
            'targetCode' => collect($targets)->firstWhere('id', $this->department_id)['code'] ?? null,
            'kinds' => array_map(fn (PositionKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], PositionKind::cases()),
            'degrees' => array_map(fn (TeacherDegree $degree): array => ['id' => $degree->value, 'name' => $degree->label()], TeacherDegree::cases()),
            'statuses' => [['id' => 'active', 'name' => 'Activos'], ['id' => 'inactive', 'name' => 'Inactivos']],
            'missingEmails' => $this->emailFilter === 'missing' ? 0 : $teachers->missingInstitutionalEmailCount(
                $context,
                $this->search,
                $this->departmentFilter === '' ? null : $this->departmentFilter,
                PositionKind::tryFrom($this->kindFilter),
            ),
            'institutionalDomain' => config('nexus.institutional_email_domain'),
            'institutionalEmailReason' => $editing === null ? null : $this->institutionalEmailReason($editing),
            'positionMailboxes' => $editing?->user === null ? [] : $mailboxes->forUser($editing->user),
            'canProvision' => Gate::allows('provisionUsers', Teacher::class),
            // La asignación y el acceso son las columnas descriptivas: se ocultan debajo de 1024 y de 1200 px.
            'headers' => [
                ['key' => 'rfc', 'label' => 'RFC'],
                ['key' => 'name', 'label' => 'Nombre', 'class' => 'min-w-36 min-[1200px]:min-w-52'],
                ['key' => 'adscriptions', 'label' => 'Asignación', 'class' => 'max-[1023px]:hidden'],
                ['key' => 'base_hours', 'label' => 'Horas base', 'class' => 'text-right'],
                ['key' => 'access', 'label' => 'Acceso', 'class' => 'max-[1200px]:hidden'],
                ['key' => 'is_active', 'label' => 'Estado'],
            ],
            // DESIGN.md, "Insignias de estado": la fila de un inactivo pasa a text-neutral.
            'rowDecoration' => ['text-neutral' => fn (Teacher $teacher): bool => ! $teacher->is_active],
        ];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'departmentFilter', 'kindFilter', 'status', 'emailFilter'], true)) {
            $this->resetPage();
        }
    }

    /**
     * «Ver solo esos», del aviso de los docentes activos sin correo institucional (AC-04): filtra a los que no lo tienen
     * y vuelve el estado a «Activos», así la lista muestra exactamente a los que contó el aviso, que cuenta con la misma
     * búsqueda y los mismos filtros de departamento y tipo.
     */
    public function showMissingEmails(): void
    {
        $this->emailFilter = 'missing';
        $this->status = 'active';
        $this->resetPage();
    }

    /**
     * Al capturar el número en un alta, si ya hay un docente con él, ofrece asignarlo (S9).
     */
    public function updatedRfc(): void
    {
        if ($this->editingId !== null) {
            return;
        }

        $this->authorize('create', Teacher::class);
        $this->resetErrorBag(['adscription', 'rfc']);
        $this->lookUpExisting();
    }

    public function create(TeacherQuery $teachers, Actor $context): void
    {
        $this->authorize('create', Teacher::class);

        $this->resetValidation();
        $this->reset('editingId', 'existingId', 'existingLabel', 'rfc', 'name', 'email', 'institutional_email', 'degree', 'hired_on', 'department_id');

        // Si solo puede dar de alta en un departamento (el jefe, el suyo), ya va elegido.
        $targets = $teachers->adscriptionTargets($context);
        $this->department_id = count($targets) === 1 ? $targets[0]['id'] : '';
        $this->showModal = true;
    }

    public function edit(string $id, TeacherQuery $teachers): void
    {
        $teacher = $teachers->findOrFail($id);
        $this->authorize('update', $teacher);

        $this->resetValidation();
        $this->reset('existingId', 'existingLabel', 'department_id');
        $this->editingId = $teacher->id;
        $this->rfc = $teacher->rfc;
        $this->name = $teacher->name;
        $this->email = (string) $teacher->email;
        $this->fillInstitutionalEmail($teacher);
        $this->degree = $teacher->degree?->value ?? '';
        $this->hired_on = $teacher->hired_on?->toDateString() ?? '';
        $this->showModal = true;
    }

    public function save(CreateTeacher $createTeacher, UpdateTeacher $updateTeacher, TeacherQuery $teachers, Actor $context): void
    {
        if ($this->editingId !== null) {
            $teacher = $teachers->findOrFail($this->editingId);
            $this->authorize('update', $teacher);
            $data = $this->validatedData();
            $institutionalEmail = $this->institutionalEmailChange($teacher);

            if ($institutionalEmail === null) {
                return;
            }

            $teacher = $updateTeacher->handle($teacher, [...$data, ...$institutionalEmail]);
            $this->success('Docente actualizado', $this->describe($teacher));
            $this->showModal = false;

            return;
        }

        $this->authorize('create', Teacher::class);

        // Un número que ya existe no se da de alta otra vez: el modal cambia a «Asignar» (S9).
        if ($this->lookUpExisting() !== null) {
            return;
        }

        $data = $this->validatedData(creating: true);
        $department = $this->allowedDepartment($teachers, $context);

        $teacher = $createTeacher->handle($data, $department);

        if ($teacher->user_id === null) {
            $this->warning('Docente creado sin usuario', $this->describe($teacher).e(": ya hay un usuario {$teacher->rfc} que no se puede ligar; lo resuelve el administrador."));
        } else {
            $this->success('Docente creado', $this->describe($teacher));
        }

        $this->showModal = false;
    }

    /**
     * S9: adscribe al docente que ya existe con el número capturado al departamento del alta, sin cambiar sus datos.
     * Solo el admin y la Subdirección (TeacherPolicy::adscribe). Si mientras tanto el docente se dio de baja o se
     * borró, lo dice en el número y no escribe.
     *
     * @throws ValidationException
     */
    public function adscribeExisting(AddAdscription $addAdscription, TeacherQuery $teachers, Actor $context): void
    {
        $this->authorize('adscribe', Teacher::class);

        if ($this->existingId === null) {
            return;
        }

        $teacher = $teachers->findForAdscription($this->existingId);

        if ($teacher === null || $teacher->trashed() || ! $teacher->is_active) {
            $this->reset('existingId', 'existingLabel');

            throw ValidationException::withMessages(['rfc' => $teacher === null || $teacher->trashed() ? self::DELETED_RFC : self::INACTIVE_RFC]);
        }

        $this->validate(['department_id' => ['required', 'string']]);
        $department = $this->allowedDepartment($teachers, $context);

        $addAdscription->handle($teacher, $department);

        $this->success(e("Docente asignado a {$department->code}"), $this->describe($teacher));
        $this->showModal = false;
    }

    /**
     * «Desasignar de <Departamento>» (D10): quita una asignación del docente; si era la principal, la principal pasa a la más
     * antigua que le quede, y sin ninguna el docente queda dado de baja y su cuenta se inhabilita
     * (DischargeTeacherFromDepartment, CV8, confirmado el 12 de noviembre de 2026).
     */
    public function removeAdscription(string $id, TeacherQuery $teachers, DischargeTeacherFromDepartment $discharge): void
    {
        $adscription = $teachers->findAdscriptionOrFail($id);
        $this->authorize('removeAdscription', [Teacher::class, $adscription]);

        $teacher = $adscription->teacher ?? abort(404);
        $removal = $discharge->handle($adscription);

        $this->success(
            e($removal['deactivated'] ? "Docente dado de baja de {$adscription->department?->name}" : "Docente desasignado de {$adscription->department?->name}"),
            $this->describe($teacher).($removal['outcome'] === null ? '' : e("; {$removal['outcome']}")),
        );
    }

    public function toggleActive(string $id, TeacherQuery $teachers, SetTeacherActive $setTeacherActive): void
    {
        $teacher = $teachers->findOrFail($id);
        $this->authorize('deactivate', $teacher);

        $teacher = $setTeacherActive->handle($teacher, ! $teacher->is_active);

        $this->success($teacher->is_active ? 'Docente activado' : 'Docente desactivado', $this->describe($teacher));
    }

    /**
     * «Dar de alta usuarios»: encola la sincronización del acceso de todos los docentes, a nombre de quien la pide. Los
     * usuarios que crea nacen sin acceso (AC-02).
     */
    public function provisionUsers(Actor $context): void
    {
        $this->authorize('provisionUsers', Teacher::class);

        ProvisionTeacherUsersJob::dispatch($context->user());

        $this->success('Alta de usuarios en cola', 'Se revisa el acceso de todos los docentes en segundo plano; el resultado queda en la bitácora.');
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'rfc' => 'RFC',
            'name' => 'nombre',
            'email' => 'correo',
            'institutional_email' => 'correo institucional',
            'degree' => 'grado',
            'hired_on' => 'fecha de ingreso',
            'department_id' => 'departamento',
        ];
    }

    /**
     * Los datos validados en forma. El número y el departamento solo en un alta: el número no se edita.
     *
     * @return array{rfc?: string, name: string, email: string, degree: string, hired_on: string}
     */
    private function validatedData(bool $creating = false): array
    {
        $data = $this->validate([
            ...($creating ? [
                'rfc' => ['required', 'string', new TeacherRfc],
                'department_id' => ['required', 'string'],
            ] : []),
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            ...($creating ? [] : ['institutional_email' => ['nullable', 'string', 'max:255']]),
            'degree' => ['nullable', Rule::enum(TeacherDegree::class)],
            'hired_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            ...($creating ? ['rfc' => $data['rfc']] : []),
            'name' => $data['name'],
            'email' => (string) $data['email'],
            'degree' => (string) $data['degree'],
            'hired_on' => (string) $data['hired_on'],
        ];
    }

    /**
     * El departamento del alta, si está entre los que puede elegir y TeacherPolicy le deja dar de alta en él; si no,
     * un error en el departamento.
     *
     * @throws ValidationException
     */
    private function allowedDepartment(TeacherQuery $teachers, Actor $context): Department
    {
        $allowed = in_array($this->department_id, array_column($teachers->adscriptionTargets($context), 'id'), true)
            && Gate::allows('create', [Teacher::class, $this->department_id]);

        if (! $allowed) {
            throw ValidationException::withMessages(['department_id' => 'Usted no da de alta docentes en ese departamento.']);
        }

        return app(DepartmentQuery::class)->findOrFail($this->department_id);
    }

    /**
     * Las acciones de cada fila del menú «Acciones», ya decididas con TeacherPolicy: «Desasignar de <Departamento>» por cada
     * asignación a un departamento que cubre (las de otros departamentos no se muestran), con su consecuencia (D10:
     * solo sale de ahí y qué principal queda, o queda dado de baja, CV8), deshabilitado con su motivo si es él mismo o si ocupa un puesto
     * (CV-S8); y «Desactivar/Activar», deshabilitado con su motivo si no le toca. Las asignaciones ya vienen con la
     * página; los puestos salen de una sola consulta.
     *
     * @param  LengthAwarePaginator<int, Teacher>  $teachers
     * @return array<string, array{removals: list<array{id: string, label: string, confirm: string, reason: ?string}>, deactivateReason: ?string}>
     */
    private function rowActions(LengthAwarePaginator $teachers, Actor $context): array
    {
        $actions = [];
        $queries = app(TeacherQuery::class);
        $reach = app(HumanResourcesReach::class);
        $staff = $queries->staffUserIds($teachers->getCollection()->pluck('user_id')->filter()->values()->all());
        $canDeactivate = $context->allows(FacultyPermission::TeacherDeactivate);

        foreach ($teachers as $teacher) {
            $removals = [];

            foreach ($teacher->adscriptions as $adscription) {
                if (! $reach->covers($context, FacultyPermission::TeacherDepartmentRemove, $adscription->department_id)) {
                    continue;
                }

                $adscription->setRelation('teacher', $teacher);
                $removals[] = [
                    'id' => $adscription->id,
                    'label' => 'Desasignar de '.$adscription->department?->name,
                    'title' => "¿Desasignar al docente {$teacher->rfc} de {$adscription->department?->name}?",
                    'confirm' => $queries->removalConsequence($adscription, $teacher->adscriptions),
                    'reason' => match (true) {
                        $teacher->user_id !== null && $teacher->user_id === $context->user()?->getKey() => 'No puede desasignarse a sí mismo de un departamento.',
                        $teacher->user_id !== null && isset($staff[$teacher->user_id]) && ! $canDeactivate => 'Ocupa un puesto: lo quitan el administrador o la Subdirección.',
                        $teacher->adscriptions->count() === 1 && ! $reach->covers($context, FacultyPermission::TeacherDepartmentRemoveLast, $adscription->department_id) => 'Es su último departamento: lo desasigna Recursos Humanos.',
                        default => null,
                    },
                ];
            }

            $actions[$teacher->id] = [
                'removals' => $removals,
                'deactivateReason' => match (true) {
                    Gate::allows('deactivate', $teacher) => null,
                    $teacher->user_id !== null && $teacher->user_id === $context->user()?->getKey() => 'No puede darse de baja a sí mismo.',
                    default => 'Solo el administrador y la Subdirección dan de baja a un docente.',
                },
            ];
        }

        return $actions;
    }

    /**
     * Busca al docente con el número capturado, también borrado, y da el que encuentra (el número ya no se puede dar de
     * alta). Al admin y a la Subdirección, si está activo, lo deja para el aviso de S9 con su número y su nombre. Si
     * no, lo dice en el número: borrado, dado de baja o, a un jefe, solo que ya está registrado, sin decir de quién
     * (S9, supuesto por confirmar).
     */
    private function lookUpExisting(): ?Teacher
    {
        $this->reset('existingId', 'existingLabel');

        try {
            $number = app(TeacherRules::class)->normalizeRfc($this->rfc);
        } catch (ValidationException) {
            return null;
        }

        $teacher = app(TeacherQuery::class)->findByRfc($number, withTrashed: true);

        if ($teacher === null) {
            return null;
        }

        $canAdscribe = Gate::allows('adscribe', Teacher::class);

        if ($canAdscribe && $teacher->is_active && ! $teacher->trashed()) {
            $this->existingId = $teacher->id;
            $this->existingLabel = "{$teacher->rfc} · {$teacher->name}";
        } else {
            $this->addError('rfc', match (true) {
                $teacher->trashed() => self::DELETED_RFC,
                ! $canAdscribe => self::TAKEN_RFC,
                default => self::INACTIVE_RFC,
            });
        }

        return $teacher;
    }

    /**
     * Olvida el departamento, el tipo, el correo o el estado del filtro que no están entre las opciones: los filtros se
     * recuerdan en la sesión, y uno que ya no existe dejaría la lista vacía sin verse en su select.
     *
     * @param  array{departments: list<array{id: string, name: string}>}  $options
     */
    private function forgetFiltersOutside(array $options): void
    {
        if ($this->departmentFilter !== '' && ! in_array($this->departmentFilter, array_column($options['departments'], 'id'), true)) {
            $this->departmentFilter = '';
        }

        if ($this->kindFilter !== '' && PositionKind::tryFrom($this->kindFilter) === null) {
            $this->kindFilter = '';
        }

        if (! in_array($this->emailFilter, ['', 'missing'], true)) {
            $this->emailFilter = '';
        }

        if (! in_array($this->status, ['', 'active', 'inactive'], true)) {
            $this->status = 'active';
        }
    }

    /**
     * Número y nombre para el toast, escapados: MaryUI lo pinta con x-html.
     */
    private function describe(Teacher $teacher): string
    {
        return e("{$teacher->rfc} · {$teacher->name}");
    }
};
