<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Core\Guidelines\GuidelineArticle;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Guidelines\GuidelineDocument;
use App\Modules\Core\Guidelines\GuidelineValidity;
use App\Modules\Core\Guidelines\GuidelineVerdict;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Lo que pinta la pestaña «Lineamientos» de «Reglas de la carga» (L1, L2, L5): la lista de documentos agrupada por
 * departamento del ITCJ y el detalle de uno con sus artículos. Las vistas no tocan el catálogo.
 *
 * Filtro de vigencia (supuesto por confirmar, decisión de interfaz; R14): «Vigentes» = confirmada + probable;
 * «Por confirmar» = dudosa + toda copia no oficial (la vigencia probable va en «Vigentes», con su insignia); «Sustituidos» = sustituido. Un documento puede caer en
 * dos filtros, así que las cifras cuentan documentos por filtro y no suman al total.
 *
 * «Solo pendientes» (1.210) deja los documentos con algún artículo pendiente (`GuidelineArticle::isPending()`) y, en el
 * detalle, solo esos artículos; se combina con la búsqueda y la vigencia.
 */
final class GuidelinesTabQuery
{
    public const array VALIDITY_FILTERS = ['current', 'to_confirm', 'superseded'];

    /** Dónde vive el issue que da seguimiento a un artículo pendiente (el repositorio es público). */
    public const string ISSUES_URL = 'https://github.com/Erne1357/nexus/issues/';

    /**
     * @return array{groups: list<array{department: string, documents: list<array<string, mixed>>}>, counts: array{all: int, current: int, toConfirm: int, superseded: int, pending: int}}
     */
    public function list(string $search = '', string $validity = '', bool $onlyPending = false): array
    {
        $needle = $this->normalize($search);
        $matching = array_values(array_filter(
            GuidelineCatalog::documents(),
            fn (GuidelineDocument $document): bool => $needle === '' || $this->matches($document, $needle),
        ));

        $counts = [
            'all' => count($matching),
            'current' => count(array_filter($matching, fn (GuidelineDocument $d): bool => $this->inFilter($d, 'current'))),
            'toConfirm' => count(array_filter($matching, fn (GuidelineDocument $d): bool => $this->inFilter($d, 'to_confirm'))),
            'superseded' => count(array_filter($matching, fn (GuidelineDocument $d): bool => $this->inFilter($d, 'superseded'))),
            'pending' => count(array_filter($matching, fn (GuidelineDocument $d): bool => $this->pendingCount($d) > 0)),
        ];

        $groups = [];
        foreach ($matching as $document) {
            if ($validity !== '' && ! $this->inFilter($document, $validity)) {
                continue;
            }

            if ($onlyPending && $this->pendingCount($document) === 0) {
                continue;
            }

            $department = $document->departments[0] ?? 'Dirección';
            $groups[$department]['department'] = $department;
            $groups[$department]['documents'][] = $this->row($document);
        }

        return ['groups' => array_values($groups), 'counts' => $counts];
    }

    /**
     * El documento con sus artículos; `$openArticle` (ancla, id o referencia) lo marca abierto con su «¿Por qué
     * Nexus…?». Con `$onlyPending` deja solo los artículos pendientes; las cifras por veredicto cuentan todos. Null si
     * el documento no existe.
     *
     * @return array<string, mixed>|null
     */
    public function detail(string $documentId, ?string $openArticle = null, bool $onlyPending = false): ?array
    {
        $document = GuidelineCatalog::document($documentId);

        if ($document === null) {
            return null;
        }

        $openId = $openArticle === null || $openArticle === '' ? null : $this->resolveArticle($document, $openArticle)?->id;
        $verdicts = [];
        foreach (GuidelineVerdict::cases() as $case) {
            $verdicts[$case->value] = 0;
        }

        $articles = [];
        foreach ($document->articles as $article) {
            $verdict = $article->verdict();
            $verdicts[$verdict->value]++;

            if ($onlyPending && ! $article->isPending()) {
                continue;
            }

            $articles[] = $this->articleRow($article, $article->id === $openId);
        }

        $replacement = $document->supersededBy === null ? null : GuidelineCatalog::document($document->supersededBy);

        return [
            ...$this->row($document),
            'verifiedOn' => $document->verifiedOn,
            'verifiedLabel' => CarbonImmutable::parse($document->verifiedOn)->locale('es')->translatedFormat('j M Y'),
            'evidence' => $document->evidence,
            'url' => $document->url,
            'version' => $document->version,
            'topics' => $document->topics,
            'departments' => $document->departments,
            'replacement' => $replacement === null ? null : ['slug' => $replacement->slug, 'title' => $replacement->title],
            'articles' => $document->validity === GuidelineValidity::Superseded ? [] : $articles,
            'verdicts' => $verdicts,
            'openArticle' => $openId === null ? null : Str::after($openId, '#'),
        ];
    }

    /** La ancla del artículo que corresponde a un id, ancla o referencia del documento; null si no existe. */
    public function articleAnchor(string $documentId, string $article): ?string
    {
        $document = GuidelineCatalog::document($documentId);
        $found = $document === null ? null : $this->resolveArticle($document, $article);

        return $found === null ? null : Str::after($found->id, '#');
    }

    private function resolveArticle(GuidelineDocument $document, string $key): ?GuidelineArticle
    {
        foreach ($document->articles as $article) {
            if ($key === $article->id || $key === Str::after($article->id, '#') || $this->normalize($key) === $this->normalize($article->ref)) {
                return $article;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(GuidelineDocument $document): array
    {
        return [
            'slug' => $document->slug,
            'title' => $document->title,
            'issuer' => $document->issuer,
            'date' => $document->date,
            'official' => $document->official,
            'validity' => $document->validity,
            'supersededBy' => $document->supersededBy,
            'articleCount' => count($document->articles),
            'pendingCount' => $this->pendingCount($document),
            'department' => $document->departments[0] ?? 'Dirección',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function articleRow(GuidelineArticle $article, bool $open): array
    {
        $applications = [];
        foreach ($article->applications as $application) {
            $applications[] = [
                'explanation' => $application->explanation,
                'verdict' => $application->verdict,
                'decidedOn' => $application->decidedOn,
                'decision' => $application->decision,
                'issue' => $application->issue,
                'issueUrl' => $application->issue === null ? null : self::ISSUES_URL.$application->issue,
                'rules' => array_map(fn (string $id): array => ['id' => $id, 'known' => ConflictRuleCatalog::has($id)], $application->rules),
            ];
        }

        return [
            'id' => $article->id,
            'anchor' => Str::after($article->id, '#'),
            'ref' => $article->ref,
            'title' => $article->title,
            'quote' => $article->quote,
            'summary' => $article->summary,
            'verdict' => $article->verdict(),
            'applications' => $applications,
            'open' => $open,
        ];
    }

    /** Artículos pendientes de un documento; uno sustituido no tiene, porque sus artículos ya no se aplican. */
    private function pendingCount(GuidelineDocument $document): int
    {
        if ($document->validity === GuidelineValidity::Superseded) {
            return 0;
        }

        return count(array_filter($document->articles, fn (GuidelineArticle $article): bool => $article->isPending()));
    }

    private function inFilter(GuidelineDocument $document, string $filter): bool
    {
        return match ($filter) {
            'current' => $document->validity === GuidelineValidity::Confirmed || $document->validity === GuidelineValidity::Probable,
            'to_confirm' => $document->validity === GuidelineValidity::Doubtful || ! $document->official,
            'superseded' => $document->validity === GuidelineValidity::Superseded,
            default => true,
        };
    }

    private function matches(GuidelineDocument $document, string $needle): bool
    {
        $haystack = [$document->title, $document->issuer, ...$document->topics, ...$document->departments];

        foreach ($document->articles as $article) {
            array_push($haystack, $article->ref, $article->title, $article->summary, $article->quote);

            foreach ($article->applications as $application) {
                $haystack[] = $application->explanation;
            }
        }

        foreach ($haystack as $text) {
            if (str_contains($this->normalize($text), $needle)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        return mb_strtolower(Str::ascii($text));
    }
}
