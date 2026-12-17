<?php

return [
    'slug' => 'circulares-actualizaciones-curriculares',
    'title' => 'Circulares de Actualizaciones Curriculares (planes 2009-2010)',
    'issuer' => 'TecNM, Docencia e Innovación Educativa',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Docencia%20e%20Innovaci%C3%B3n%20Educativa/Planes%20y%20Programas%20de%20Estudio%202009-2023/Circulares_Actualizaciones_Curriculares.pdf',
    'official' => true,
    'date' => '2017',
    'version' => '2017',
    'validity' => 'probable',
    'evidence' => 'Aparece en la Normateca vigente del TecNM. Es un documento escaneado y su contenido no se pudo verificar.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica'],
    'topics' => ['planes de estudio', 'retícula', 'actualización curricular'],
    'articles' => [
        [
            'ref' => 'Circulares 014/2016 y 023/2017, párrafo 2',
            'title' => 'Nombre, créditos y clave del plan no cambian',
            'quote' => 'esta actualización sustituye a la documentación anterior, considerando que el nombre y créditos de las asignaturas, así como el nombre y clave del plan de estudios no cambian.',
            'summary' => 'Las actualizaciones curriculares no alteran nombre ni créditos de asignaturas ni nombre y clave del plan; solo cambian contenidos. Nexus no debe crear un plan nuevo por estas actualizaciones; el catálogo de asignaturas conserva créditos y clave estables.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Una actualización de contenidos no cambia el nombre, la clave ni los créditos, y por eso Nexus conserva el mismo plan y las mismas materias. Solo se crea un plan nuevo cuando el Tec publica una retícula distinta.',
                    'verdict' => 'complies',
                ],
            ],
            'anchor' => 'circulares-014-2016-y-023-2017-parrafo-2',
        ],
        [
            'ref' => 'Circular 016 (31-ago-2010), párrafo 2',
            'title' => 'Solo carreras autorizadas por oficio pueden impartirse',
            'quote' => 'las carreras que estén debidamente autorizadas mediante oficio, son las únicas que deberán impartirse a partir de agosto del año en curso',
            'summary' => 'Una carrera/plan solo puede ofertarse (grupos, carga, inscripción) si está autorizada por oficio. Nexus debe registrar la autorización de cada carrera y bloquear la apertura de grupos de carreras sin ella.',
            'applications' => [
                [
                    'rules' => ['HC-13'],
                    'explanation' => 'Solo se abren grupos de carreras que el campus ofrece de forma activa; si una carrera no está habilitada, no se puede crear su grupo. Lo que falta es guardar el oficio de autorización que respalda esa habilitación.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
    ],
];
