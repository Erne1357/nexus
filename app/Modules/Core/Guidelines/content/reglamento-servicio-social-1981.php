<?php

return [
    'slug' => 'reglamento-servicio-social-1981',
    'title' => 'Reglamento para la prestación del servicio social de los estudiantes de instituciones de educación superior (DOF 30-03-1981)',
    'issuer' => 'Presidencia de la República (DOF) / copia en sitio SEP',
    'url' => 'https://educacionbasica.sep.gob.mx/wp-content/uploads/2022/06/reglamento_servicio_social-1.pdf',
    'official' => true,
    'date' => '1981-03-30',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'No se halló un reglamento que lo sustituya ni reformas. El 70 % de créditos no está aquí sino en el procedimiento TecNM-VI-PO-002 y en el capítulo 11 del Manual 2015.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Vinculación'],
    'topics' => ['servicio social'],
    'articles' => [
        [
            'ref' => 'art. 6',
            'title' => 'Integración del servicio social en los planes y programas',
            'quote' => 'La Secretaría de Educación Pública promoverá que las instituciones de educación superior de la República Mexicana integren a sus planes y programas académicos, las acciones correspondientes al servicio social de los estudiantes',
            'summary' => 'El servicio social debe formar parte del plan de estudios. Conviene modelarlo como componente del plan o retícula, con sus créditos y horas, y no como un trámite externo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'En Nexus el servicio social aparece dentro de la retícula del plan, con sus créditos, igual que una materia más, y no como un trámite aparte. Así se puede saber en qué punto del plan se puede cursar.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 9',
            'title' => 'Requisito de 70 % de créditos para iniciar el servicio social',
            'quote' => 'Para que el estudiante preste su servicio social deberá comprobar previamente haber cubierto, cuando menos un setenta por ciento de los créditos académicos previstos en el programa de estudios correspondiente. Dicha comprobación deberá proporcionarla la institución de educación superior donde el interesado esté cursando sus estudios.',
            'summary' => 'Regla de elegibilidad: créditos aprobados / créditos totales del plan >= 0.70 para poder iniciar el servicio social. Nexus debe calcular el porcentaje a partir de la retícula y el kárdex del plan del alumno y emitir la comprobación (la institución debe proporcionarla). Los créditos totales salen del plan vigente del alumno.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus calcula el porcentaje de créditos aprobados contra el total del plan y no deja ver como cursable el servicio social antes del 70 %, como pide el reglamento. Todavía no genera el documento de comprobación.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
    ],
];
