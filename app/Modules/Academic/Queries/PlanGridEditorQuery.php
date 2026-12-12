<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Enums\PrerequisiteKind;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectPrerequisite;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\TextSearch;
use App\Modules\Core\Support\SeriationChains;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La retícula de un plan para su editor (academic::pages.plan; tarea 1.8): sus materias por semestre con su
 * lugar, su seriación y su cadena, y sus especialidades. Deja fuera lo que se quitó de la retícula y las
 * materias borradas del catálogo, con la seriación que las toca; una materia inactiva sigue, con
 * `is_active` en false, porque sigue en la retícula hasta que alguien la quite.
 *
 * @phpstan-type Requisite array{prerequisite_id: string, subject_id: string, code: string, sii_code?: ?string, name: string, semester: int, kind: string}
 * @phpstan-type Row array{placement_id: string, subject_id: string, code: string, sii_code: ?string, name: string, credits: int, theory_hours: int, practice_hours: int, department: ?string, semester: int, specialty_id: ?string, is_required: bool, is_active: bool, chain: ?int, requires: list<Requisite>, required_by: list<Requisite>}
 * @phpstan-type CatalogSubject array{id: string, code: string, name: string, theory_hours: int, practice_hours: int, credits: int, department: ?string, is_active: bool, deleted: bool, semester: ?int, placeable: bool}
 */
final class PlanGridEditorQuery
{
    /** Lo que hay que escribir, como mínimo, para buscar en el catálogo. */
    public const int CATALOG_MIN_SEARCH = 2;

    /** Cuántas materias del catálogo muestra «Agregar materia». */
    public const int CATALOG_LIMIT = 8;

    /**
     * La retícula en tres consultas, sin importar cuántas materias tenga:
     *
     * - `semesters`: del 1 a `semesters_count`, cada uno con sus materias (vacío si no tiene): primero las del
     *   tronco común y luego las de cada especialidad, por clave de especialidad y, dentro de cada sección, por su
     *   posición en el semestre (D21; las sin posición al final) y por clave de materia. Cada una dice qué
     *   pide (`requires`) y qué materias la piden (`required_by`), con su tipo (`seriacion` o `correquisito`), y
     *   su cadena de seriación (`chain`, el índice en `chains`).
     * - `specialties`: las del plan sin las quitadas, por clave, con cuántas filas de la retícula las usan
     *   (`subjects`), las mismas que RemoveSpecialty cuenta para no quitarlas. A propósito, del lado seguro,
     *   cuenta también la fila cuya materia se borró del catálogo, aunque `semesters` no la traiga: sigue
     *   apuntando a la especialidad e impide quitarla (SpecialtyRules::ensureHasNoSubjects()).
     * - `chains`: cada grupo de dos o más materias unidas por su seriación (los correquisitos no bloquean y no
     *   forman cadena), en el orden de su primera materia en la retícula y nombrado por ella, como en la
     *   retícula del alumno (DESIGN.md, "Retícula del alumno").
     * - `semesters_count`: los semestres del plan o, si una materia está más allá (o no están capturados), el
     *   mayor semestre con materias; 0 en un plan sin semestres ni materias.
     *
     * @return array{semesters: array<int, list<Row>>, specialties: list<array{id: string, code: string, name: string, is_active: bool, subjects: int}>, chains: list<array{index: int, name: string, size: int}>, semesters_count: int}
     */
    public function forPlan(StudyPlan $plan): array
    {
        $rows = $this->visiblePlacements($plan)
            ->leftJoin('departments', 'departments.id', '=', 'subjects.department_id')
            ->leftJoin('specialties', 'specialties.id', '=', 'study_plan_subjects.specialty_id')
            ->orderBy('study_plan_subjects.semester')
            ->orderByRaw('specialties.code asc nulls first')
            ->orderByRaw('study_plan_subjects.position asc nulls last')
            ->orderBy('subjects.code')
            ->toBase()
            ->get([
                'study_plan_subjects.id as placement_id', 'study_plan_subjects.subject_id', 'subjects.code', 'subjects.name',
                'subjects.credits', 'subjects.theory_hours', 'subjects.practice_hours', 'departments.name as department',
                'study_plan_subjects.semester', 'study_plan_subjects.specialty_id', 'study_plan_subjects.is_required', 'subjects.is_active',
            ]);

        $siiCodes = (new SubjectAliasQuery)->forPlan($plan->getKey());

        /** @var array<string, Row> $grid */
        $grid = [];

        foreach ($rows as $row) {
            $grid[$row->subject_id] = [
                'placement_id' => $row->placement_id,
                'subject_id' => $row->subject_id,
                'code' => $row->code,
                'sii_code' => $siiCodes[$row->subject_id] ?? null,
                'name' => $row->name,
                'credits' => (int) $row->credits,
                'theory_hours' => (int) $row->theory_hours,
                'practice_hours' => (int) $row->practice_hours,
                'department' => $row->department,
                'semester' => (int) $row->semester,
                'specialty_id' => $row->specialty_id,
                'is_required' => (bool) $row->is_required,
                'is_active' => (bool) $row->is_active,
                'chain' => null,
                'requires' => [],
                'required_by' => [],
            ];
        }

        $seriation = $this->addPrerequisites($plan, $grid);
        $chains = $this->chains($grid, $seriation);

        $semestersCount = max((int) $plan->semesters_count, (int) $rows->max('semester'));
        $semesters = array_fill_keys($semestersCount > 0 ? range(1, $semestersCount) : [], []);

        foreach ($grid as $row) {
            $semesters[$row['semester']][] = $row;
        }

        return [
            'semesters' => $semesters,
            'specialties' => $this->specialties($plan),
            'chains' => $chains,
            'semesters_count' => $semestersCount,
        ];
    }

    /**
     * Una fila de la retícula del plan que se ve en el editor: sin quitar y con su materia en el catálogo.
     *
     * @throws ModelNotFoundException<StudyPlanSubject> si no existe, es de otro plan o el id no es uuid
     */
    public function placementOrFail(StudyPlan $plan, string $id): StudyPlanSubject
    {
        return KeyLookup::findOrFail($this->visiblePlacements($plan)->select('study_plan_subjects.*'), $id);
    }

    /**
     * Un requisito sin quitar de la seriación del plan.
     *
     * @throws ModelNotFoundException<SubjectPrerequisite> si no existe, se quitó, es de otro plan o el id no es uuid
     */
    public function prerequisiteOrFail(StudyPlan $plan, string $id): SubjectPrerequisite
    {
        return KeyLookup::findOrFail(SubjectPrerequisite::query()->where('study_plan_id', $plan->getKey()), $id);
    }

    /**
     * Si `$id` es un requisito del plan que se quitó: el panel lo seguía mostrando y otra sesión lo quitó, solo o
     * con su materia. False si es de otro plan, sigue sin quitar, no existe o no es uuid.
     */
    public function prerequisiteWasRemoved(StudyPlan $plan, string $id): bool
    {
        return KeyLookup::find(SubjectPrerequisite::onlyTrashed()->where('study_plan_id', $plan->getKey()), $id) !== null;
    }

    /**
     * Una especialidad del plan, sin las quitadas.
     *
     * @throws ModelNotFoundException<Specialty> si no existe, es de otro plan o el id no es uuid
     */
    public function specialtyOrFail(StudyPlan $plan, string $id): Specialty
    {
        return KeyLookup::findOrFail(Specialty::query()->where('study_plan_id', $plan->getKey()), $id);
    }

    /**
     * El catálogo de materias para «Agregar materia», en dos consultas: cuántas materias tiene (`total`, sin las
     * borradas) y, si `$search` tiene al menos CATALOG_MIN_SEARCH letras (`searched`), las que tienen cada una de
     * sus palabras en la clave o el nombre (TextSearch), también las inactivas y las borradas, porque se ven
     * aunque no se puedan poner: cuántas coinciden (`matches`) y las primeras CATALOG_LIMIT (`subjects`), primero
     * las que se pueden poner y luego las demás, por clave.
     *
     * Cada una dice su departamento, si está activa o borrada, en qué semestre ya está en la retícula del plan
     * (`semester`; null si no está o se quitó: volver a ponerla la restaura) y si se puede poner (`placeable`):
     * activa, sin borrar y fuera de la retícula. PlaceSubject lo vuelve a revisar.
     *
     * @return array{total: int, searched: bool, matches: int, subjects: list<CatalogSubject>}
     */
    public function catalog(StudyPlan $plan, string $search): array
    {
        $total = Subject::query()->count();
        $search = trim($search);

        if (mb_strlen($search) < self::CATALOG_MIN_SEARCH) {
            return ['total' => $total, 'searched' => false, 'matches' => 0, 'subjects' => []];
        }

        $words = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [$search];
        $rows = Subject::withTrashed()
            ->leftJoin('departments', 'departments.id', '=', 'subjects.department_id')
            ->leftJoin('study_plan_subjects', fn (JoinClause $join) => $join
                ->on('study_plan_subjects.subject_id', '=', 'subjects.id')
                ->where('study_plan_subjects.study_plan_id', $plan->getKey())
                ->whereNull('study_plan_subjects.deleted_at'))
            ->tap(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    TextSearch::apply($query, ['subjects.code', 'subjects.name'], $word);
                }
            })
            ->orderByRaw('(subjects.deleted_at is not null or not subjects.is_active or study_plan_subjects.id is not null)')
            ->orderBy('subjects.code')
            ->limit(self::CATALOG_LIMIT)
            ->toBase()
            ->get([
                'subjects.id', 'subjects.code', 'subjects.name', 'subjects.theory_hours', 'subjects.practice_hours', 'subjects.credits',
                'departments.name as department', 'subjects.is_active', 'subjects.deleted_at', 'study_plan_subjects.semester',
                DB::raw('count(*) over () as matches'),
            ]);

        return [
            'total' => $total,
            'searched' => true,
            'matches' => (int) ($rows->first()->matches ?? 0),
            'subjects' => $rows->map(function (object $row): array {
                $semester = $row->semester === null ? null : (int) $row->semester;
                $deleted = $row->deleted_at !== null;

                return [
                    'id' => $row->id,
                    'code' => $row->code,
                    'name' => $row->name,
                    'theory_hours' => (int) $row->theory_hours,
                    'practice_hours' => (int) $row->practice_hours,
                    'credits' => (int) $row->credits,
                    'department' => $row->department,
                    'is_active' => (bool) $row->is_active,
                    'deleted' => $deleted,
                    'semester' => $semester,
                    'placeable' => (bool) $row->is_active && ! $deleted && $semester === null,
                ];
            })->all(),
        ];
    }

    /**
     * Una materia del catálogo para ponerla en la retícula, también borrada: PlaceSubject dice por qué no se puede.
     *
     * @throws ModelNotFoundException<Subject> si no existe o el id no es uuid
     */
    public function subjectOrFail(string $id): Subject
    {
        return KeyLookup::findOrFail(Subject::withTrashed(), $id);
    }

    /**
     * Los `semesters_count` de forPlan() sin leer la retícula: los semestres del plan o, si una materia está más allá
     * (o no están capturados), el mayor semestre con materias. Una sola consulta.
     */
    public function semestersCount(StudyPlan $plan): int
    {
        return max((int) $plan->semesters_count, (int) $this->visiblePlacements($plan)->max('study_plan_subjects.semester'));
    }

    /**
     * La altura a la que cae una materia soltada en un semestre (#278, RE3): su lugar, de arriba abajo, dentro de su
     * sección (el tronco común o su especialidad). `$shown` son las filas que se ven en el semestre destino, en su orden y
     * sin la arrastrada; `$position` es el lugar donde se soltó entre ellas, de 0 a su cuenta (se acota). Soltarla antes de
     * su sección la deja al principio de ella, y después, al final: `crossed` lo avisa. Si su sección no tiene filas
     * visibles, queda en la altura 1 y solo cruza si la soltó antes del tronco común (una especialidad) o tras una
     * especialidad (el tronco común). Pura: no consulta.
     *
     * @param  list<array{placement_id: string, specialty_id: ?string}>  $shown
     * @return array{height: int, crossed: bool}
     */
    public static function heightFromDrop(array $shown, ?string $specialtyId, int $position): array
    {
        $position = max(0, min($position, count($shown)));
        $inSection = array_keys(array_filter($shown, fn (array $row): bool => $row['specialty_id'] === $specialtyId));

        if ($inSection === []) {
            // Su sección no tiene filas visibles: queda sola en ella. Cruza si la soltó donde no le toca: el tronco común va
            // primero, así que una especialidad no queda antes de una de sus filas, ni el tronco después de una especialidad.
            $trunkAfter = array_filter($shown, fn (array $row, int $index): bool => $row['specialty_id'] === null && $index >= $position, ARRAY_FILTER_USE_BOTH);

            return ['height' => 1, 'crossed' => $specialtyId === null ? $position > 0 : $trunkAfter !== []];
        }

        $start = min($inSection);
        $end = max($inSection) + 1;

        return match (true) {
            $position < $start => ['height' => 1, 'crossed' => true],
            $position > $end => ['height' => count($inSection) + 1, 'crossed' => true],
            default => ['height' => $position - $start + 1, 'crossed' => false],
        };
    }

    /**
     * Las materias de esta retícula que «Agregar requisito» ofrece para la búsqueda `$search`: todas menos la elegida
     * (`$selected`) y las que ya pide, con cada palabra en la clave o el nombre (sin importar mayúsculas ni acentos), en el
     * orden de la retícula y a lo más `$limit`. Null sin búsqueda o con una materia ya elegida (`$picked`). No consulta:
     * filtra la retícula que ya se leyó.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $selected
     * @return list<array{subject_id: string, code: string, name: string, semester: int}>|null
     */
    public static function requisiteOptions(array $rows, array $selected, string $search, ?string $picked, int $limit): ?array
    {
        $fold = fn (string $text): string => Str::lower(Str::ascii($text));
        $words = preg_split('/\s+/u', $fold($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === [] || $picked !== null) {
            return null;
        }

        $taken = array_fill_keys([$selected['subject_id'], ...array_column($selected['requires'], 'subject_id')], true);
        $options = [];

        foreach ($rows as $row) {
            $text = $fold("{$row['code']} {$row['name']}");

            if (isset($taken[$row['subject_id']]) || array_filter($words, fn (string $word): bool => ! str_contains($text, $word)) !== []) {
                continue;
            }

            $options[] = ['subject_id' => $row['subject_id'], 'code' => $row['code'], 'name' => $row['name'], 'semester' => $row['semester']];

            if (count($options) === $limit) {
                break;
            }
        }

        return $options;
    }

    /**
     * Las claves de las materias que piden la elegida y se quedan sin ningún requisito al quitarla (lo que dice la
     * confirmación de quitar). No consulta.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $selected
     * @return list<string>
     */
    public static function removalOrphans(array $rows, array $selected): array
    {
        $byId = array_column($rows, null, 'subject_id');
        $orphans = array_filter($selected['required_by'], fn (array $requisite): bool => count($byId[$requisite['subject_id']]['requires'] ?? []) === 1);

        return array_values(array_unique(array_column($orphans, 'code')));
    }

    /**
     * La altura de la fila `$placementId` en su semestre: su lugar de arriba abajo entre las de su misma sección (tronco común
     * o su especialidad), contado desde 1. 1 si la fila no está. Pura.
     *
     * @param  array<int, list<array<string, mixed>>>  $semesters  PlanGridEditorQuery::forPlan()['semesters']
     */
    public static function heightOf(array $semesters, string $placementId): int
    {
        foreach ($semesters as $rows) {
            $row = collect($rows)->firstWhere('placement_id', $placementId);

            if ($row !== null) {
                $section = array_values(array_filter($rows, fn (array $candidate): bool => $candidate['specialty_id'] === $row['specialty_id']));

                return ((int) array_search($placementId, array_column($section, 'placement_id'), true)) + 1;
            }
        }

        return 1;
    }

    /**
     * Si el formulario del lugar pide mover la materia a una altura: la pidió (no vacía) y es distinta de la que tenía al
     * abrir. Así cambiar de semestre sin tocar «Altura» la deja al final del semestre (D21).
     */
    public static function heightChanged(?string $requested, int $before): bool
    {
        return ($requested ?? '') !== '' && (string) $requested !== (string) $before;
    }

    /**
     * Las alturas que ofrece el select «Altura»: de 1 a una más que la sección más llena de cualquier semestre (supuesto
     * por confirmar: el semestre destino no se conoce hasta guardar).
     *
     * @param  array<int, list<array<string, mixed>>>  $semesters
     * @return list<array{id: string, name: string}>
     */
    public static function heightOptions(array $semesters): array
    {
        $most = 0;

        foreach ($semesters as $rows) {
            $most = max($most, 0, ...array_values(array_count_values(array_map(fn (array $row): string => (string) $row['specialty_id'], $rows))));
        }

        return array_map(fn (int $height): array => ['id' => (string) $height, 'name' => (string) $height], range(1, $most + 1));
    }

    /**
     * Los semestres del 1 al `$last` para un select.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function semesterOptions(int $last): array
    {
        return array_map(fn (int $semester): array => ['id' => (string) $semester, 'name' => (string) $semester], range(1, max(1, $last)));
    }

    /**
     * Las especialidades del plan para un select; una inactiva no se puede elegir, salvo la que ya tiene la materia
     * (`$current`): conservarla vale.
     *
     * @param  list<array{id: string, code: string, name: string, is_active: bool, subjects: int}>  $specialties
     * @return list<array{id: string, name: string, disabled: bool}>
     */
    public static function specialtyOptions(array $specialties, ?string $current = null): array
    {
        return array_map(fn (array $specialty): array => [
            'id' => $specialty['id'],
            'name' => $specialty['name'].($specialty['is_active'] ? '' : ' (inactiva)'),
            'disabled' => ! $specialty['is_active'] && $specialty['id'] !== $current,
        ], $specialties);
    }

    /**
     * Las filas sin quitar del plan cuya materia sigue en el catálogo.
     *
     * @return Builder<StudyPlanSubject>
     */
    private function visiblePlacements(StudyPlan $plan): Builder
    {
        return StudyPlanSubject::query()
            ->join('subjects', 'subjects.id', '=', 'study_plan_subjects.subject_id')
            ->whereNull('subjects.deleted_at')
            ->where('study_plan_subjects.study_plan_id', $plan->getKey());
    }

    /**
     * Llena `requires` y `required_by` con la seriación sin quitar del plan entre materias de `$grid`, y
     * devuelve las seriaciones (sin correquisitos) por materia, para las cadenas.
     *
     * @param  array<string, Row>  $grid
     * @return array<string, list<string>>
     */
    private function addPrerequisites(StudyPlan $plan, array &$grid): array
    {
        $prerequisites = SubjectPrerequisite::query()
            ->where('study_plan_id', $plan->getKey())
            ->toBase()
            ->get(['id', 'subject_id', 'prerequisite_subject_id', 'kind'])
            ->filter(fn (object $row): bool => isset($grid[$row->subject_id], $grid[$row->prerequisite_subject_id]))
            ->sortBy(fn (object $row): string => $grid[$row->prerequisite_subject_id]['code'].' '.$grid[$row->subject_id]['code']);

        $seriation = [];
        $requisite = fn (object $row, array $subject): array => [
            'prerequisite_id' => $row->id,
            'subject_id' => $subject['subject_id'],
            'code' => $subject['code'],
            'sii_code' => $subject['sii_code'],
            'name' => $subject['name'],
            'semester' => $subject['semester'],
            'kind' => $row->kind,
        ];

        foreach ($prerequisites as $row) {
            $grid[$row->subject_id]['requires'][] = $requisite($row, $grid[$row->prerequisite_subject_id]);
            $grid[$row->prerequisite_subject_id]['required_by'][] = $requisite($row, $grid[$row->subject_id]);

            if ($row->kind === PrerequisiteKind::Seriacion->value) {
                $seriation[$row->subject_id][] = $row->prerequisite_subject_id;
            }
        }

        return $seriation;
    }

    /**
     * Las cadenas de seriación (SeriationChains de Core, las mismas de la retícula del alumno y de la propuesta de
     * carrera), en el orden de su primera materia en la retícula. Deja en `chain` de cada materia de una cadena su
     * índice.
     *
     * @param  array<string, Row>  $grid  en el orden de la retícula
     * @param  array<string, list<string>>  $seriation
     * @return list<array{index: int, name: string, size: int}>
     */
    private function chains(array &$grid, array $seriation): array
    {
        $chains = [];

        foreach (SeriationChains::of(array_keys($grid), $seriation) as $index => $members) {
            foreach ($members as $id) {
                $grid[$id]['chain'] = $index;
            }

            $chains[] = ['index' => $index, 'name' => $grid[$members[0]]['name'], 'size' => count($members)];
        }

        return $chains;
    }

    /**
     * @return list<array{id: string, code: string, name: string, is_active: bool, subjects: int}>
     */
    private function specialties(StudyPlan $plan): array
    {
        return Specialty::query()
            ->where('study_plan_id', $plan->getKey())
            ->withCount('placements')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active'])
            ->map(fn (Specialty $specialty): array => [
                'id' => $specialty->id,
                'code' => $specialty->code,
                'name' => $specialty->name,
                'is_active' => $specialty->is_active,
                'subjects' => (int) $specialty->placements_count,
            ])
            ->all();
    }
}
