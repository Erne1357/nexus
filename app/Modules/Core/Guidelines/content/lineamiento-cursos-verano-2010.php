<?php

return [
    'slug' => 'lineamiento-cursos-verano-2010',
    'title' => 'Lineamiento para la Operación de Cursos de Verano (2011) + circular',
    'issuer' => 'TecNM / DGEST Docencia',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Docencia%20e%20Innovaci%C3%B3n%20Educativa/Lineamientos%20Acad%C3%A9mico-Administrativos%20versi%C3%B3n%201%20para%20los%20planes%202009-2010/Lineamiento_para_la_Operacion_de_Cursos_de_Verano.zip',
    'official' => true,
    'date' => '2011-08',
    'version' => 'v1 2010/2011',
    'validity' => 'superseded',
    'evidence' => 'Sustituido por el capítulo de cursos de verano del Manual 2015. Archivos extraídos en la misma carpeta junto al ZIP.',
    'verified_on' => '2026-12-14',
    'superseded_by' => 'manual-lineamientos-tecnm-2015',
    'departments' => ['Servicios Escolares'],
    'topics' => ['cursos de verano'],
    'articles' => [
        [
            'ref' => 'numeral 4.1.3',
            'title' => 'Programación y autorización',
            'quote' => 'La programación de las asignaturas será realizada por la División de Estudios Profesionales o equivalente, en coordinación con los Departamentos Académicos involucrados y autorizadas por la Subdirección Académica',
            'summary' => 'Flujo de programación: la División propone con los departamentos y la Subdirección autoriza. Esto es un paso de aprobación en la oferta de verano.',
            'applications' => [
                [
                    'rules' => ['HC-15'],
                    'explanation' => 'Nexus ya tiene el paso de propuesta por departamentos y autorización de Subdirección, configurable por modalidad. Falta aplicarlo a una oferta de verano.',
                    'verdict' => 'not_covered',
                ],
            ],
        ],
    ],
];
