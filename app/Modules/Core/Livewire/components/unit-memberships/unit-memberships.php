<?php

use App\Modules\Core\Actions\AddStaffUnitMembership;
use App\Modules\Core\Actions\RemoveStaffUnitMembership;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Queries\PeopleQuery;
use App\Modules\Core\Queries\StaffUnitMembershipQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * «Unidad de adscripción» en la ficha de «Personas y puestos» (CO-13): las unidades en que trabaja la persona, con su
 * origen (del SII o a mano). El admin agrega una (AddStaffUnitMembership) y quita otra con un x-modal
 * (RemoveStaffUnitMembership, que la desactiva). El directivo la ve de solo lectura. De esta lista sale a quién puede
 * nombrar la jefa de cada unidad en su pantalla «Personal» (CO-02). Autoriza al pintar y en cada método
 * (StaffUnitMembershipPolicy).
 */
new class extends Component
{
    use Toast;

    /** La persona de la ficha. El navegador no la puede cambiar. */
    #[Locked]
    public string $personId = '';

    /** La unidad elegida para agregar. */
    public string $unitId = '';

    public bool $showRemove = false;

    /** La adscripción que se está quitando. El navegador no la puede cambiar. */
    #[Locked]
    public ?string $removingId = null;

    public function mount(string $personId): void
    {
        $this->authorize('viewAny', StaffUnitMembership::class);

        $this->personId = $personId;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(PeopleQuery $people, StaffUnitMembershipQuery $memberships): array
    {
        $this->authorize('viewAny', StaffUnitMembership::class);

        $person = $people->findOrFail($this->personId);
        $mayManage = Gate::allows('manage', StaffUnitMembership::class);

        return [
            'memberships' => $memberships->of($person),
            'mayManage' => $mayManage,
            'unitOptions' => $mayManage ? $memberships->unitOptions($person) : [],
            'removing' => $this->showRemove && $this->removingId !== null ? $memberships->membershipOf($person, $this->removingId) : null,
        ];
    }

    public function updated(string $property): void
    {
        $this->authorize('viewAny', StaffUnitMembership::class);

        if ($property === 'showRemove' && ! $this->showRemove) {
            $this->reset('removingId');
        }
    }

    public function add(AddStaffUnitMembership $addMembership, PeopleQuery $people, StaffUnitMembershipQuery $memberships): void
    {
        $this->authorize('manage', StaffUnitMembership::class);

        if ($this->unitId === '') {
            $this->addError('unitId', 'Elige la unidad.');

            return;
        }

        $person = $people->findOrFail($this->personId);
        $unit = $memberships->unitOrFail($this->unitId);

        $addMembership->handle($person, $unit);

        $this->success('Adscripción agregada', e("{$person->name} · {$unit->name}"));
        $this->reset('unitId');
        $this->resetValidation();
    }

    public function confirmRemove(string $id, PeopleQuery $people, StaffUnitMembershipQuery $memberships): void
    {
        $this->authorize('manage', StaffUnitMembership::class);

        $this->removingId = $memberships->membershipOf($people->findOrFail($this->personId), $id)->id;
        $this->showRemove = true;
    }

    public function remove(RemoveStaffUnitMembership $removeMembership, PeopleQuery $people, StaffUnitMembershipQuery $memberships): void
    {
        $this->authorize('manage', StaffUnitMembership::class);

        if ($this->removingId === null) {
            return;
        }

        $membership = $memberships->membershipOf($people->findOrFail($this->personId), $this->removingId);
        $removeMembership->handle($membership);

        $this->success('Adscripción quitada', e($membership->orgUnit->name));
        $this->reset('showRemove', 'removingId');
    }
};
