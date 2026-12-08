<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Enums\EquivalenceOrigin;
use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;

/**
 * Las materias cuya experiencia cuenta en cada materia dada (reglas-de-negocio.md, «Experiencia académica y
 * equivalencias»): ella misma (EXP-01), las de su mismo nombre normalizado (EXP-02, misma `name_key`), aunque estén
 * inactivas o borradas, porque retirar una materia vieja no le quita su experiencia a la nueva, salvo las vetadas
 * (EXP-04), y las declaradas equivalentes por el admin (EXP-03). No es transitiva: la equivalente de una equivalente
 * no cuenta. Cuentan igual que la misma materia (EXP-05); el origen dice por qué.
 *
 * Es la única puerta a `subject_equivalences` para los demás módulos (Faculty, Staffing). Tres lecturas, sin importar
 * cuántas materias.
 */
final class EquivalentSubjectsQuery
{
    /**
     * @param  list<string>  $subjectIds
     * @return array<string, array<string, EquivalenceOrigin>> por materia pedida: materia equivalente => origen
     */
    public function for(array $subjectIds): array
    {
        $subjectIds = array_values(array_unique($subjectIds));

        if ($subjectIds === []) {
            return [];
        }

        $keys = Subject::query()->withTrashed()->whereIn('id', $subjectIds)->whereNotNull('name_key')->where('name_key', '<>', '')->pluck('name_key', 'id');
        $byKey = $keys->isEmpty() ? collect() : Subject::query()->withTrashed()
            ->whereIn('name_key', $keys->unique()->values()->all())
            ->orderBy('code')
            ->get(['id', 'name_key'])
            ->groupBy('name_key')
            ->map(fn ($subjects): array => $subjects->pluck('id')->all());

        /** @var array<string, array<string, true>> $declared */
        $declared = [];
        /** @var array<string, array<string, true>> $vetoed */
        $vetoed = [];
        $pairs = SubjectEquivalence::query()->live()
            ->where(fn ($query) => $query->whereIn('subject_id', $subjectIds)->orWhereIn('equivalent_subject_id', $subjectIds))
            ->get(['subject_id', 'equivalent_subject_id', 'kind']);

        foreach ($pairs as $pair) {
            if ($pair->kind === SubjectEquivalenceKind::Equivalent) {
                $declared[$pair->subject_id][$pair->equivalent_subject_id] = $declared[$pair->equivalent_subject_id][$pair->subject_id] = true;
            } else {
                $vetoed[$pair->subject_id][$pair->equivalent_subject_id] = $vetoed[$pair->equivalent_subject_id][$pair->subject_id] = true;
            }
        }

        $map = [];

        foreach ($subjectIds as $id) {
            $map[$id] = [$id => EquivalenceOrigin::Same];

            foreach ($byKey[$keys[$id] ?? ''] ?? [] as $other) {
                if (! isset($map[$id][$other]) && ! isset($vetoed[$id][$other])) {
                    $map[$id][$other] = EquivalenceOrigin::Name;
                }
            }

            foreach (array_keys($declared[$id] ?? []) as $other) {
                $map[$id][$other] ??= EquivalenceOrigin::Declared;
            }
        }

        return $map;
    }
}
