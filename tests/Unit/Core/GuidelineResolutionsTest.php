<?php

use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Guidelines\GuidelineVerdict;

function guidelineApplicationWith(string $articleId, string $rule): ?object
{
    $article = GuidelineCatalog::article($articleId);

    foreach ($article?->applications ?? [] as $application) {
        if (in_array($rule, $application->rules, true)) {
            return $application;
        }
    }

    return null;
}

beforeEach(fn () => GuidelineCatalog::flush());

it('A1: el art. 147 registra la excepción aprobada por el ITCJ del 26 de noviembre para HC-08', function () {
    $application = guidelineApplicationWith('reglamento-docente-tecnm#art-147', 'HC-08');

    expect($application)->not->toBeNull()
        ->and($application->verdict)->toBe(GuidelineVerdict::ApprovedException)
        ->and($application->decidedOn)->toBe('2026-11-26');
});

it('A2: el art. 147 liga PL-04 y SEL-05 al honorario solo de asignatura', function () {
    $application = guidelineApplicationWith('reglamento-docente-tecnm#art-147', 'PL-04');

    expect($application)->not->toBeNull()
        ->and($application->rules)->toContain('SEL-05')
        ->and($application->explanation)->toContain('asignatura')
        ->and($application->explanation)->not->toContain('honorarios por autorizar')
        ->and($application->verdict)->toBe(GuidelineVerdict::Complies);
});

it('A3: los arts. 13 y 155 ligan PL-05 y avisan sin bloquear', function () {
    foreach (['reglamento-docente-tecnm#art-13', 'reglamento-docente-tecnm#art-155'] as $id) {
        expect(guidelineApplicationWith($id, 'PL-05'))->not->toBeNull()
            ->and(guidelineApplicationWith($id, 'PL-05')->verdict)->toBe(GuidelineVerdict::Complies);
    }
});

it('A4: el art. 157 registra la excepción por convenio para el sábado', function () {
    $application = guidelineApplicationWith('reglamento-docente-tecnm#art-157', 'PS-01');

    expect($application)->not->toBeNull()
        ->and($application->rules)->toContain('MS2')
        ->and($application->verdict)->toBe(GuidelineVerdict::ApprovedException);
});

it('A5: la circular M00/045/2024 registra MS7 como excepción documentada a revisar en la fase 10', function () {
    $application = guidelineApplicationWith('circular-045-2024-regularizacion-modalidades#circular-m00-045-2024-tabla-de-criterios', 'MS7');

    expect($application)->not->toBeNull()
        ->and($application->verdict)->toBe(GuidelineVerdict::ApprovedException)
        ->and($application->decision)->toContain('fase 10');
});

it('A6: el calendario 2026-2027 liga TP-01 y TP-03 y cita 24 de agosto, 25 de enero y 28 de mayo', function () {
    $citas = [
        'calendario-academico-2026-2027#agosto-diciembre-2026-inicio-y-fin-de-clases' => '24 de agosto',
        'calendario-academico-2026-2027#enero-junio-2027-inicio-de-clases' => '25 de enero',
        'calendario-academico-2026-2027#enero-junio-2027-fin-de-clases' => '28 de mayo',
    ];

    foreach ($citas as $id => $fecha) {
        expect(GuidelineCatalog::article($id)->quote)->toContain($fecha)
            ->and(guidelineApplicationWith($id, 'TP-01')->rules)->toContain('TP-03');
    }
});

it('A7: el aviso de privacidad registra la foto como finalidad de identificación', function () {
    $application = guidelineApplicationWith('aviso-privacidad-tecnm-2026#seccion-2-finalidades-identificacion-con-fotografia', 'AC-22');

    expect($application)->not->toBeNull()
        ->and($application->rules)->toContain('CO-03')
        ->and($application->verdict)->toBe(GuidelineVerdict::ApprovedException);
});

it('C6: los arts. 155 y 156 quedan por revisar con su issue para HC-24', function () {
    foreach (['reglamento-docente-tecnm#art-155', 'reglamento-docente-tecnm#art-156'] as $id) {
        $application = guidelineApplicationWith($id, 'HC-24');

        expect($application->verdict)->toBe(GuidelineVerdict::ToReview)
            ->and($application->issue)->toBeInt()->toBeGreaterThan(0);
    }
});

it('el reglamento docente es oficial, de vigencia probable y verificado el 14 de diciembre de 2026', function () {
    $document = GuidelineCatalog::document('reglamento-docente-tecnm');

    expect($document->official)->toBeTrue()
        ->and($document->validity->value)->toBe('probable')
        ->and($document->verifiedOn)->toBe('2026-12-14');
});

it('el art. 147 es citable como candado: documento oficial y no sustituido', function () {
    expect(GuidelineCatalog::documentOf('reglamento-docente-tecnm#art-147')->validity->isCitable())->toBeTrue();
});

it('los nueve documentos de frente están en el catálogo con artículos de ids únicos', function () {
    $documents = GuidelineCatalog::documents();

    $slugs = array_map(fn ($document) => $document->slug, $documents);

    expect($slugs)->toContain(
        'reglamento-docente-tecnm',
        'manual-lineamientos-tecnm-2015',
        'calendario-academico-2026-2027',
        'circular-045-2024-regularizacion-modalidades',
        'aviso-privacidad-tecnm-2026',
        'lgpdppso-2025',
        'lineamiento-edd-2026',
        'criterios-compactacion-plazas-tecnm',
        'reglamento-estudiantes-tecnm',
    );

    foreach ($documents as $document) {
        $ids = array_map(fn ($article) => $article->id, $document->articles);

        expect($ids)->toBe(array_values(array_unique($ids)));
    }
});
