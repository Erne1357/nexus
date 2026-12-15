<?php

use App\Modules\Core\Guidelines\GuidelineAreas;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Guidelines\GuidelineValidity;
use App\Modules\Core\Guidelines\GuidelineVerdict;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleLock;

beforeEach(fn () => GuidelineCatalog::flush());

/** @return list<string> */
function guidelineKnownRuleIds(): array
{
    preg_match_all('/\b([A-Z]{1,3}-S?\d{1,3}|MS\d{1,2})\b/', (string) file_get_contents(__DIR__.'/../../../docs/dominio/reglas-de-negocio.md'), $found);

    return array_values(array_unique([...$found[1], ...array_keys(ConflictRuleCatalog::all())]));
}

it('todo id de regla citado existe en reglas-de-negocio.md o en el ConflictRuleCatalog', function () {
    $known = guidelineKnownRuleIds();
    $missing = [];

    foreach (GuidelineCatalog::documents() as $document) {
        foreach ($document->articles as $article) {
            foreach ($article->applications as $application) {
                foreach (array_diff($application->rules, $known) as $rule) {
                    $missing[] = "{$document->slug} {$article->ref}: {$rule}";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});

it('todo candado por lineamiento apunta a un artículo de un documento oficial y no sustituido', function () {
    $locked = 0;

    foreach (ConflictRuleCatalog::all() as $rule) {
        if ($rule->lock?->kind !== ConflictRuleLock::GUIDELINE) {
            continue;
        }

        $locked++;
        $document = GuidelineCatalog::documentOf($rule->lock->guidelineArticle);

        expect(GuidelineCatalog::article($rule->lock->guidelineArticle))->not->toBeNull("{$rule->id}: artículo inexistente")
            ->and($document->official)->toBeTrue("{$rule->id}: documento no oficial")
            ->and($document->validity->isCitable())->toBeTrue("{$rule->id}: documento no citable");
    }

    expect($locked)->toBeGreaterThanOrEqual(2)
        ->and(ConflictRuleCatalog::get('HC-08')->lock->guidelineArticle)->toBe('reglamento-docente-tecnm#art-147')
        ->and(ConflictRuleCatalog::get('HC-24')->lock->guidelineArticle)->toBe('reglamento-docente-tecnm#art-156');
});

it('ningún artículo por revisar queda sin issue', function () {
    $toReview = 0;

    foreach (GuidelineCatalog::documents() as $document) {
        foreach ($document->articles as $article) {
            foreach ($article->applications as $application) {
                if ($application->verdict === GuidelineVerdict::ToReview) {
                    $toReview++;
                    expect($application->issue)->toBeInt()->toBeGreaterThan(0);
                }
            }
        }
    }

    expect($toReview)->toBeGreaterThanOrEqual(1);
});

it('una copia no oficial nunca pone un candado', function () {
    $unofficial = collect(GuidelineCatalog::documents())->reject->official->pluck('slug')->all();

    foreach (ConflictRuleCatalog::all() as $rule) {
        if ($rule->lock?->kind === ConflictRuleLock::GUIDELINE) {
            expect($unofficial)->not->toContain(explode('#', $rule->lock->guidelineArticle)[0]);
        }
    }
});

it('los documentos sustituidos dicen por quién y ese documento existe y es vigente', function () {
    $superseded = collect(GuidelineCatalog::documents())->filter(fn ($d) => $d->validity === GuidelineValidity::Superseded);

    expect($superseded)->not->toBeEmpty();

    foreach ($superseded as $document) {
        $successor = $document->supersededBy === null ? null : GuidelineCatalog::document($document->supersededBy);

        expect($successor)->not->toBeNull("{$document->slug}: sustituto inexistente")
            ->and($successor->validity)->not->toBe(GuidelineValidity::Superseded);
    }

    expect(GuidelineCatalog::document('normativo-academico-administrativo-2007')->supersededBy)->toBe('manual-lineamientos-tecnm-2015');
});

it('toda excepción aprobada trae fecha y decisión, y ninguna cita es de más de 500 caracteres', function () {
    foreach (GuidelineCatalog::documents() as $document) {
        foreach ($document->articles as $article) {
            expect(mb_strlen($article->quote))->toBeLessThanOrEqual(500);

            foreach ($article->applications as $application) {
                if ($application->verdict === GuidelineVerdict::ApprovedException) {
                    expect($application->decidedOn)->not->toBeEmpty()->and($application->decision)->not->toBeEmpty();
                }
            }
        }
    }
});

it('cada documento trae vigencia verificada el 14 de diciembre de 2026 y al menos un departamento del ITCJ', function () {
    foreach (GuidelineCatalog::documents() as $document) {
        expect($document->verifiedOn)->toBe('2026-12-14', $document->slug)
            ->and($document->departments)->not->toBeEmpty()
            ->and(array_diff($document->departments, GuidelineAreas::ALL))->toBe([]);
    }
});

it('los slugs del catálogo son los 58 documentos descargados', function () {
    expect(count(GuidelineCatalog::documents()))->toBe(58);

    $slugs = array_map(fn ($d) => $d->slug, GuidelineCatalog::documents());
    expect(array_values(array_unique($slugs)))->toHaveCount(count($slugs));
});

it('ningún veredicto «cumple» trae una explicación que admite lo contrario', function () {
    foreach (GuidelineCatalog::documents() as $document) {
        foreach ($document->articles as $article) {
            foreach ($article->applications as $application) {
                if ($application->verdict === GuidelineVerdict::Complies) {
                    expect($application->explanation)
                        ->not->toMatch('/todavía no|aún no|no se lleva|no se modela|por ahora|no (la |lo )?valida|hacen falta lineamientos/iu', $document->slug.' / '.$article->ref);
                }
            }
        }
    }
});

it('la copia no oficial del capítulo 16 de educación a distancia se marca como copia y el 2010 sustituido no trae candado', function () {
    $copy = GuidelineCatalog::document('lineamiento-educacion-distancia-cap16');

    expect($copy->official)->toBeFalse()
        ->and($copy->isUnofficialCopy())->toBeTrue()
        ->and(GuidelineCatalog::document('lineamiento-evaluacion-acreditacion-2010')->validity)->toBe(GuidelineValidity::Superseded)
        ->and(GuidelineCatalog::document('lineamiento-evaluacion-acreditacion-2010')->supersededBy)->toBe('manual-lineamientos-tecnm-2015');
});

it('V2: la evidencia de vigencia está en lenguaje para usuarios, sin notas internas de la investigación', function () {
    $internal = '/\b(curl|403|cloudflare|user-?agent|pdftotext|ocr|agentes?|scripts?|referer|webfetch|sha-?256|exif|memoria del proyecto)\b/i';
    $offenders = [];

    foreach (GuidelineCatalog::documents() as $document) {
        if (preg_match($internal, $document->evidence, $found) === 1) {
            $offenders[$document->slug] = $found[1];
        }
    }

    expect($offenders)->toBe([]);
});
