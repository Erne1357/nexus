<?php

return [
    'slug' => 'tecnm-vi-po-002-servicio-social',
    'title' => 'TecNM-VI-PO-002 Servicio Social con enfoque por competencias (Rev. 0)',
    'issuer' => 'TecNM SGC',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-VI-PO-002.pdf',
    'official' => true,
    'date' => 'Rev. 0',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Aparece en la página del Sistema de Gestión de la Calidad el 14 de diciembre de 2026. Respalda el 70 % de créditos aprobados (con curso de inducción) y los 10 créditos del servicio social.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Vinculación'],
    'topics' => ['servicio social', '70% de créditos', 'créditos'],
    'articles' => [
        [
            'ref' => 'numeral 3.2',
            'title' => 'Suplencia cuando no hay titular de área',
            'quote' => 'En el caso de que el Instituto Tecnológico no cuente con titular de área, la actividad será responsabilidad de la persona designada por la autoridad pertinente.',
            'summary' => 'El responsable del servicio social puede ser una persona designada si no hay titular. El nombramiento o puesto activo debe poder asignarse por designación.',
            'applications' => [
                [
                    'rules' => ['AZ-02'],
                    'explanation' => 'En Nexus los puestos se asignan por nombramiento, así que si no hay titular se puede designar a otra persona para cubrir la función.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
