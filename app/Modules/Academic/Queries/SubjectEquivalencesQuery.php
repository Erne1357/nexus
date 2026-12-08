<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;
use App\Modules\Academic\Rules\SubjectNameKey;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\TextSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Lecturas de la pantalla «Equivalencias de materias» (tarea 1.118, EXP-02 a EXP-04): las familias de materias que
 * casan solas por su nombre normalizado, también las inactivas y las borradas (EXP-02 las cuenta), con sus vetos; las
 * sugerencias por parecido de palabras (Jaccard de 0.6 o
 * más entre llaves distintas, EXP-03), sin los pares que ya tienen una declaración vigente; y las declaraciones
 * vigentes. La búsqueda va por clave o nombre, sin distinguir mayúsculas ni acentos (también por la llave).
 *
 * @phpstan-type SubjectRow array{id: string, code: string, name: string, department: ?string, active: bool, deleted: bool}
 */
final class SubjectEquivalencesQuery
{
    /** El parecido mínimo para sugerir (EXP-03): 3 / 5. */
    private const int MIN_OVERLAP_NUMERATOR = 3;

    private const int MIN_OVERLAP_DENOMINATOR = 5;

    /**
     * Las familias por nombre (EXP-02): cada llave con dos o más materias, activas o no, borradas o no, por llave, con
     * sus materias y cuántos vetos vigentes hay entre ellas (los dos lados en la familia, como en family()).
     *
     * @return LengthAwarePaginatorContract<int, array{key: string, subjects: list<SubjectRow>, vetoes: int}>
     */
    public function families(string $search = '', int $perPage = 20): LengthAwarePaginatorContract
    {
        $keys = Subject::query()->withTrashed()
            ->whereNotNull('name_key')->where('name_key', '<>', '')
            ->groupBy('name_key')
            ->havingRaw('count(*) > 1')
            ->when(trim($search) !== '', fn (Builder $query) => $query->whereIn('name_key', $this->matching($search, all: true)->select('name_key')))
            ->orderBy('name_key')
            ->pluck('name_key');

        $page = LengthAwarePaginator::resolveCurrentPage();
        $shown = $keys->forPage($page, $perPage)->values();
        $subjects = $this->subjectsByKey($shown->all(), all: true);
        $vetoes = $this->vetoesAmong(array_column(array_merge([], ...array_values($subjects)), 'id'));

        $items = $shown->map(function (string $key) use ($subjects, $vetoes): array {
            $ids = array_flip(array_column($subjects[$key] ?? [], 'id'));

            return [
                'key' => $key,
                'subjects' => $subjects[$key] ?? [],
                'vetoes' => count(array_filter($vetoes, fn (array $veto): bool => isset($ids[$veto['a']], $ids[$veto['b']]))),
            ];
        });

        return new LengthAwarePaginator($items, $keys->count(), $perPage, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
    }

    /**
     * Una familia por nombre, para su drawer: sus materias (también las inactivas y las borradas) y los vetos vigentes
     * entre ellas, o null si ya no es una familia (menos de dos materias).
     *
     * @return ?array{key: string, subjects: list<SubjectRow>, vetoes: list<array{id: string, a: string, b: string}>}
     */
    public function family(string $key): ?array
    {
        $subjects = $this->subjectsByKey([$key], all: true)[$key] ?? [];

        if (count($subjects) < 2) {
            return null;
        }

        return ['key' => $key, 'subjects' => $subjects, 'vetoes' => $this->vetoesAmong(array_column($subjects, 'id'))];
    }

    /**
     * Las sugerencias por parecido (EXP-03): pares de llaves distintas de materias activas con Jaccard de 0.6 o más, cada
     * lado con sus materias; sin los pares cuyas materias ya tienen todas una declaración vigente (equivalentes o
     * descartadas). Primero los más parecidos. Con `$search`, solo los pares con una materia que coincide.
     *
     * @return LengthAwarePaginatorContract<int, array{id: string, left_key: string, right_key: string, similarity: float, left: list<SubjectRow>, right: list<SubjectRow>}>
     */
    public function suggestions(string $search = '', int $perPage = 20): LengthAwarePaginatorContract
    {
        $byKey = $this->subjectsByKey(null);
        $declared = SubjectEquivalence::query()->live()->get(['subject_id', 'equivalent_subject_id'])
            ->mapWithKeys(fn (SubjectEquivalence $row): array => [$row->subject_id.'|'.$row->equivalent_subject_id => true])
            ->all();
        $matching = trim($search) === '' ? null : array_flip($this->matching($search)->pluck('id')->all());
        $pairs = [];

        foreach ($this->similarKeys(array_keys($byKey)) as [$left, $right, $similarity]) {
            $open = false;

            foreach ($byKey[$left] as $a) {
                foreach ($byKey[$right] as $b) {
                    $open = $open || ! isset($declared[min($a['id'], $b['id']).'|'.max($a['id'], $b['id'])]);
                }
            }

            $sides = [...$byKey[$left], ...$byKey[$right]];

            if ($open && ($matching === null || array_any($sides, fn (array $subject): bool => isset($matching[$subject['id']])))) {
                $pairs[] = ['id' => $left.'|'.$right, 'left_key' => $left, 'right_key' => $right, 'similarity' => $similarity, 'left' => $byKey[$left], 'right' => $byKey[$right]];
            }
        }

        usort($pairs, fn (array $x, array $y): int => [$y['similarity'], $x['id']] <=> [$x['similarity'], $y['id']]);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(array_slice($pairs, ($page - 1) * $perPage, $perPage), count($pairs), $perPage, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
    }

    /**
     * Las materias de un lado de una sugerencia (su llave), para aceptarla o descartarla.
     *
     * @return list<string> ids
     */
    public function idsWithKey(string $key): array
    {
        return array_column($this->subjectsByKey([$key])[$key] ?? [], 'id');
    }

    /**
     * Las declaraciones vigentes (EXP-03, EXP-04), las más recientes primero, con sus dos materias y quién las declaró.
     *
     * @return LengthAwarePaginatorContract<int, SubjectEquivalence>
     */
    public function declared(string $search = '', int $perPage = 20): LengthAwarePaginatorContract
    {
        $matching = fn (Builder $query) => $query->whereIn('id', $this->matching($search)->select('id'));

        return SubjectEquivalence::query()->live()
            ->with([
                'subject' => fn ($query) => $query->select(['id', 'code', 'name']),
                'equivalentSubject' => fn ($query) => $query->select(['id', 'code', 'name']),
                'declarer:id,name',
            ])
            ->when(trim($search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereHas('subject', $matching)->orWhereHas('equivalentSubject', $matching)))
            ->orderByDesc('updated_at')->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * La declaración vigente que se va a revocar.
     *
     * @throws ModelNotFoundException<SubjectEquivalence>
     */
    public function findOrFail(string $id): SubjectEquivalence
    {
        return KeyLookup::findOrFail(SubjectEquivalence::query()->live(), $id);
    }

    /**
     * Una materia no borrada para declarar un par.
     *
     * @throws ModelNotFoundException<Subject>
     */
    public function subjectOrFail(string $id): Subject
    {
        return KeyLookup::findOrFail(Subject::query(), $id);
    }

    /**
     * Una materia de una familia para vetar un par (EXP-04): puede estar inactiva o borrada, porque también cuenta por
     * nombre.
     *
     * @throws ModelNotFoundException<Subject>
     */
    public function familySubjectOrFail(string $id): Subject
    {
        return KeyLookup::findOrFail(Subject::query()->withTrashed(), $id);
    }

    /**
     * Las opciones del buscador de materias del drawer «Declarar», a lo más `$limit`, por clave.
     *
     * @return list<SubjectRow>
     */
    public function searchSubjects(string $search, int $limit = 8): array
    {
        if (mb_strlen(trim($search)) < 2) {
            return [];
        }

        return $this->matching($search)
            ->with(['department' => fn ($query) => $query->withTrashed()->select(['id', 'code'])])
            ->orderBy('code')
            ->limit($limit)
            ->get(['id', 'code', 'name', 'department_id', 'is_active', 'deleted_at'])
            ->map(self::row(...))
            ->all();
    }

    /**
     * @return Builder<Subject>
     */
    private function active(): Builder
    {
        return Subject::query()->where('is_active', true);
    }

    /**
     * Las materias activas (con `$all`, todas, también las borradas) cuya clave o nombre contiene el texto, o cuya llave
     * contiene la del texto.
     *
     * @return Builder<Subject>
     */
    private function matching(string $search, bool $all = false): Builder
    {
        $key = SubjectNameKey::of($search);

        return ($all ? Subject::query()->withTrashed() : $this->active())->where(fn (Builder $query) => $query
            ->tap(fn (Builder $query) => TextSearch::apply($query, ['code', 'name'], $search))
            ->when($key !== '', fn (Builder $query) => $query->orWhereLike('name_key', '%'.TextSearch::escape($key).'%')));
    }

    /**
     * Las materias activas (con `$all`, todas, también las borradas) por llave, por clave; todas las llaves con `$keys`
     * en null.
     *
     * @param  list<string>|null  $keys
     * @return array<string, list<SubjectRow>>
     */
    private function subjectsByKey(?array $keys, bool $all = false): array
    {
        return ($all ? Subject::query()->withTrashed() : $this->active())
            ->whereNotNull('name_key')->where('name_key', '<>', '')
            ->when($keys !== null, fn (Builder $query) => $query->whereIn('name_key', $keys))
            ->with(['department' => fn ($query) => $query->withTrashed()->select(['id', 'code'])])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'name_key', 'department_id', 'is_active', 'deleted_at'])
            ->groupBy('name_key')
            ->map(fn (Collection $subjects): array => $subjects->map(self::row(...))->values()->all())
            ->all();
    }

    /**
     * Los vetos vigentes entre esas materias.
     *
     * @param  list<string>  $ids
     * @return list<array{id: string, a: string, b: string}>
     */
    private function vetoesAmong(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return SubjectEquivalence::query()->live()
            ->where('kind', SubjectEquivalenceKind::NotEquivalent)
            ->whereIn('subject_id', $ids)->whereIn('equivalent_subject_id', $ids)
            ->orderBy('id')
            ->get(['id', 'subject_id', 'equivalent_subject_id'])
            ->map(fn (SubjectEquivalence $row): array => ['id' => $row->id, 'a' => $row->subject_id, 'b' => $row->equivalent_subject_id])
            ->all();
    }

    /**
     * Los pares de llaves con Jaccard de 0.6 o más, sin comparar todas contra todas: con el filtro por prefijo, dos llaves
     * que llegan a 0.6 comparten al menos una palabra del principio de cada una, con las palabras de la más rara a la
     * más común.
     *
     * @param  list<string>  $keys
     * @return list<array{0: string, 1: string, 2: float}>
     */
    private function similarKeys(array $keys): array
    {
        $words = [];
        $frequency = [];

        foreach ($keys as $key) {
            $words[$key] = array_values(array_unique(explode(' ', $key)));

            foreach ($words[$key] as $word) {
                $frequency[$word] = ($frequency[$word] ?? 0) + 1;
            }
        }

        $index = [];
        $pairs = [];

        foreach ($keys as $key) {
            $tokens = $words[$key];
            usort($tokens, fn (string $a, string $b): int => [$frequency[$a], $a] <=> [$frequency[$b], $b]);
            $size = count($tokens);
            $prefix = $size - intdiv(self::MIN_OVERLAP_NUMERATOR * $size + self::MIN_OVERLAP_DENOMINATOR - 1, self::MIN_OVERLAP_DENOMINATOR) + 1;
            $candidates = [];

            foreach (array_slice($tokens, 0, $prefix) as $word) {
                foreach ($index[$word] ?? [] as $other) {
                    $candidates[$other] = true;
                }

                $index[$word][] = $key;
            }

            foreach (array_keys($candidates) as $other) {
                $common = count(array_intersect($words[$key], $words[$other]));
                $union = $size + count($words[$other]) - $common;

                if ($common * self::MIN_OVERLAP_DENOMINATOR >= $union * self::MIN_OVERLAP_NUMERATOR) {
                    $pairs[] = strcmp($key, $other) < 0 ? [$key, $other, $common / $union] : [$other, $key, $common / $union];
                }
            }
        }

        return $pairs;
    }

    /**
     * @return SubjectRow
     */
    private static function row(Subject $subject): array
    {
        return [
            'id' => $subject->id,
            'code' => $subject->code,
            'name' => $subject->name,
            'department' => $subject->department?->code,
            'active' => (bool) $subject->is_active,
            'deleted' => $subject->deleted_at !== null,
        ];
    }
}
