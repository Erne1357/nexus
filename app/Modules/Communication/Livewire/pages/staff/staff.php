<?php

use App\Modules\Communication\Queries\UnitStaffQuery;
use App\Modules\Core\Actions\AppointRole;
use App\Modules\Core\Actions\EndRoleAssignment;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\UnitTabs;
use App\Modules\Core\Enums\AssignmentEnding;
use App\Modules\Core\Livewire\Concerns\EditsAssignmentTabs;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Rules\UnitTabRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * «Personal» de Comunicación y Difusión (CO-02, `/comunicacion/personal`): la jefa ve a su personal de área (los
 * nombramientos de «Personal de área» vigentes o por empezar sobre su unidad), nombra a una persona del personal en ese
 * puesto («Nombrar», en un x-drawer: la elige de la lista de su personal adscrito a la unidad o a sus oficinas, CO-13,
 * que se filtra por nombre o usuario; quien ya es personal de área sale deshabilitado) y termina un nombramiento
 * («Terminar…», en un x-modal). La jefa no da de alta cuentas ni cambia adscripciones: eso es del admin.
 *
 * Pestañas (CO-14): cada renglón muestra las pestañas de la persona en chips («Sin pestañas» si no tiene) y «Editar
 * pestañas» abre un x-drawer con las casillas (EditsAssignmentTabs). «Nombrar» pide al menos una pestaña, sin ninguna
 * marcada de inicio. Solo se dan las que quien nombra tiene sobre la unidad y el puesto concede (UnitTabRules); «Personal»
 * nunca. El puesto y la unidad no llegan del navegador: siempre `personal` sobre la unidad COMUNICACION.
 *
 * Escriben AppointRole y EndRoleAssignment, que hacen cumplir RoleAssignmentRules. Autoriza en mount() y en cada
 * método con RoleAssignmentPolicy::appointUnitStaff sobre la unidad (`core.unit_staff.appoint`): la jefa de esa unidad
 * y el admin; nadie más, ni el personal de área. «Personas y puestos» y el Organigrama siguen siendo solo del admin.
 */
new #[Title('Personal')] class extends Component
{
    use EditsAssignmentTabs;
    use Toast;

    /** `showAppoint` no puede ser #[Locked]: el x-drawer lo cierra desde el navegador. */
    public bool $showAppoint = false;

    /** Filtro de la lista de personas por nombre o usuario. */
    public string $findPerson = '';

    /** La persona elegida; solo la cambia choosePerson(). */
    #[Locked]
    public ?string $personId = null;

    /** @var list<string> las pestañas marcadas al nombrar (CO-14): ninguna de inicio */
    public array $tabs = [];

    public string $from = '';

    public string $to = '';

    public bool $showEnd = false;

    /** El nombramiento que se está terminando. El navegador no lo puede cambiar. */
    #[Locked]
    public ?string $endingId = null;

    public string $lastDay = '';

    public function mount(UnitStaffQuery $query): void
    {
        $this->authorizeOn($query);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(UnitStaffQuery $query, UnitTabs $unitTabs, UnitTabRules $rules): array
    {
        $unit = $this->authorizeOn($query);

        $appointments = $query->appointments($unit);

        return [
            'unit' => $unit,
            'title' => $query->title($unit),
            'appointments' => $appointments,
            'current' => $appointments->filter(fn (RoleAssignment $assignment): bool => ! $assignment->valid_from->isFuture())->count(),
            'given' => $appointments->mapWithKeys(fn (RoleAssignment $assignment): array => [$assignment->id => $unitTabs->given($unit->code, $assignment->permission_limit)])->all(),
            'tabOptions' => $this->showAppoint ? $rules->options(app(Actor::class), $unit) : [],
            'tabsDrawer' => $this->tabsDrawer(),
            'candidates' => $this->showAppoint ? $query->candidates($unit, $this->findPerson) : [],
            'adscribed' => $this->showAppoint ? $query->adscribedCount($unit) : 0,
            'ending' => $this->showEnd && $this->endingId !== null ? $query->assignmentOf($unit, $this->endingId) : null,
        ];
    }

    /**
     * Cerrar el drawer o el modal con la X, el velo o Esc olvida lo que tenía.
     */
    public function updated(string $property, UnitStaffQuery $query): void
    {
        $this->authorizeOn($query);

        if ($property === 'showAppoint' && ! $this->showAppoint) {
            $this->forgetAppoint();
        } elseif ($property === 'showEnd' && ! $this->showEnd) {
            $this->forgetEnd();
        } elseif ($property === 'showTabs' && ! $this->showTabs) {
            $this->forgetTabs();
        }
    }

    public function openAppoint(UnitStaffQuery $query): void
    {
        $this->authorizeOn($query);

        $this->resetValidation();
        $this->reset('findPerson', 'personId', 'to', 'tabs');
        $this->from = today()->toDateString();
        $this->showAppoint = true;
    }

    public function closeAppoint(UnitStaffQuery $query): void
    {
        $this->authorizeOn($query);

        $this->forgetAppoint();
    }

    public function choosePerson(string $id, UnitStaffQuery $query): void
    {
        $unit = $this->authorizeOn($query);

        $this->personId = $query->findStaffOrFail($unit, $id)->id;
        $this->resetValidation('personId');
    }

    public function clearPerson(UnitStaffQuery $query): void
    {
        $this->authorizeOn($query);

        $this->personId = null;
    }

    public function appoint(AppointRole $appointRole, UnitStaffQuery $query, UnitTabRules $rules): void
    {
        $unit = $this->authorizeOn($query);

        $this->validate([
            'from' => ['required', 'date'],
            'to' => ['nullable', 'date'],
        ], [
            'from.required' => 'Escribe desde cuándo.',
            'from.date' => 'La fecha de inicio no es válida.',
            'to.date' => 'La fecha de fin no es válida.',
        ]);

        if ($this->personId === null) {
            $this->addError('personId', 'Elige a la persona.');

            return;
        }

        $person = $query->findStaffOrFail($unit, $this->personId);
        $tabKeys = array_values(array_filter($this->tabs, is_string(...)));

        // CO-14: «Nombrar» pide al menos una pestaña (supuesto por confirmar), y solo de las que quien nombra puede dar.
        if ($tabKeys === []) {
            $this->addError('tabs', 'Elige al menos una pestaña.');

            return;
        }

        $limit = $rules->limitFor(app(Actor::class), $unit, [], $tabKeys);

        try {
            $appointRole->handle($person, $query->role(), null, $unit, null, CarbonImmutable::parse($this->from), $this->to === '' ? null : CarbonImmutable::parse($this->to), permissionLimit: $limit);
        } catch (ValidationException $exception) {
            // La fecha de fin va bajo «Hasta»; todo lo demás que diga AppointRole (la persona, el puesto, la unidad o lo que
            // agregue después), bajo la persona, para que ningún error se quede sin mostrar.
            $errors = $exception->errors();
            $toPerson = array_merge(...array_values(array_diff_key($errors, ['to' => true])));

            if ($toPerson === [] && ! isset($errors['to'])) {
                $toPerson = [$exception->getMessage()];
            }

            throw ValidationException::withMessages(array_filter([
                'personId' => $toPerson === [] ? null : $toPerson,
                'to' => $errors['to'] ?? null,
            ]));
        }

        $this->success('Nombramiento creado', e("{$person->name} · ".$query->title($unit)));
        $this->forgetAppoint();
    }

    /**
     * Abre «Terminar…» con hoy como último día.
     */
    public function confirmEnd(string $id, UnitStaffQuery $query): void
    {
        $unit = $this->authorizeOn($query);

        $this->resetValidation();
        $this->endingId = $query->assignmentOf($unit, $id)->id;
        $this->lastDay = today()->toDateString();
        $this->showEnd = true;
    }

    public function cancelEnd(UnitStaffQuery $query): void
    {
        $this->authorizeOn($query);

        $this->forgetEnd();
    }

    public function end(EndRoleAssignment $endRoleAssignment, UnitStaffQuery $query): void
    {
        $unit = $this->authorizeOn($query);

        if ($this->endingId === null) {
            return;
        }

        $assignment = $query->assignmentOf($unit, $this->endingId);

        $this->validate(['lastDay' => ['required', 'date']], [
            'lastDay.required' => 'Escribe el último día.',
            'lastDay.date' => 'El último día no es válido.',
        ]);

        $day = CarbonImmutable::parse($this->lastDay);

        try {
            $ending = $endRoleAssignment->handle($assignment, $day);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['lastDay' => $exception->errors()['lastDay'] ?? $exception->errors()['assignment'] ?? [$exception->getMessage()]]);
        }

        $name = $assignment->user->name;

        match ($ending) {
            AssignmentEnding::Ended => $this->success('Nombramiento terminado', e("{$name} · último día: ".$day->format('d/m/Y'))),
            AssignmentEnding::Removed => $this->success('Nombramiento quitado', e("{$name} · ".($assignment->valid_from->isToday() ? 'empezaba hoy.' : 'todavía no empezaba.'))),
            AssignmentEnding::Unchanged => $this->info('Sin cambios', e("{$name} ya termina el ".$assignment->valid_to->format('d/m/Y').'.')),
        };

        $this->forgetEnd();
    }

    private function forgetAppoint(): void
    {
        $this->resetValidation();
        $this->reset('showAppoint', 'findPerson', 'personId', 'from', 'to', 'tabs');
    }

    private function forgetEnd(): void
    {
        $this->resetValidation();
        $this->reset('showEnd', 'endingId', 'lastDay');
    }

    /**
     * CO-14: el nombramiento de personal de área de la unidad cuyas pestañas se editan (EditsAssignmentTabs).
     */
    protected function tabsAssignment(string $id): RoleAssignment
    {
        $query = app(UnitStaffQuery::class);

        return $query->assignmentOf($this->authorizeOn($query), $id);
    }

    /**
     * CO-02: la unidad de Comunicación y Difusión, si quien mira nombra a su personal de área; 403 si no.
     */
    private function authorizeOn(UnitStaffQuery $query): OrgUnit
    {
        $unit = $query->unit();

        $this->authorize('appointUnitStaff', [RoleAssignment::class, $unit]);

        return $unit;
    }
};
