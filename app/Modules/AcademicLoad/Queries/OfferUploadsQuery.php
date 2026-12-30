<?php

namespace App\Modules\AcademicLoad\Queries;

use App\Modules\AcademicLoad\Enums\OfferChange;
use App\Modules\AcademicLoad\Enums\OfferFinding;
use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\TermQuery;
use Illuminate\Support\Collection;

/**
 * Lo que lee «Oferta del SII» (tarea 1.231): los periodos, la oferta vigente de uno y sus subidas con su revisión.
 */
final class OfferUploadsQuery
{
    /** Las subidas que lista la pantalla: un semestre de cargas diarias cabe. */
    private const int LIMIT = 150;

    public function __construct(private readonly TermQuery $terms) {}

    /**
     * @return Collection<int, Term>
     */
    public function terms(): Collection
    {
        return $this->terms->selectable();
    }

    /**
     * El periodo con que abre la pantalla: el pedido; si no, el de la última subida; si no, el siguiente en empezar, y si no
     * hay, el más reciente.
     *
     * @param  Collection<int, Term>  $terms
     */
    public function chosenTerm(Collection $terms, string $code): ?Term
    {
        return $terms->firstWhere('code', $code)
            ?? $terms->firstWhere('id', OfferUpload::query()->latest('created_at')->value('term_id'))
            ?? $terms->filter(fn (Term $term): bool => $term->starts_on->isFuture())->sortBy('starts_on')->first()
            ?? $terms->first();
    }

    /**
     * @return Collection<int, OfferUpload>
     */
    public function uploads(Term $term): Collection
    {
        return OfferUpload::query()->where('term_id', $term->id)->with('user')->latest('created_at')->orderByDesc('id')->limit(self::LIMIT)->get();
    }

    public function find(Term $term, string $id): ?OfferUpload
    {
        return KeyLookup::find(OfferUpload::query()->where('term_id', $term->id)->with('user'), $id);
    }

    /**
     * La oferta vigente: cuántos grupos, cuántas clases (un grupo con sus paralelos es una), cuántos grupos con docente y la
     * última subida aplicada.
     *
     * @return array{groups: int, classes: int, with_teacher: int, last: ?OfferUpload}
     */
    public function current(Term $term): array
    {
        $counts = OfferGroup::query()
            ->where('term_id', $term->id)
            ->whereNull('removed_at')
            ->toBase()
            ->selectRaw('count(*) as groups, count(*) filter (where parent_id is null) as classes, count(teacher_rfc) as with_teacher')
            ->first();

        return [
            'groups' => (int) $counts->groups,
            'classes' => (int) $counts->classes,
            'with_teacher' => (int) $counts->with_teacher,
            'last' => OfferUpload::query()->where('term_id', $term->id)->where('status', OfferUploadStatus::Applied)->with('user')->latest('applied_at')->first(),
        ];
    }

    /**
     * Los cambios de un tipo, con el horario en palabras; los primeros 200, que es lo que guarda la revisión.
     *
     * @return list<array{sii_code: string, code: string, subject: string, before: string, after: string}>
     */
    public function changes(OfferUpload $upload, OfferChange $change): array
    {
        $text = fn (?string $value): string => $change === OfferChange::Teacher ? ($value ?? 'Por asignar') : OfferSchedule::describe($value);

        return array_map(fn (array $row): array => [
            'sii_code' => $row['sii_code'],
            'code' => $row['code'],
            'subject' => $row['subject'] ?? '',
            'before' => $text($row['before']),
            'after' => $text($row['after']),
        ], $upload->summary['changes']['rows'][$change->value] ?? []);
    }

    /**
     * Los errores o los avisos de la revisión, con su texto.
     *
     * @param  'errors'|'warnings'  $kind
     * @return list<array{code: string, label: string, count: int, sample: string}>
     */
    public function findings(OfferUpload $upload, string $kind): array
    {
        return array_map(fn (array $finding): array => [
            'code' => $finding['code'],
            'label' => OfferFinding::tryFrom($finding['code'])?->label() ?? $finding['code'],
            'count' => $finding['count'],
            'sample' => implode('; ', $finding['sample']).($finding['count'] > count($finding['sample']) && count($finding['sample']) === 10 ? '…' : ''),
        ], $upload->summary[$kind] ?? []);
    }
}
