<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Support\GroupFingerprint;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * VC-08: lo que cambió en la carga después de que se revisó un grupo o se validó la carga. Compara la huella que guardó la
 * marca o la validación (GroupFingerprint, columna `snapshot`) con la de hoy. Las marcas y validaciones anteriores a la huella
 * (`snapshot` nulo) se leen con la bitácora: las entradas que las Actions de sesiones, cupo y docente dejan sobre el grupo
 * (`performedOn`) con fecha posterior a la marca; sin entradas, no se marca nada. Las lecturas tienen un número fijo de
 * consultas sin importar cuántos grupos haya. Los grupos que se reciben son los no cancelados a la vista, con sus
 * sesiones, salones, docente y materia cargados.
 */
final class LoadChangesQuery
{
    /** Cuántas entradas de bitácora (las más recientes) se citan por grupo cuando no hay huella. */
    private const int LOGGED_DETAILS = 2;

    /**
     * La categoría de cada evento de bitácora sobre un grupo. La coordinadora solo cuenta `group`, `schedule` y `capacity`
     * (VC-08, confirmado el 17 de diciembre de 2026); lo que no está aquí no cuenta para ella.
     *
     * @var array<string, string>
     */
    private const array EVENT_CATEGORY = [
        'sessions_replaced' => 'schedule', 'session_placed' => 'schedule', 'session_updated' => 'schedule', 'session_removed' => 'schedule',
        'capacity_updated' => 'capacity', 'quotas_updated' => 'capacity',
        'session_room_assigned' => 'room', 'room_dropped_no_loans' => 'room',
        'teacher_assigned' => 'teacher', 'teacher_unassigned' => 'teacher',
        'cancelled' => 'group', 'created' => 'group',
    ];

    private const array CAREER_CATEGORIES = ['group', 'schedule', 'capacity'];

    /**
     * Los grupos revisados que cambiaron desde su marca, con el detalle de cada uno.
     *
     * @param  Collection<int|string, LoadGroupReview>  $reviews
     * @param  Collection<int|string, Group>  $groups
     * @return array<string, list<string>>
     */
    public function sinceReviews(Collection $reviews, Collection $groups): array
    {
        $groups = collect($groups->all())->keyBy(fn (Group $group): string => (string) $group->getKey());
        $changes = [];
        $legacy = [];

        foreach ($reviews as $review) {
            $group = $groups->get((string) $review->group_id);

            if ($group === null) {
                continue;
            }

            if (is_array($review->snapshot)) {
                $diff = GroupFingerprint::diff($review->snapshot, GroupFingerprint::of($group));

                if ($diff !== []) {
                    $changes[(string) $group->getKey()] = $diff;
                }

                continue;
            }

            $legacy[(string) $group->getKey()] = $review->reviewed_at;
        }

        return $changes + $this->logged($legacy);
    }

    /**
     * Lo que cambió desde la validación: grupos con cambios (con su detalle), grupos nuevos, grupos cancelados y grupos que salieron de la carga sin cancelarse —reasignados a otra carrera o departamento— (con su texto).
     *
     * @param  Collection<int|string, Group>  $groups  los grupos no cancelados que hoy cuenta la validación
     * @return array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>, removed: list<string>, removed_text: array<string, string>}
     */
    public function sinceValidation(LoadValidation $validation, Collection $groups): array
    {
        $groups = collect($groups->all())->keyBy(fn (Group $group): string => (string) $group->getKey());
        $snapshot = $validation->snapshot['groups'] ?? null;

        $career = $validation->scope === LoadValidationScope::Career;

        return is_array($snapshot) ? $this->againstSnapshot($snapshot, $groups, $career) : $this->againstLog($validation, $groups, $career);
    }

    /**
     * @param  array<string, array<string, mixed>>  $before
     * @param  Collection<string, Group>  $groups
     * @return array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>, removed: list<string>, removed_text: array<string, string>}
     */
    private function againstSnapshot(array $before, Collection $groups, bool $career): array
    {
        $changed = [];
        $added = [];

        foreach ($groups as $id => $group) {
            if (! isset($before[$id])) {
                $added[] = (string) $id;

                continue;
            }

            $diff = GroupFingerprint::diff($before[$id], GroupFingerprint::of($group), $career);

            if ($diff !== []) {
                $changed[(string) $id] = $diff;
            }
        }

        $gone = array_values(array_diff(array_keys($before), $groups->keys()->all()));
        $canceled = $gone === [] ? [] : Group::query()->whereIn('groups.id', $gone)->where('groups.status', GroupStatus::Cancelled->value)->pluck('groups.id')->map(fn ($id): string => (string) $id)->all();
        $removed = array_values(array_diff($gone, $canceled));

        return [
            'changed' => $changed,
            'added' => $added,
            'canceled' => $canceled,
            'canceled_text' => array_combine($canceled, array_map(fn (string $id): string => 'Se canceló el grupo '.($before[$id]['letter'] ?? ''), $canceled)) ?: [],
            'removed' => $removed,
            'removed_text' => array_combine($removed, array_map(fn (string $id): string => 'Salió de tu carga el grupo '.($before[$id]['letter'] ?? ''), $removed)) ?: [],
        ];
    }

    /**
     * Sin huella: grupos creados después = nuevos; con entradas de bitácora después = cambiaron; cancelados después del mismo periodo, modalidad y departamento o carrera: existían al validar (`created_at` no es
     * posterior) y su evento `cancelled` en la bitácora es posterior. Uno creado y cancelado después no cuenta, ni como nuevo
     * ni como cancelado; uno cancelado desde antes tampoco, aunque algo le mueva `updated_at`.
     *
     * @param  Collection<string, Group>  $groups
     * @return array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>, removed: list<string>, removed_text: array<string, string>}
     */
    private function againstLog(LoadValidation $validation, Collection $groups, bool $career): array
    {
        $since = $validation->validated_at;
        $added = $groups->filter(fn (Group $group): bool => $group->created_at !== null && $group->created_at->greaterThan($since))->keys()->map(fn ($id): string => (string) $id)->all();
        $existing = $groups->except($added)->map(fn (): CarbonInterface => $since)->all();

        $cancelledSince = Activity::query()
            ->where('subject_type', (new Group)->getMorphClass())
            ->where('event', 'cancelled')
            ->where('created_at', '>', $since)
            ->pluck('subject_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        $canceled = $cancelledSince === [] ? collect() : Group::query()
            ->whereIn('groups.id', $cancelledSince)
            ->where('groups.created_at', '<=', $since)
            ->where('groups.term_id', $validation->term_id)
            ->where('groups.modality_id', $validation->modality_id)
            ->where('groups.status', GroupStatus::Cancelled->value)
            ->when(
                $validation->scope === LoadValidationScope::Career,
                fn ($query) => $query->where('groups.owner_career_id', $validation->career_id),
                fn ($query) => $query->taughtBy((string) $validation->department_id),
            )
            ->get(['groups.id', 'groups.code']);

        return [
            'changed' => $this->logged($existing, $career),
            'added' => $added,
            'canceled' => $canceled->map(fn (Group $group): string => (string) $group->getKey())->all(),
            'canceled_text' => $canceled->mapWithKeys(fn (Group $group): array => [(string) $group->getKey() => "Se canceló el grupo {$group->code}"])->all(),
            'removed' => [],
            'removed_text' => [],
        ];
    }

    /**
     * Las entradas de bitácora sobre cada grupo con fecha posterior a la que se le da, con su descripción.
     *
     * Con `$career` solo las de categoría grupo, horario o cupo. Se citan las más recientes y «y N cambios más».
     *
     * @param  array<string, CarbonInterface>  $since  id del grupo => desde cuándo
     * @return array<string, list<string>>
     */
    private function logged(array $since, bool $career = false): array
    {
        if ($since === []) {
            return [];
        }

        $entries = Activity::query()
            ->where('subject_type', (new Group)->getMorphClass())
            ->whereIn('subject_id', array_keys($since))
            ->where('created_at', '>', min($since))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['subject_id', 'description', 'event', 'created_at']);

        $all = [];

        foreach ($entries as $entry) {
            $id = (string) $entry->subject_id;
            $category = self::EVENT_CATEGORY[(string) $entry->event] ?? null;

            if (! isset($since[$id]) || ! $entry->created_at->greaterThan($since[$id]) || ($career && ! in_array($category, self::CAREER_CATEGORIES, true))) {
                continue;
            }

            $all[$id] = array_values(array_unique([...($all[$id] ?? []), (string) $entry->description]));
        }

        $details = [];

        foreach ($all as $id => $descriptions) {
            $recent = array_reverse(array_slice($descriptions, -self::LOGGED_DETAILS));
            $more = count($descriptions) - count($recent);
            $details[$id] = $more > 0 ? [...$recent, "y {$more} ".($more === 1 ? 'cambio más' : 'cambios más')] : $recent;
        }

        return $details;
    }
}
