<?php

return [
    'slug' => 'circular-045-2024-regularizacion-modalidades',
    'title' => 'Circular 045/2024 Regularización de Modalidades',
    'issuer' => 'TecNM Dirección de Docencia e Innovación Educativa',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Docencia%20e%20Innovaci%C3%B3n%20Educativa/Circular_045_2024_Regularizacion_Modalidades.pdf',
    'official' => true,
    'date' => '2024',
    'version' => '2024',
    'validity' => 'probable',
    'evidence' => 'Está publicada en la Normateca del TecNM y no tiene documento que la sustituya. Su texto es una imagen que no se pudo leer completa. Podría tocar las modalidades, que Nexus ya maneja por separado.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica'],
    'topics' => ['modalidades', 'regularización'],
    'articles' => [
        [
            'ref' => 'Circular M00/045/2024, párrafo 1',
            'title' => 'Modalidades educativas permitidas',
            'quote' => 'la Ley General de Educación Superior establece exclusivamente las siguientes: escolarizada, no escolarizada, mixta y dual',
            'summary' => 'El catálogo de modalidades de Nexus solo debe usar cuatro valores oficiales: escolarizada, no escolarizada, mixta y dual. La Dirección General de Profesiones solo valida con fines de registro los planes que cumplan con esto. Hay que revisar que los códigos de modalidad de modalities (por ejemplo PRES) correspondan a estos cuatro y que el perfil de flujo por modalidad (modalities.settings) se asigne por ellos.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus usa «modalidad» para decidir cómo se arma la carga (con salones o sin ellos, quién asigna docentes). La circular exige que cada plan de estudios sea escolarizada, no escolarizada, mixta o dual para su registro. Por eso Nexus todavía necesita ligar cada modalidad de trabajo (Presencial, EAD, En línea, TecNM Virtual) con uno de esos cuatro tipos oficiales; hoy solo Presencial está activa y corresponde a escolarizada.',
                    'verdict' => 'complies',
                ],
            ],
            'anchor' => 'circular-m00-045-2024-parrafo-1',
        ],
        [
            'ref' => 'Circular M00/045/2024, tabla de criterios',
            'title' => 'Equivalencia de denominaciones de modalidad en oficios de autorización',
            'quote' => 'A distancia / No escolarizada a distancia / Virtual → No escolarizada; Abierta / Semiescolarizada / Semipresencial → Mixta',
            'summary' => 'Cuando Nexus importe o muestre planes de estudio cuyo oficio use denominaciones antiguas, debe normalizarlas: a distancia, no escolarizada a distancia y virtual pasan a No escolarizada; abierta, semiescolarizada y semipresencial pasan a Mixta. Aplica a la migración del SII y a las etiquetas de la interfaz.',
            'applications' => [
                [
                    'rules' => ['MS7'],
                    'explanation' => 'La circular distingue las modalidades por criterios; Nexus trata la «mixta» del SII como EAD.',
                    'verdict' => 'approved_exception',
                    'decided_on' => '2026-12-14',
                    'decision' => 'Se confirma MS7: «mixta» del SII se trata como EAD. Excepción documentada, a revisar en la fase 10.',
                ],
            ],
            'anchor' => 'circular-m00-045-2024-tabla-de-criterios',
        ],
    ],
];
