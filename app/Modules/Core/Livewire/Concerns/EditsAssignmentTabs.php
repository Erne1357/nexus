<?php

namespace App\Modules\Core\Livewire\Concerns;

use App\Modules\Core\Actions\SetAssignmentPermissions;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\UnitTab;
use App\Modules\Core\Authorization\UnitTabs;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Rules\UnitTabRules;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * «Editar pestañas» de un nombramiento de personal de área (CO-14), en un x-drawer con una casilla por pestaña de su
 * unidad: la usan «Personal» de Comunicación y Difusión (la jefa) y la ficha de «Personas y puestos» (el admin). Las
 * casillas que quien edita no puede dar ni quitar salen deshabilitadas con su motivo (UnitTabRules) y la de «Personal»,
 * siempre deshabilitada. Guarda con SetAssignmentPermissions. El componente dice qué nombramiento se puede editar y
 * autoriza en tabsAssignment(), que también llaman openTabs() y saveTabs().
 */
trait EditsAssignmentTabs
{
    /** `showTabs` no puede ser #[Locked]: el x-drawer lo cierra desde el navegador. */
    public bool $showTabs = false;

    /** El nombramiento cuyas pestañas se editan. El navegador no lo puede cambiar. */
    #[Locked]
    public ?string $tabsAssignmentId = null;

    /** @var list<string> las claves de las pestañas marcadas */
    public array $editTabs = [];

    /**
     * El nombramiento de personal de área que esta pantalla deja editar, después de autorizar; 404 si no es uno de ellos.
     */
    abstract protected function tabsAssignment(string $id): RoleAssignment;

    public function openTabs(string $id, UnitTabs $tabs): void
    {
        $assignment = $this->tabsAssignment($id);
        $unit = OrgUnit::withTrashed()->findOrFail($assignment->org_unit_id);

        $this->resetValidation();
        $this->tabsAssignmentId = $assignment->id;
        $this->editTabs = array_map(fn (UnitTab $tab): string => $tab->key, $tabs->given($unit->code, $assignment->permission_limit));
        $this->showTabs = true;
    }

    public function closeTabs(): void
    {
        if ($this->tabsAssignmentId !== null) {
            $this->tabsAssignment($this->tabsAssignmentId);
        }

        $this->forgetTabs();
    }

    public function saveTabs(SetAssignmentPermissions $setPermissions): void
    {
        if ($this->tabsAssignmentId === null) {
            return;
        }

        $assignment = $this->tabsAssignment($this->tabsAssignmentId);
        $keys = array_values(array_filter($this->editTabs, is_string(...)));

        try {
            $changed = $setPermissions->handle($assignment, $keys, app(Actor::class));
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['editTabs' => $exception->errors()['tabs'] ?? [$exception->getMessage()]]);
        }

        $name = $assignment->user->name;
        $changed ? $this->success('Pestañas guardadas', e($name)) : $this->info('Sin cambios', e("{$name} ya tenía esas pestañas."));

        $this->forgetTabs();
    }

    /**
     * Lo que pinta el cajón: el nombramiento y sus casillas, o null si está cerrado.
     *
     * @return array{assignment: RoleAssignment, options: list<array{tab: UnitTab, reason: ?string}>}|null
     */
    protected function tabsDrawer(): ?array
    {
        if (! $this->showTabs || $this->tabsAssignmentId === null) {
            return null;
        }

        $assignment = $this->tabsAssignment($this->tabsAssignmentId);
        $unit = OrgUnit::withTrashed()->findOrFail($assignment->org_unit_id);

        return ['assignment' => $assignment, 'options' => app(UnitTabRules::class)->options(app(Actor::class), $unit)];
    }

    protected function forgetTabs(): void
    {
        $this->resetValidation('editTabs');
        $this->reset('showTabs', 'tabsAssignmentId', 'editTabs');
    }
}
