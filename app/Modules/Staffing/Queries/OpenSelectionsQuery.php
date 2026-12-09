<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\Selection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Las selecciones a las que vuelve el administrador en «Administración › Orden de selección» (SEL-30; pedido del usuario
 * del 8 de diciembre de 2026: «es poco intuitivo si ya tengo un orden publicado volver a clickear en crear borrador»).
 */
final class OpenSelectionsQuery
{
    /**
     * «Selecciones abiertas»: las que `$actor` maneja (`staffing.selection.manage` con su alcance de modalidad y
     * departamento, como SelectionPolicy::manage), en borrador, publicadas, en curso o en ronda extra, y las terminadas de
     * un periodo actual o futuro; sin las canceladas. Por periodo, departamento y modalidad.
     *
     * @return Collection<int, Selection>
     */
    public function for(Actor $actor): Collection
    {
        return $actor->constrain(Selection::query(), StaffingPermission::SelectionManage, [
            'modality' => 'staffing_selections.modality_id',
            'unit' => 'staffing_selections.department_id',
        ])
            ->where(fn (Builder $open) => $open
                ->whereIn('staffing_selections.status', [SelectionStatus::Draft->value, SelectionStatus::Published->value, SelectionStatus::Running->value, SelectionStatus::ExtraRound->value])
                ->orWhere(fn (Builder $finished) => $finished
                    ->where('staffing_selections.status', SelectionStatus::Finished->value)
                    ->whereHas('term', fn (Builder $terms) => $terms->where(fn (Builder $term) => $term->where('is_current', true)->orWhereDate('starts_on', '>', today())))))
            ->with('term:id,name,starts_on', 'modality:id,name', 'department:id,code,name')
            ->get()
            ->sortBy([fn (Selection $a, Selection $b): int => $b->term->starts_on <=> $a->term->starts_on, fn (Selection $a, Selection $b): int => $a->department->code <=> $b->department->code])
            ->values();
    }

    /**
     * La selección no cancelada de ese periodo, modalidad y departamento, o null: la que abre «Abrir selección» en lugar
     * de crear un borrador (la página la usa para la etiqueta del botón y para start()).
     */
    public function existing(string $termId, string $modalityId, string $departmentId): ?Selection
    {
        // Los ids llegan del navegador: uno que no es UUID no tiene selección (y PostgreSQL no lo compara con una llave).
        if (! Str::isUuid($termId) || ! Str::isUuid($modalityId) || ! Str::isUuid($departmentId)) {
            return null;
        }

        return Selection::query()
            ->where('term_id', $termId)
            ->where('modality_id', $modalityId)
            ->where('department_id', $departmentId)
            ->where('status', '!=', SelectionStatus::Cancelled->value)
            ->first();
    }
}
