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
 * Es la única puerta a `subject_equivalences` para los demás módulos (Faculty, Staffing). Una sola lectura (las del
 * mismo nombre unidas a las declaradas), sin importar cuántas materias: corre en cada recálculo del ranking, también al
 * colocar una sesión en el editor de horarios.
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

        $declaredPairs = SubjectEquivalence::query()->live()->toBase()
            ->where(fn ($query) => $query->whereIn('subject_id', $subjectIds)->orWhereIn('equivalent_subject_id', $subjectIds))
            ->select(['subject_id', 'equivalent_subject_id', 'kind'])
            ->selectRaw('null as code');
        $rows = Subject::query()->withTrashed()->toBase()
            ->join('subjects as same_name', 'same_name.name_key', '=', 'subjects.name_key')
            ->whereIn('subjects.id', $subjectIds)
            ->where('subjects.name_key', '<>', '')
            ->select(['subjects.id as subject_id', 'same_name.id as equivalent_subject_id'])
            ->selectRaw("'name' as kind, same_name.code as code")
            ->unionAll($declaredPairs)
            ->orderBy('code')
            ->get();

        /** @var array<string, list<string>> $byName */
        $byName = [];
        /** @var array<string, array<string, true>> $declared */
        $declared = [];
        /** @var array<string, array<string, true>> $vetoed */
        $vetoed = [];

        foreach ($rows as $row) {
            if ($row->kind === 'name') {
                $byName[$row->subject_id][] = $row->equivalent_subject_id;
            } elseif ($row->kind === SubjectEquivalenceKind::Equivalent->value) {
                $declared[$row->subject_id][$row->equivalent_subject_id] = $declared[$row->equivalent_subject_id][$row->subject_id] = true;
            } else {
                $vetoed[$row->subject_id][$row->equivalent_subject_id] = $vetoed[$row->equivalent_subject_id][$row->subject_id] = true;
            }
        }

        $map = [];

        foreach ($subjectIds as $id) {
            $map[$id] = [$id => EquivalenceOrigin::Same];

            foreach ($byName[$id] ?? [] as $other) {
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
