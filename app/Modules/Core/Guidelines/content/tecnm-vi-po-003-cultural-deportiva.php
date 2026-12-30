<?php

return [
    'slug' => 'tecnm-vi-po-003-cultural-deportiva',
    'title' => 'TecNM-VI-PO-003 Promoción Cultural y Deportiva (Rev. 0)',
    'issuer' => 'TecNM SGC',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-VI-PO-003.pdf',
    'official' => true,
    'date' => 'Rev. 0',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Aparece en la página del Sistema de Gestión de la Calidad del TecNM el 14 de diciembre de 2026.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Actividades Extraescolares'],
    'topics' => ['actividades extraescolares'],
    'articles' => [
        [
            'ref' => 'numeral 2 (Alcance)',
            'title' => 'Departamento responsable',
            'quote' => 'Aplica a la Promoción de las Actividades Culturales y Deportivas de los Institutos Tecnológicos [...], coordinadas por el Departamento de Actividades Extraescolares.',
            'summary' => 'Las actividades culturales y deportivas dependen del Departamento de Actividades Extraescolares. Nexus debe tener ese departamento y sus oficinas de promoción cultural y deportiva en la organización.',
            'applications' => [
                [
                    'rules' => ['AZ-S1'],
                    'explanation' => 'Nexus ya tiene el Departamento de Actividades Extraescolares en el organigrama, tomado del organigrama oficial del ITCJ. Las oficinas de promoción cultural y deportiva todavía no están dadas de alta, pero el sistema permite agregarlas como oficinas bajo ese departamento.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 7 (Registros)',
            'title' => 'Retención de registros',
            'quote' => 'Constancia de cumplimiento de actividades complementarias. Permanente. Departamento de Actividades Extraescolares. TecNM-VI-PO-003-05',
            'summary' => 'Participantes, informe, resultados y evaluación se conservan 1 año. La constancia de cumplimiento se conserva de forma permanente. Nexus no debe borrar las constancias. Se aplica el criterio de no borrar registros.',
            'applications' => [
                [
                    'rules' => ['AZ-S1'],
                    'explanation' => 'Nexus no borra registros: los desactiva, y la bitácora nunca se edita. Eso es compatible con conservar las constancias de forma permanente, como pide el lineamiento. Las constancias en sí aún no se guardan en Nexus.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
    ],
];
