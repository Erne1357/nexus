<?php

// RC-01 a RC-06 y HC-24: la configuración de los choques debe estar documentada con su id.
it('RC-01 a RC-06 y HC-24 están documentados con su id', function () {
    $doc = file_get_contents(base_path('docs/dominio/reglas-de-negocio.md'));

    foreach (['RC-01', 'RC-02', 'RC-03', 'RC-04', 'RC-05', 'RC-06', 'HC-24'] as $id) {
        expect(str_contains($doc, "| {$id} |"))->toBeTrue("Falta {$id} en reglas-de-negocio.md");
    }
});
