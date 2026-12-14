<?php

// RC-01 a RC-06 y HC-24: la configuración de los choques debe estar documentada con su id.
function ruleConfigDoc(string $path): string
{
    return file_get_contents(base_path($path));
}

it('RC-01 a RC-06 y HC-24 están documentados con su id', function () {
    $doc = ruleConfigDoc('docs/dominio/reglas-de-negocio.md');

    foreach (['RC-01', 'RC-02', 'RC-03', 'RC-04', 'RC-05', 'RC-06', 'HC-24'] as $id) {
        expect(str_contains($doc, "| {$id} |"))->toBeTrue("Falta {$id} en reglas-de-negocio.md");
    }
});

it('HC-03 y HC-12 anotan que su texto cambia tras 1.178', function () {
    $doc = ruleConfigDoc('docs/dominio/reglas-de-negocio.md');

    foreach (['HC-03', 'HC-12'] as $id) {
        $line = collect(explode("\n", $doc))->first(fn ($l) => str_starts_with($l, "| {$id} |"));

        expect($line)->not->toBeNull()
            ->and(str_contains($line, 'vigente tras 1.178'))->toBeTrue("Falta la nota de 1.178 en {$id}");
    }
});

it('el ADR-0043, el modelo de datos, el glosario y el plan reflejan la configuración de choques', function () {
    expect(file_exists(base_path('docs/decisiones/0043-configuracion-de-los-choques-del-motor.md')))->toBeTrue()
        ->and(str_contains(ruleConfigDoc('docs/decisiones/README.md'), '[0043]'))->toBeTrue()
        ->and(str_contains(ruleConfigDoc('docs/dominio/modelo-de-datos.md'), '`rule_settings`'))->toBeTrue()
        ->and(str_contains(ruleConfigDoc('docs/dominio/glosario.md'), '`RuleState`'))->toBeTrue()
        ->and(str_contains(ruleConfigDoc('docs/dominio/glosario.md'), '`ConflictRuleLock`'))->toBeTrue();

    $plan = ruleConfigDoc('docs/plan/fase-1-catalogos-importacion.md');

    foreach (range(177, 194) as $n) {
        expect(str_contains($plan, "| 1.{$n} "))->toBeTrue("Falta la fila 1.{$n} en el plan");
    }
});
