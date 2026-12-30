<?php

use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Guidelines\GuidelineValidity;
use App\Modules\Core\Guidelines\GuidelineVerdict;

/*
| Tarea 1.210: el plan de lineamientos pendientes (docs/plan/lineamientos-pendientes.md) y el catálogo en código no se
| separan. Un artículo que deja de estar pendiente sale del plan; uno nuevo sin cubrir entra al plan con su issue. Los
| documentos sustituidos no cuentan: sus artículos ya no se aplican.
*/

beforeEach(fn () => GuidelineCatalog::flush());

/** @return list<string> */
function pendingPlanIds(): array
{
    preg_match_all('/`([a-z0-9-]+#[a-z0-9-]+)`/', (string) file_get_contents(__DIR__.'/../../../docs/plan/lineamientos-pendientes.md'), $found);

    return $found[1];
}

/** @return list<string> */
function pendingCatalogIds(): array
{
    $ids = [];

    foreach (GuidelineCatalog::documents() as $document) {
        if ($document->validity === GuidelineValidity::Superseded) {
            continue;
        }

        foreach ($document->articles as $article) {
            if ($article->isPending()) {
                $ids[] = $article->id;
            }
        }
    }

    return $ids;
}

it('un artículo está pendiente si alguna aplicación no lo cubre o está por revisar, o si no tiene ninguna', function () {
    expect(GuidelineCatalog::article('reglamento-docente-tecnm#art-14')->isPending())->toBeTrue()
        ->and(GuidelineCatalog::article('reglamento-docente-tecnm#art-155')->isPending())->toBeTrue()
        ->and(GuidelineCatalog::article('reglamento-docente-tecnm#art-154')->isPending())->toBeTrue()
        ->and(GuidelineCatalog::article('reglamento-docente-tecnm#art-147')->isPending())->toBeFalse()
        ->and(GuidelineCatalog::article('reglamento-docente-tecnm#art-13')->isPending())->toBeFalse();
});

it('el plan lista cada artículo pendiente del catálogo una sola vez y nada más', function () {
    $plan = pendingPlanIds();
    $catalog = pendingCatalogIds();

    expect(array_count_values($plan))->each->toBe(1)
        ->and(array_values(array_diff($catalog, $plan)))->toBe([])
        ->and(array_values(array_diff($plan, $catalog)))->toBe([])
        ->and(count($catalog))->toBe(103);
});

it('toda aplicación no cubierta o por revisar de un documento vigente trae el issue que le da seguimiento', function () {
    foreach (GuidelineCatalog::documents() as $document) {
        if ($document->validity === GuidelineValidity::Superseded) {
            continue;
        }

        foreach ($document->articles as $article) {
            foreach ($article->applications as $application) {
                if (in_array($application->verdict, [GuidelineVerdict::NotCovered, GuidelineVerdict::ToReview], true)) {
                    expect($application->issue)->toBeInt()->toBeGreaterThan(0, "{$article->id} sin issue");
                }
            }
        }
    }
});
