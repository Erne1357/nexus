<?php

return [
    'slug' => 'demo-doc',
    'title' => 'Documento de demostración',
    'issuer' => 'TecNM',
    'url' => 'https://example.test/demo.pdf',
    'official' => true,
    'date' => '2008-02-14',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Documento ficticio para pruebas.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Recursos Humanos'],
    'topics' => ['carga'],
    'articles' => [
        [
            'ref' => 'art. 147',
            'title' => 'Horas frente a grupo',
            'quote' => 'Cita breve.',
            'summary' => 'Resumen llano.',
            'applications' => [
                ['rules' => ['HC-08'], 'explanation' => 'Excepción.', 'verdict' => 'approved_exception', 'decided_on' => '2026-11-26', 'decision' => 'Se avisa y se deja pasar.'],
                ['rules' => ['PL-04'], 'explanation' => 'Cumple.', 'verdict' => 'complies'],
            ],
        ],
    ],
];
