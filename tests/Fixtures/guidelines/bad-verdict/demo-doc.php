<?php

return [
    'slug' => 'demo-doc',
    'title' => 'Documento con veredicto incompleto',
    'issuer' => 'TecNM',
    'url' => 'https://example.test/demo.pdf',
    'official' => true,
    'date' => '2008-02-14',
    'validity' => 'probable',
    'evidence' => 'Ficticio.',
    'verified_on' => '2026-12-14',
    'departments' => ['Recursos Humanos'],
    'articles' => [
        [
            'ref' => 'art. 1',
            'title' => 'T',
            'quote' => 'C',
            'summary' => 'S',
            'applications' => [
                ['rules' => ['HC-08'], 'explanation' => 'Sin fecha ni decisión.', 'verdict' => 'approved_exception'],
            ],
        ],
    ],
];
