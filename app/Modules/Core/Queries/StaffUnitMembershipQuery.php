<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Lecturas de la adscripción del personal (CO-13): las unidades de una persona, las que se le pueden agregar y quién
 * está adscrito a una unidad o a sus oficinas (OrgTree), para «Personal» (CO-02).
 */
final class StaffUnitMembershipQuery
{
    public function __construct(private readonly OrgTree $tree) {}

    /**
     * Sus adscripciones activas, con su unidad, por nombre de la unidad.
     *
     * @return Collection<int, StaffUnitMembership>
     */
    public function of(User $user): Collection
    {
        return StaffUnitMembership::query()
            ->active()
            ->where('user_id', $user->getKey())
            ->with('orgUnit:id,name,code,is_active')
            ->get()
            ->sortBy(fn (StaffUnitMembership $membership): string => mb_strtolower($membership->orgUnit->name))
            ->values();
    }

    /**
     * Una adscripción activa de la persona; con el id de otra persona, no existe.
     *
     * @throws ModelNotFoundException<StaffUnitMembership>
     */
    public function membershipOf(User $user, string $id): StaffUnitMembership
    {
        return KeyLookup::findOrFail(StaffUnitMembership::query()->active()->where('user_id', $user->getKey()), $id);
    }

    /**
     * Las unidades activas a las que todavía no está adscrita, por nombre, para el selector.
     *
     * @return list<array{id: string, name: string}>
     */
    public function unitOptions(User $user): array
    {
        $taken = StaffUnitMembership::query()->active()->where('user_id', $user->getKey())->pluck('org_unit_id')->all();

        return OrgUnit::query()
            ->where('is_active', true)
            ->whereNotIn('id', $taken)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (OrgUnit $unit): array => ['id' => $unit->id, 'name' => $unit->name])
            ->all();
    }

    /**
     * Una unidad activa que se le puede agregar.
     *
     * @throws ModelNotFoundException<OrgUnit>
     */
    public function unitOrFail(string $id): OrgUnit
    {
        return KeyLookup::findOrFail(OrgUnit::query()->where('is_active', true), $id);
    }

    /**
     * Filtra `$users` a quien tiene una adscripción activa en la unidad o en una de sus descendientes (CO-13).
     *
     * @template TQuery of Builder<User>
     *
     * @param  TQuery  $users
     * @return TQuery
     */
    public function adscribedTo(Builder $users, OrgUnit $unit): Builder
    {
        $units = $this->tree->descendantsOrSelf($unit->getKey());

        return $users->whereIn('id', StaffUnitMembership::query()->active()->whereIn('org_unit_id', $units)->select('user_id'));
    }

    /**
     * El nombre de la unidad de adscripción de cada persona en `$unit` o sus oficinas, por id de persona; si tiene varias,
     * la primera por nombre. Para decir en «Nombrar» de qué oficina es quien no está en la unidad misma.
     *
     * @param  list<string>  $userIds
     * @return array<string, array{id: string, name: string}>
     */
    public function unitsWithin(OrgUnit $unit, array $userIds): array
    {
        $units = $this->tree->descendantsOrSelf($unit->getKey());

        return StaffUnitMembership::query()
            ->active()
            ->whereIn('org_unit_id', $units)
            ->whereIn('user_id', $userIds)
            ->with('orgUnit:id,name')
            ->get()
            ->sortBy(fn (StaffUnitMembership $membership): string => ($membership->org_unit_id === $unit->getKey() ? '0' : '1').mb_strtolower($membership->orgUnit->name))
            ->unique('user_id')
            ->mapWithKeys(fn (StaffUnitMembership $membership): array => [$membership->user_id => ['id' => $membership->org_unit_id, 'name' => $membership->orgUnit->name]])
            ->all();
    }
}
