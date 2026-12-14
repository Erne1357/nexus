<?php

use App\Modules\Core\Guidelines\GuidelineArticle;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Guidelines\GuidelineValidity;
use App\Modules\Core\Guidelines\GuidelineVerdict;

/** @param array<string, mixed> $override */
function guidelineDocWith(array $override): string
{
    $dir = sys_get_temp_dir().'/guidelines-'.bin2hex(random_bytes(4));
    mkdir($dir);

    $doc = array_replace(require dirname(__DIR__, 3).'/tests/Fixtures/guidelines/ok/demo-doc.php', $override);
    file_put_contents($dir.'/demo-doc.php', '<?php return '.var_export($doc, true).';');

    return $dir;
}

/** @param array<string, mixed> $article */
function guidelineArticle(array $article = []): array
{
    return array_replace(['ref' => 'art. 1', 'title' => 'T', 'quote' => 'C', 'summary' => 'S', 'applications' => []], $article);
}

it('carga un documento con sus artículos y aplicaciones desde un archivo de contenido', function () {
    $documents = GuidelineCatalog::load(dirname(__DIR__, 3).'/tests/Fixtures/guidelines/ok');

    expect($documents[0]->articles[0]->id)->toBe('demo-doc#art-147')
        ->and($documents[0]->articles[0]->verdict())->toBe(GuidelineVerdict::ApprovedException)
        ->and($documents[0]->validity)->toBe(GuidelineValidity::Probable);
});

it('construye el ancla de un artículo a partir de su referencia', function (string $ref, string $anchor) {
    expect(GuidelineArticle::anchor($ref))->toBe($anchor);
})->with([
    ['art. 147', 'art-147'],
    ['numeral 5.4.2.2', 'numeral-5-4-2-2'],
    ['Sección 2, Finalidades (identificación con fotografía)', 'seccion-2-finalidades-identificacion-con-fotografia'],
]);

it('rechaza una cita de más de 500 caracteres', function () {
    $dir = guidelineDocWith(['articles' => [guidelineArticle(['quote' => str_repeat('á', 501)])]]);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc');
});

it('rechaza una excepción aprobada sin fecha ni decisión', function () {
    expect(fn () => GuidelineCatalog::load(dirname(__DIR__, 3).'/tests/Fixtures/guidelines/bad-verdict'))
        ->toThrow(InvalidArgumentException::class, 'demo-doc');
});

it('rechaza un «por revisar» sin issue', function () {
    $dir = guidelineDocWith(['articles' => [guidelineArticle(['applications' => [
        ['rules' => ['HC-24'], 'explanation' => 'x', 'verdict' => 'to_review'],
    ]])]]);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc');
});

it('rechaza un departamento fuera del vocabulario del ITCJ', function () {
    $dir = guidelineDocWith(['departments' => ['Departamento Inventado']]);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc');
});

it('rechaza un artículo repetido', function () {
    $dir = guidelineDocWith(['articles' => [guidelineArticle(), guidelineArticle()]]);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc');
});

it('rechaza un artículo de un documento sustituido sin documento que lo sustituya', function () {
    $dir = guidelineDocWith(['validity' => 'superseded', 'articles' => [guidelineArticle()]]);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc');
});

it('mapea la vigencia de la investigación a GuidelineValidity y solo la confirmada o probable es citable', function () {
    expect(GuidelineValidity::fromResearch('probablemente_vigente'))->toBe(GuidelineValidity::Probable)
        ->and(GuidelineValidity::Probable->isCitable())->toBeTrue()
        ->and(GuidelineValidity::fromResearch('vigente_confirmada')->isCitable())->toBeTrue()
        ->and(GuidelineValidity::fromResearch('sustituido'))->toBe(GuidelineValidity::Superseded)
        ->and(GuidelineValidity::Superseded->isCitable())->toBeFalse()
        ->and(GuidelineValidity::fromResearch('dudosa'))->toBe(GuidelineValidity::Doubtful)
        ->and(GuidelineValidity::Doubtful->isCitable())->toBeFalse();
});

it('rechaza un veredicto desconocido con el slug y la referencia', function () {
    $dir = guidelineDocWith(['articles' => [guidelineArticle(['applications' => [
        ['rules' => ['HC-24'], 'explanation' => 'x', 'verdict' => 'inventado'],
    ]])]]);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc art. 1: veredicto desconocido');
});

it('rechaza una vigencia desconocida con el slug', function () {
    $dir = guidelineDocWith(['validity' => 'inventada']);

    expect(fn () => GuidelineCatalog::load($dir))->toThrow(InvalidArgumentException::class, 'demo-doc: vigencia desconocida');
});

it('consulta el catálogo sobre el fixture: articlesForRule, article, document y documentOf', function () {
    GuidelineCatalog::useDirectory(dirname(__DIR__, 3).'/tests/Fixtures/guidelines/ok');

    try {
        $found = GuidelineCatalog::articlesForRule('HC-08');

        expect($found)->toHaveCount(1)
            ->and($found[0]->id)->toBe('demo-doc#art-147')
            ->and(GuidelineCatalog::articlesForRule('HC-99'))->toBe([])
            ->and(GuidelineCatalog::article('demo-doc#art-147')?->ref)->toBe('art. 147')
            ->and(GuidelineCatalog::document('demo-doc')?->slug)->toBe('demo-doc')
            ->and(GuidelineCatalog::documentOf('demo-doc#art-147')?->slug)->toBe('demo-doc')
            ->and(GuidelineCatalog::documentOf('demo-doc#nope'))->toBeNull();
    } finally {
        GuidelineCatalog::flush();
    }
});

it('GuidelineCatalog::article devuelve null para un id que no existe', function () {
    GuidelineCatalog::flush();

    expect(GuidelineCatalog::article('no-existe#art-1'))->toBeNull()
        ->and(GuidelineCatalog::documentOf('no-existe#art-1'))->toBeNull()
        ->and(GuidelineCatalog::articlesForRule('HC-99'))->toBe([]);
});
