<?php

namespace App\Modules\CatalogValidation\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Los registros que el jefe revisa en el catálogo de una revisión (docs/dominio/modelo-de-datos.md,
 * "CatalogValidation"), sin los borrados, activos o no:
 *
 * - Docentes: los que tienen una adscripción sin borrar al departamento, sea o no la principal.
 * - Salones: los del departamento en todos los campus (decisión 6, confirmada el 12 de noviembre de 2026).
 * - Materias, carreras y planes (los de las carreras sin borrar): todos los del Tec, de cualquier departamento o sin
 *   ninguno, porque los valida Servicios Escolares en una sola revisión (CV15, confirmada el 20 de noviembre de 2026).
 *
 * La clave es el RFC en los docentes y `code` en lo demás. Cuántos de los activos ya marcó el jefe como revisados (CV7:
 * solo los activos hay que revisarlos) lo dicen progress() y progressOf(); las marcas de registros que ya no están en la
 * revisión no cuentan (CV-S7).
 */
final class CatalogContentsQuery
{
    public function __construct(private readonly StudyPlanFactsQuery $facts, private readonly UnplacedSubjectsQuery $unplaced) {}

    /**
     * Los registros con su id, clave, nombre y estado, por clave.
     *
     * @return list<array{id: string, code: string, name: ?string, is_active: bool}>
     */
    public function records(CatalogReview $review): array
    {
        return $this->rows($this->query($review), $review->catalog);
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<array{id: string, code: string, name: ?string, is_active: bool}>
     */
    private function rows(Builder $query, Catalog $catalog): array
    {
        $model = $query->getModel();
        $columns = [$model->qualifyColumn('id'), $model->qualifyColumn($this->codeColumn($catalog)).' as code', $model->qualifyColumn('name'), $model->qualifyColumn('is_active')];

        if ($catalog === Catalog::Rooms) {
            $query->with('campus:id,code');
            $columns[] = $model->qualifyColumn('campus_id');
        }

        return $query
            ->get($columns)
            ->map(fn (Model $record): array => [
                'id' => $record->getKey(),
                'code' => $catalog === Catalog::Rooms ? self::roomCode($record) : $record->getAttribute('code'),
                'name' => $record->getAttribute('name'),
                'is_active' => (bool) $record->getAttribute('is_active'),
            ])
            ->all();
    }

    /**
     * La clave de un salón con su campus, «C2 · A-101», porque las claves se repiten entre campus y la revisión de salones
     * es una para todos (decisión 6): así se nombra en la foto, las altas y bajas y la bitácora.
     */
    public static function roomCode(Model $room): string
    {
        return trim(($room->campus?->code ?? '').' · '.$room->getAttribute('code'), ' ·');
    }

    /**
     * La foto que se guarda al validar: los registros activos, con id, clave y nombre.
     *
     * @return list<array{id: string, code: string, name: ?string}>
     */
    public function snapshot(CatalogReview $review): array
    {
        $query = $this->catalogQuery($review);

        return array_map(
            fn (array $record): array => ['id' => $record['id'], 'code' => $record['code'], 'name' => $record['name']],
            $this->rows($query->where($query->getModel()->qualifyColumn('is_active'), true), $review->catalog),
        );
    }

    /**
     * Todos los registros del catálogo, con el alcance de la revisión de la foto (CV3) y de sus altas y bajas: en Materias,
     * todas las del catálogo y no solo las que hoy no tienen lugar (RE1), para que colocar una materia no la vuelva «baja».
     *
     * @return list<array{id: string, code: string, name: ?string, is_active: bool}>
     */
    public function catalogRecords(CatalogReview $review): array
    {
        return $this->rows($this->catalogQuery($review), $review->catalog);
    }

    /**
     * @return Builder<Model>
     */
    private function catalogQuery(CatalogReview $review): Builder
    {
        if ($review->catalog !== Catalog::Subjects) {
            return $this->query($review);
        }

        return Subject::query()->orderBy('subjects.code');
    }

    /**
     * Si el registro es del catálogo y del departamento de la revisión (de todo el Tec en las de Servicios Escolares,
     * CV15) y no está borrado.
     */
    public function contains(CatalogReview $review, Model $record): bool
    {
        $query = $this->query($review);

        return $record::class === $query->getModel()::class && $query->whereKey($record->getKey())->exists();
    }

    /**
     * Si todos los ids son de registros de la revisión, sin borrar. Un id que no es uuid no es de la revisión.
     *
     * @param  list<string>  $ids  sin repetidos
     */
    public function containsAll(CatalogReview $review, array $ids): bool
    {
        foreach ($ids as $id) {
            if (! Str::isUuid($id)) {
                return false;
            }
        }

        $query = $this->query($review);

        return $query->whereKey($ids)->count() === count($ids);
    }

    /**
     * Cuántos registros exigidos de la revisión quedan sin revisar (CV7, CV21): los que están en ella, exigidos (requiredQuery)
     * y sin marca. Los inactivos no hace falta revisarlos (confirmado el 12 de noviembre de 2026).
     */
    public function unreviewedCount(CatalogReview $review): int
    {
        $query = $this->requiredQuery($review);

        return $query->whereNotIn($query->getModel()->qualifyColumn('id'), $review->marks()->select('record_id'))->count();
    }

    /**
     * «N de M revisados» de una revisión, solo de los registros exigidos: activos y, en planes, obligatorios (CV7, CV21).
     *
     * @return array{reviewed: int, total: int}
     */
    public function progress(CatalogReview $review): array
    {
        return $this->progressOf(collect([$review]))[$review->getKey()];
    }

    /**
     * «N de M revisados» de varias revisiones, por id de revisión, con una consulta por catálogo y no una por revisión:
     * cuenta los registros activos de cada una con una subconsulta ligada a su departamento (o a todo el Tec, CV15).
     *
     * @param  Collection<int, CatalogReview>  $reviews
     * @return array<string, array{reviewed: int, total: int}>
     */
    public function progressOf(Collection $reviews): array
    {
        $result = [];
        $department = new Expression('"catalog_reviews"."department_id"');

        foreach ($reviews->groupBy(fn (CatalogReview $review): string => $review->catalog->value) as $catalog => $group) {
            $records = fn (): Builder => $this->required(Catalog::from($catalog), $department);
            $model = $records()->getModel();
            $marks = CatalogReviewMark::query()->select('record_id')->whereColumn('catalog_review_marks.catalog_review_id', 'catalog_reviews.id');

            CatalogReview::query()
                ->whereKey($group->map->getKey()->all())
                ->select('catalog_reviews.id')
                ->selectSub($records()->selectRaw('count(*)'), 'records_total')
                ->selectSub($records()->whereIn($model->qualifyColumn('id'), $marks)->selectRaw('count(*)'), 'records_reviewed')
                ->toBase()
                ->get()
                ->each(function (object $row) use (&$result): void {
                    $result[$row->id] = ['reviewed' => (int) $row->records_reviewed, 'total' => (int) $row->records_total];
                });
        }

        return $result;
    }

    /**
     * Un registro de la revisión por su id, que llega del navegador.
     *
     * @throws ModelNotFoundException
     */
    public function findOrFail(CatalogReview $review, string $id): Model
    {
        return KeyLookup::findOrFail($this->query($review), $id);
    }

    /**
     * Los registros de la revisión con esos ids, que llegan del navegador, en una sola consulta: los que no son de la
     * revisión, o no son un id, no vienen.
     *
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Model>
     */
    public function findMany(CatalogReview $review, array $ids): Collection
    {
        return $this->query($review)->whereKey(array_values(array_filter($ids, Str::isUuid(...))))->get();
    }

    /**
     * Los registros de la revisión como consulta, por clave, sin los borrados: la base de records(), contains() y
     * de la lista paginada de la pantalla (CatalogRecordsQuery).
     *
     * @return Builder<Model>
     */
    public function query(CatalogReview $review): Builder
    {
        $query = $this->scoped($review->catalog, $review->department_id);

        return $query->orderBy($query->getModel()->qualifyColumn($this->codeColumn($review->catalog)));
    }

    /**
     * CV7 y CV21: los registros de la revisión que hay que revisar: los activos y, en planes, los obligatorios: los que
     * tienen al menos un alumno activo (StudyPlanFactsQuery::withActiveStudentsIds), activos o no (RE12: un plan
     * desactivado con alumnos sigue exigido). En materias (CV21, RE1), las activas sin lugar que están sueltas o esperan
     * lugar en un plan obligatorio. Sin orden.
     *
     * @return Builder<Model>
     */
    public function requiredQuery(CatalogReview $review): Builder
    {
        return $this->required($review->catalog, $review->department_id);
    }

    /**
     * @return Builder<Model>
     */
    private function required(Catalog $catalog, string|Expression|null $department): Builder
    {
        // CV21 (materias): sueltas o con pendiente en un plan obligatorio (RE12), de las que no tienen lugar.
        if ($catalog === Catalog::Subjects) {
            return $this->unplaced->required(Subject::query(), $this->facts->withActiveStudentsIds());
        }

        if ($catalog === Catalog::StudyPlans) {
            $query = $this->scoped($catalog, $department);

            return $query->whereIn($query->getModel()->qualifyColumn('id'), $this->facts->withActiveStudentsIds());
        }

        return $this->active($this->scoped($catalog, $department));
    }

    /**
     * Solo los activos de la consulta.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function active(Builder $query): Builder
    {
        return $query->where($query->getModel()->qualifyColumn('is_active'), true);
    }

    /**
     * Los registros de un catálogo de la revisión, sin orden. `$department` es un id o la columna de la revisión de una
     * consulta exterior (progressOf); los catálogos de Servicios Escolares no lo usan: son de todo el Tec (CV15).
     *
     * @return Builder<Model>
     */
    private function scoped(Catalog $catalog, string|Expression|null $department): Builder
    {
        return match ($catalog) {
            Catalog::Teachers => Teacher::query()->whereHas('adscriptions', fn (Builder $adscription) => $adscription->where('department_id', $department)),
            Catalog::Rooms => Room::query()->where('department_id', $department),
            // RE1: la revisión de Materias solo trae las que no tienen lugar en ningún plan; las demás se revisan con su plan (CV22).
            Catalog::Subjects => $this->unplaced->unplaced(Subject::query()),
            Catalog::Careers => Career::query(),
            Catalog::StudyPlans => StudyPlan::query()->whereIn('career_id', Career::query()->select('id')),
        };
    }

    private function codeColumn(Catalog $catalog): string
    {
        return $catalog === Catalog::Teachers ? 'rfc' : 'code';
    }
}
