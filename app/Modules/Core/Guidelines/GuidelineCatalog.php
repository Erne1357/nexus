<?php

namespace App\Modules\Core\Guidelines;

use InvalidArgumentException;

/**
 * Catálogo de lineamientos en código (datos inmutables; no es estado por petición, así que
 * la memoria es segura en Octane). El contenido vive en content/<slug>.php.
 */
final class GuidelineCatalog
{
    /** @var list<GuidelineDocument>|null */
    private static ?array $documents = null;

    private static ?string $directory = null;

    /** @return list<GuidelineDocument> ordenados por departamento y título */
    public static function documents(): array
    {
        return self::$documents ??= self::load(self::$directory ?? __DIR__.'/content');
    }

    public static function document(string $slug): ?GuidelineDocument
    {
        foreach (self::documents() as $document) {
            if ($document->slug === $slug) {
                return $document;
            }
        }

        return null;
    }

    public static function article(string $id): ?GuidelineArticle
    {
        foreach (self::documents() as $document) {
            foreach ($document->articles as $article) {
                if ($article->id === $id) {
                    return $article;
                }
            }
        }

        return null;
    }

    /** El candado necesita saber si el documento del artículo es oficial y vigente. */
    public static function documentOf(string $articleId): ?GuidelineDocument
    {
        return self::article($articleId) === null
            ? null
            : self::document(explode('#', $articleId, 2)[0]);
    }

    /** @return list<GuidelineArticle> los artículos que citan una regla */
    public static function articlesForRule(string $ruleId): array
    {
        $found = [];

        foreach (self::documents() as $document) {
            foreach ($document->articles as $article) {
                foreach ($article->applications as $application) {
                    if (in_array($ruleId, $application->rules, true)) {
                        $found[] = $article;

                        break;
                    }
                }
            }
        }

        return $found;
    }

    /** @return list<GuidelineDocument> */
    public static function load(string $dir): array
    {
        $documents = [];

        foreach (glob(rtrim($dir, '/').'/*.php') ?: [] as $file) {
            $documents[] = self::build(require $file, basename($file, '.php'));
        }

        usort($documents, function (GuidelineDocument $a, GuidelineDocument $b): int {
            return [self::areaOrder($a), $a->title] <=> [self::areaOrder($b), $b->title];
        });

        return $documents;
    }

    /** Solo para pruebas: sustituye el directorio de contenido; llamar a flush() lo restaura. */
    public static function useDirectory(string $dir): void
    {
        self::$directory = $dir;
        self::$documents = null;
    }

    public static function flush(): void
    {
        self::$documents = null;
        self::$directory = null;
    }

    private static function areaOrder(GuidelineDocument $document): int
    {
        $index = array_search($document->departments[0] ?? '', GuidelineAreas::ALL, true);

        return $index === false ? count(GuidelineAreas::ALL) : $index;
    }

    /** @param array<string, mixed> $data */
    private static function build(array $data, string $fileSlug): GuidelineDocument
    {
        $slug = (string) ($data['slug'] ?? $fileSlug);

        foreach (['slug', 'title', 'issuer', 'url', 'official', 'date', 'validity', 'evidence', 'verified_on', 'departments', 'articles'] as $key) {
            if (! array_key_exists($key, $data)) {
                throw new InvalidArgumentException("{$slug}: falta la llave «{$key}».");
            }
        }

        $validity = GuidelineValidity::tryFrom((string) $data['validity'])
            ?? throw new InvalidArgumentException("{$slug}: vigencia desconocida «{$data['validity']}».");
        $supersededBy = $data['superseded_by'] ?? null;

        foreach ($data['departments'] as $department) {
            if (! in_array($department, GuidelineAreas::ALL, true)) {
                throw new InvalidArgumentException("{$slug}: departamento fuera del vocabulario del ITCJ: {$department}");
            }
        }

        $articles = [];

        foreach ($data['articles'] as $row) {
            $article = self::buildArticle($slug, $row);

            if (isset($articles[$article->id])) {
                throw new InvalidArgumentException("{$slug}: artículo repetido {$article->ref} ({$article->id}).");
            }

            if ($validity === GuidelineValidity::Superseded && $supersededBy === null) {
                throw new InvalidArgumentException("{$slug}: {$article->ref} es de un documento sustituido y falta «superseded_by».");
            }

            $articles[$article->id] = $article;
        }

        return new GuidelineDocument(
            slug: $slug,
            title: $data['title'],
            issuer: $data['issuer'],
            url: $data['url'],
            official: (bool) $data['official'],
            date: $data['date'],
            version: $data['version'] ?? null,
            validity: $validity,
            evidence: $data['evidence'],
            verifiedOn: $data['verified_on'],
            supersededBy: $supersededBy,
            departments: array_values($data['departments']),
            topics: array_values($data['topics'] ?? []),
            articles: array_values($articles),
        );
    }

    /** @param array<string, mixed> $row */
    private static function buildArticle(string $slug, array $row): GuidelineArticle
    {
        $ref = (string) ($row['ref'] ?? '');

        foreach (['ref', 'title', 'quote', 'summary'] as $key) {
            if (! isset($row[$key])) {
                throw new InvalidArgumentException("{$slug} {$ref}: falta la llave «{$key}».");
            }
        }

        if (mb_strlen($row['quote']) > 500) {
            throw new InvalidArgumentException("{$slug} {$ref}: la cita pasa de 500 caracteres.");
        }

        $applications = [];

        foreach ($row['applications'] ?? [] as $app) {
            $verdict = GuidelineVerdict::tryFrom((string) ($app['verdict'] ?? ''))
                ?? throw new InvalidArgumentException("{$slug} {$ref}: veredicto desconocido «".($app['verdict'] ?? '').'».');

            if ($verdict === GuidelineVerdict::ApprovedException && (empty($app['decided_on']) || empty($app['decision']))) {
                throw new InvalidArgumentException("{$slug} {$ref}: una excepción aprobada necesita «decided_on» y «decision».");
            }

            if ($verdict === GuidelineVerdict::ToReview && empty($app['issue'])) {
                throw new InvalidArgumentException("{$slug} {$ref}: un «por revisar» necesita «issue».");
            }

            $applications[] = new GuidelineApplication(
                rules: array_values($app['rules'] ?? []),
                explanation: (string) ($app['explanation'] ?? ''),
                verdict: $verdict,
                decidedOn: $app['decided_on'] ?? null,
                decision: $app['decision'] ?? null,
                issue: isset($app['issue']) ? (int) $app['issue'] : null,
            );
        }

        return new GuidelineArticle(
            id: $slug.'#'.($row['anchor'] ?? GuidelineArticle::anchor($ref)),
            documentSlug: $slug,
            ref: $ref,
            title: $row['title'],
            quote: $row['quote'],
            summary: $row['summary'],
            applications: $applications,
        );
    }
}
