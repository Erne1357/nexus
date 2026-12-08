<?php

namespace App\Modules\Communication\Queries;

use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\PeopleQuery;
use App\Modules\Core\Queries\StaffUnitMembershipQuery;
use App\Modules\Core\Queries\TextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Lecturas de «Personal» (CO-02): la unidad de Comunicación y Difusión, sus nombramientos de «Personal de área» vigentes
 * o por empezar y las personas que se pueden nombrar. Del personal es quien tiene la cuenta activa y no es solo alumno
 * (PeopleQuery::staffOnly(), la regla de la lista de «Personas y puestos», AC-15); para nombrar, además, adscrito a la
 * unidad o a sus oficinas (CO-13). Así un alumno o alguien de otra unidad no sale en la lista ni se elige con su id.
 */
final class UnitStaffQuery
{
    public function __construct(
        private readonly OrgTree $tree,
        private readonly StaffUnitMembershipQuery $memberships,
    ) {}

    /**
     * El puesto que maneja la pantalla: «Personal de área» (CO-02). Ningún otro se nombra ni se termina ahí.
     */
    public function role(): Role
    {
        return Role::Personal;
    }

    /**
     * El nombre del puesto sobre la unidad: «Personal del Departamento de Comunicación y Difusión» (Role::titleOn()).
     */
    public function title(OrgUnit $unit): string
    {
        return $this->role()->titleOn([['kind' => $unit->kind, 'code' => $unit->code, 'name' => $unit->name]]);
    }

    /**
     * La unidad de Comunicación y Difusión (OrgTree::COMMUNICATION).
     *
     * @throws ModelNotFoundException<OrgUnit> si no existe
     */
    public function unit(): OrgUnit
    {
        $id = $this->tree->idOf(OrgTree::COMMUNICATION);

        return OrgUnit::query()->whereKey($id)->firstOrFail();
    }

    /**
     * Los nombramientos de «Personal de área» de la unidad vigentes o por empezar, con su persona, por nombre.
     *
     * @return Collection<int, RoleAssignment>
     */
    public function appointments(OrgUnit $unit): Collection
    {
        return $this->ofUnit($unit)
            ->with('user:id,name,username')
            ->get()
            ->sortBy(fn (RoleAssignment $assignment): string => mb_strtolower($assignment->user->name).'|'.$assignment->valid_from->toDateString())
            ->values();
    }

    /**
     * Un nombramiento de «Personal de área» de la unidad, vigente o por empezar; con un id de otro puesto o de otra unidad,
     * no existe.
     *
     * @throws ModelNotFoundException<RoleAssignment>
     */
    public function assignmentOf(OrgUnit $unit, string $id): RoleAssignment
    {
        return KeyLookup::findOrFail($this->ofUnit($unit)->with('user'), $id);
    }

    /**
     * CO-02 y CO-13: las personas del personal adscritas a la unidad o a sus oficinas (StaffUnitMembershipQuery), por
     * nombre, filtradas por nombre o usuario si hay `$term`. Cada una con `appointed` (ya tiene un nombramiento de
     * «Personal de área» vigente o por empezar en la unidad: sale deshabilitada) y `office` (el nombre de su unidad de
     * adscripción si no es la unidad misma, o null). Son pocas: se listan sin teclear.
     *
     * @return list<array{user: User, appointed: bool, office: ?string}>
     */
    public function candidates(OrgUnit $unit, string $term = ''): array
    {
        $people = $this->adscribed($unit)
            ->when(trim($term) !== '', fn (Builder $query) => TextSearch::apply($query, ['name', 'username'], $term))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'username']);

        $ids = $people->modelKeys();
        $appointed = $this->ofUnit($unit)->whereIn('user_id', $ids)->pluck('user_id')->all();
        $units = $this->memberships->unitsWithin($unit, $ids);

        return $people->map(fn (User $user): array => [
            'user' => $user,
            'appointed' => in_array($user->id, $appointed, true),
            'office' => ($units[$user->id]['id'] ?? $unit->getKey()) === $unit->getKey() ? null : $units[$user->id]['name'],
        ])->all();
    }

    /**
     * Cuántas personas del personal están adscritas a la unidad o a sus oficinas (CO-13).
     */
    public function adscribedCount(OrgUnit $unit): int
    {
        return $this->adscribed($unit)->count();
    }

    /**
     * La persona del personal adscrita a la unidad o a sus oficinas con ese id (CO-02, CO-13); un alumno, una cuenta dada
     * de baja, alguien de otra unidad o un id que no es uuid no existe.
     *
     * @throws ModelNotFoundException<User>
     */
    public function findStaffOrFail(OrgUnit $unit, string $id): User
    {
        return KeyLookup::findOrFail($this->adscribed($unit), $id);
    }

    /**
     * Las cuentas del personal (activas y que no son solo de alumno), para que otras pantallas de Communication las
     * busquen con la misma regla.
     *
     * @return Builder<User>
     */
    public function staffAccounts(): Builder
    {
        return $this->staff();
    }

    /**
     * @return Builder<RoleAssignment>
     */
    private function ofUnit(OrgUnit $unit): Builder
    {
        return RoleAssignment::query()
            ->notEnded()
            ->where('role', $this->role())
            ->where('org_unit_id', $unit->getKey());
    }

    /**
     * @return Builder<User>
     */
    private function adscribed(OrgUnit $unit): Builder
    {
        return $this->memberships->adscribedTo($this->staff(), $unit);
    }

    /**
     * @return Builder<User>
     */
    private function staff(): Builder
    {
        return PeopleQuery::staffOnly(User::query()->where('is_active', true));
    }
}
