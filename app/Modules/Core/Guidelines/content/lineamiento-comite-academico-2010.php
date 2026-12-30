<?php

return [
    'slug' => 'lineamiento-comite-academico-2010',
    'title' => 'Lineamiento para la Operación del Comité Académico (planes 2009-2010)',
    'issuer' => 'TecNM / DGEST',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Docencia e Innovación Educativa/Lineamientos Académico-Administrativos versión 1 para los planes 2009-2010/Lineamiento_para_la_Operacin_del_Comit_Acadmico.pdf',
    'official' => true,
    'date' => '2010-08',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Está publicado en la Normateca del TecNM y aplica a los planes 2009-2010.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica'],
    'topics' => ['comité académico'],
    'articles' => [
        [
            'ref' => 'numeral 4.6.5',
            'title' => 'Servicios académicos: prerrequisitos, retícula, reingreso, titulación',
            'quote' => 'La incorporación y/o cancelación de prerrequisito de asignaturas con base a las competencias previas establecidas en los planes y programas de estudio. Analiza el documento de las recomendaciones al estudiante para el manejo de su retícula, en consideración al avance curricular... Las solicitudes de extensión de periodos para la culminación de la carrera. Solicitudes para la flexibilización de tiempos, estipulados en el proceso de obtención de Título. Solicitudes de estudiantes para reingreso…',
            'summary' => 'Prerrequisitos (líneas prerrequisito), recomendaciones sobre manejo de la retícula, extensión de plazo para terminar la carrera, flexibilización de tiempos de titulación y reingreso son excepciones que requieren recomendación del Comité y dictamen del Director. Nexus debe permitir registrar estas excepciones por alumno con número de dictamen, sin autoaprobarlas.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus aplica los prerrequisitos del plan al armar la retícula del alumno. Las excepciones que el Comité recomienda y el Director dictamina (reingreso, más tiempo para terminar) todavía no se registran en el sistema.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
                [
                    'rules' => [],
                    'explanation' => 'Si un docente no termina el curso, hoy no hay manera de nombrar en Nexus a quien evalúe sin tocar al titular. Está pendiente.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4.6.6',
            'title' => 'Calendario de cursos',
            'quote' => 'Sugiere ajustes e inclusión de eventos académicos al calendario de cursos con base en el calendario oficial y las necesidades institucionales.',
            'summary' => 'El Comité solo sugiere ajustes al calendario del periodo; el calendario oficial es la base y no se sustituye. En Nexus, los eventos académicos locales se agregan sobre el calendario oficial.',
            'applications' => [
                [
                    'rules' => ['TP-01', 'TP-03'],
                    'explanation' => 'Nexus parte del calendario oficial del periodo y los ajustes locales se anotan sobre él, igual que el Comité solo sugiere ajustes y no reemplaza el calendario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
