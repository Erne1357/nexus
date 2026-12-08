<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\StaffUnitMembershipFactory;
use App\Modules\Core\Enums\MembershipSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Adscripción del personal a una unidad del organigrama (CO-13): `user` trabaja en `orgUnit`. Sale del SII o del admin
 * (`source`). Es catálogo: quitarla la desactiva, nunca se borra. La escriben AddStaffUnitMembership,
 * RemoveStaffUnitMembership y FillStaffUnitMemberships (Imports).
 */
#[Fillable(['user_id', 'org_unit_id', 'source', 'is_active'])]
#[UseFactory(StaffUnitMembershipFactory::class)]
class StaffUnitMembership extends Model
{
    /** @use HasFactory<StaffUnitMembershipFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => MembershipSource::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<OrgUnit, $this>
     */
    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
