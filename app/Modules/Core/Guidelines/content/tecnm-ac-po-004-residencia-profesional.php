<?php

return [
    'slug' => 'tecnm-ac-po-004-residencia-profesional',
    'title' => 'TecNM-AC-PO-004 Operación y Acreditación de las Residencias Profesionales por competencias (Rev. 0)',
    'issuer' => 'TecNM SGC',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-AC-PO-004.pdf',
    'official' => true,
    'date' => 'Rev. 0',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Aparece en la página del Sistema de Gestión de la Calidad del TecNM el 14 de diciembre de 2026, sin revisión posterior. La residencia vale 10 créditos y se cursa una sola vez.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Vinculación', 'Departamentos Académicos'],
    'topics' => ['residencia profesional', 'créditos'],
    'articles' => [
        [
            'ref' => 'numeral 3.6.2',
            'title' => 'Horario del residente',
            'quote' => 'El horario diario de actividades del residente en el desarrollo de su proyecto lo establece la empresa, organismo o dependencia',
            'summary' => 'El horario de residencia lo fija la empresa y no entra al motor de horarios ni a salones del Instituto.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El horario de la residencia lo pone la empresa, por eso Nexus no abre grupos ni usa salones del Instituto para ella.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
