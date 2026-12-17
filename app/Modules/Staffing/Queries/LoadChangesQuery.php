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
    /** Cuántas entradas de bitácora se citan por grupo cuando no hay huella. */
    private const int LOGGED_DETAILS = 4;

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
     * Lo que cambió desde la validación: grupos con cambios (con su detalle), grupos nuevos y grupos cancelados (con su texto).
     *
     * @param  Collection<int|string, Group>  $groups  los grupos no cancelados que hoy cuenta la validación
     * @return array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>}
     */
    public function sinceValidation(LoadValidation $validation, Collection $groups): array
    {
        $groups = collect($groups->all())->keyBy(fn (Group $group): string => (string) $group->getKey());
        $snapshot = $validation->snapshot['groups'] ?? null;

        return is_array($snapshot) ? $this->againstSnapshot($snapshot, $groups) : $this->againstLog($validation, $groups);
    }

    /**
     * @param  array<string, array<string, mixed>>  $before
     * @param  Collection<string, Group>  $groups
     * @return array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>}
     */
    private function againstSnapshot(array $before, Collection $groups): array
    {
        $changed = [];
        $added = [];

        foreach ($groups as $id => $group) {
            if (! isset($before[$id])) {
                $added[] = (string) $id;

                continue;
            }

            $diff = GroupFingerprint::diff($before[$id], GroupFingerprint::of($group));

            if ($diff !== []) {
                $changed[(string) $id] = $diff;
            }
        }

        $gone = array_values(array_diff(array_keys($before), $groups->keys()->all()));
        $canceled = $gone === [] ? [] : Group::query()->whereIn('groups.id', $gone)->where('groups.status', GroupStatus::Cancelled->value)->pluck('groups.id')->map(fn ($id): string => (string) $id)->all();

        return [
            'changed' => $changed,
            'added' => $added,
            'canceled' => $canceled,
            'canceled_text' => array_combine($canceled, array_map(fn (string $id): string => 'Se canceló el grupo '.($before[$id]['letter'] ?? ''), $canceled)) ?: [],
        ];
    }

    /**
     * Sin huella: grupos creados después = nuevos; con entradas de bitácora después = cambiaron; cancelados después (su
     * `updated_at` es posterior) del mismo periodo, modalidad y departamento o carrera.
     *
     * @param  Collection<string, Group>  $groups
     * @return array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>}
     */
    private function againstLog(LoadValidation $validation, Collection $groups): array
    {
        $since = $validation->validated_at;
        $added = $groups->filter(fn (Group $group): bool => $group->created_at !== null && $group->created_at->greaterThan($since))->keys()->map(fn ($id): string => (string) $id)->all();
        $existing = $groups->except($added)->map(fn (): CarbonInterface => $since)->all();

        $canceled = Group::query()
            ->where('groups.term_id', $validation->term_id)
            ->where('groups.modality_id', $validation->modality_id)
            ->where('groups.status', GroupStatus::Cancelled->value)
            ->where('groups.updated_at', '>', $since)
            ->when(
                $validation->scope === LoadValidationScope::Career,
                fn ($query) => $query->where('groups.owner_career_id', $validation->career_id),
                fn ($query) => $query->taughtBy((string) $validation->department_id),
            )
            ->get(['groups.id', 'groups.code']);

        return [
            'changed' => $this->logged($existing),
            'added' => $added,
            'canceled' => $canceled->map(fn (Group $group): string => (string) $group->getKey())->all(),
            'canceled_text' => $canceled->mapWithKeys(fn (Group $group): array => [(string) $group->getKey() => "Se canceló el grupo {$group->code}"])->all(),
        ];
    }

    /**
     * Las entradas de bitácora sobre cada grupo con fecha posterior a la que se le da, con su descripción.
     *
     * @param  array<string, CarbonInterface>  $since  id del grupo => desde cuándo
     * @return array<string, list<string>>
     */
    private function logged(array $since): array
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
            ->get(['subject_id', 'description', 'created_at']);

        $details = [];

        foreach ($entries as $entry) {
            $id = (string) $entry->subject_id;

            if (! isset($since[$id]) || ! $entry->created_at->greaterThan($since[$id]) || in_array($entry->description, $details[$id] ?? [], true)) {
                continue;
            }

            if (count($details[$id] ?? []) < self::LOGGED_DETAILS) {
                $details[$id][] = (string) $entry->description;
            }
        }

        return $details;
    }
}
