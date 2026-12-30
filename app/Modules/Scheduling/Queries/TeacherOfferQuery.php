<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Queries\OfferClassesQuery;
use App\Modules\Core\Models\Term;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupOfferEdit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Las clases de un docente en un periodo con oferta del SII (tarea 1.234, OF-03): las del SII, y en lugar de las que alguien
 * editó en Nexus después, el grupo de Nexus. La edición vale mientras el SII no cambie esa clase. Solo lee.
 */
final class TeacherOfferQuery
{
    public function __construct(private readonly OfferClassesQuery $offer) {}

    /**
     * Cada clase con lo que la describe: `group` si vale la edición de Nexus, y `class`, la del SII (de ahí salen los
     * inscritos; nula si el SII no la tiene). Null si el periodo no tiene oferta.
     *
     * @return list<array{class: ?OfferGroup, group: ?Group}>|null
     */
    public function forTeacher(Teacher $teacher, Term $term): ?array
    {
        if (! $this->offer->exists($term->id)) {
            return null;
        }

        $rfc = trim((string) $teacher->rfc);
        $classes = $rfc === '' ? OfferGroup::query()->newModelInstance()->newCollection() : $this->offer->ofTeacher($term->id, $rfc);

        $edits = GroupOfferEdit::query()
            ->whereHas('group', fn (Builder $group) => $group->where('term_id', $term->id))
            ->where(fn (Builder $query) => $query
                ->whereIn('offer_group_id', $classes->modelKeys())
                ->orWhereHas('group', fn (Builder $group) => $group->where('teacher_id', $teacher->id)))
            ->with([
                'offerGroup.sessions', 'group.subject:id,code,name,theory_hours,practice_hours,counts_teacher_hours', 'group.campus:id,code,name',
                'group.department:id,name', 'group.sessions' => fn ($sessions) => $sessions->with('room:id,code'),
            ])
            ->get()
            ->filter($this->stands(...));

        $replaced = $classes->merge($this->offer->byIds($edits->pluck('offer_group_id')->filter()->diff($classes->modelKeys())->values()->all()))->keyBy('id');
        $entries = $classes
            ->except($edits->pluck('offer_group_id')->filter()->all())
            ->map(fn (OfferGroup $class): array => ['class' => $class, 'group' => null])
            ->values()
            ->all();

        foreach ($edits as $edit) {
            if ($edit->group->teacher_id === $teacher->id && $edit->group->status !== GroupStatus::Cancelled) {
                $entries[] = ['class' => $replaced->get($edit->offer_group_id), 'group' => $edit->group];
            }
        }

        return $entries;
    }

    /**
     * Si la edición sigue siendo lo último que cambió: la clase del SII está como cuando se editó, o el SII todavía no la tiene.
     */
    private function stands(GroupOfferEdit $edit): bool
    {
        return $edit->offerGroup === null
            ? $this->offer->current($edit->group->term_id, $edit->group->subject_id, $edit->group->code, null) === null
            : OfferClassesQuery::state($edit->offerGroup) === $edit->offer_state;
    }
}
