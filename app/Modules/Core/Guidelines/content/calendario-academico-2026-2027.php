<?php

return [
    'slug' => 'calendario-academico-2026-2027',
    'title' => 'Calendario Académico 2026-2027 del TecNM',
    'issuer' => 'TecNM',
    'url' => 'https://www.tecnm.mx/pdf/Calendario_Academico_TecNM_2026_2027.pdf?a=2',
    'official' => true,
    'date' => '2026-07',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Se probaron las direcciones publicadas del calendario y todas entregan el mismo archivo, así que no hay una versión corregida. TecNM Virtual enlaza solo el calendario 2025-2026. El PDF se generó el 13 de julio de 2026 y es una imagen de una hoja de cálculo, por lo que se revisa a la vista.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica', 'Servicios Escolares', 'Planeación'],
    'topics' => ['calendario académico', 'periodo', 'inicio y fin de clases', 'inscripciones', 'reinscripciones'],
    'articles' => [
        [
            'ref' => 'Agosto-Diciembre 2026: inicio y fin de clases',
            'title' => 'Inicio y fin de clases ago-dic 2026',
            'quote' => '24 de agosto — Inicio de clases; 11 de diciembre — Fin de clases',
            'summary' => 'Periodo lectivo Ago-Dic 2026: lunes 24 ago a viernes 11 dic 2026. Los horarios y sesiones deben caer en este rango, excluyendo inhábiles.',
            'applications' => [
                [
                    'rules' => ['TP-01', 'TP-03'],
                    'explanation' => 'Los periodos del ciclo 2026-2027 usan las fechas oficiales; las fechas fijas por sufijo son respaldo de los años sin calendario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Enero-Junio 2027: inicio de clases',
            'title' => 'Inicio de clases ene-jun 2027',
            'quote' => '25 de enero — Inicio de clases',
            'summary' => 'El periodo Ene-Jun 2027 inicia el lunes 25 ene 2027; es la fecha de arranque de horarios.',
            'applications' => [
                [
                    'rules' => ['TP-01', 'TP-03'],
                    'explanation' => 'Los periodos del ciclo 2026-2027 usan las fechas oficiales; las fechas fijas por sufijo son respaldo de los años sin calendario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Enero-Junio 2027: fin de clases',
            'title' => 'Fin de clases ene-jun 2027',
            'quote' => '28 de mayo — Fin de clases',
            'summary' => 'Último día de clases Ene-Jun 2027: viernes 28 may 2027.',
            'applications' => [
                [
                    'rules' => ['TP-01', 'TP-03'],
                    'explanation' => 'Los periodos del ciclo 2026-2027 usan las fechas oficiales; las fechas fijas por sufijo son respaldo de los años sin calendario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
