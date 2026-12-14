<?php

return [
    'slug' => 'lineamiento-movilidad-estudiantil-2010',
    'title' => 'Lineamiento para la Movilidad Estudiantil (versión 1, planes 2009-2010)',
    'issuer' => 'TecNM / DGEST Docencia',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Docencia%20e%20Innovaci%C3%B3n%20Educativa/Lineamientos%20Acad%C3%A9mico-Administrativos%20versi%C3%B3n%201%20para%20los%20planes%202009-2010/Lineamiento_para_la_Movilidad_Estudiantil.pdf',
    'official' => true,
    'date' => '2010-09',
    'version' => 'v1 2010',
    'validity' => 'superseded',
    'evidence' => 'Sustituido por el capítulo de movilidad del Manual 2015.',
    'verified_on' => '2026-12-14',
    'superseded_by' => 'manual-lineamientos-tecnm-2015',
    'departments' => ['Servicios Escolares', 'Vinculación'],
    'topics' => ['movilidad estudiantil'],
    'articles' => [
        [
            'ref' => 'numeral 1 (Propósito)',
            'title' => 'Definición y duración máxima de la movilidad',
            'quote' => 'movimiento que realizan los estudiantes ... para ir a cursar asignaturas y realizar actividades académicas a otra Institución de Educación Superior (IES) ... hasta por un periodo de tres semestres alternados o consecutivos, sin dejar de estar adscrito al Tecnológico origen, y con el compromiso de regresar.',
            'summary' => 'El alumno en movilidad conserva su adscripción y estatus vigente en el ITCJ; Nexus debe modelar la movilidad como un periodo externo (máx. 3 semestres, alternados o consecutivos) sin darlo de baja, y acreditar asignaturas cursadas fuera.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus todavía no registra periodos de movilidad. Mientras el alumno esté en otra institución, sigue siendo alumno del ITCJ; falta un registro que diga cuándo salió y cuántos semestres lleva (máximo tres).',
                    'verdict' => 'not_covered',
                ],
            ],
        ],
        [
            'ref' => 'numeral 1 (Propósito, párr. 2)',
            'title' => 'Finalidad: acreditación de lo cursado en movilidad',
            'quote' => 'Tiene como finalidad acreditar las asignaturas cursadas en movilidad ... así como el reconocimiento de actividades académicas realizadas fuera de la institución.',
            'summary' => 'El kárdex debe poder registrar asignaturas acreditadas por movilidad y actividades académicas reconocidas, con origen externo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El kárdex ya sabe guardar una materia como acreditada sin calificación, como se hace con las convalidaciones. Lo que no tiene aún es marcar que vino de otra institución ni registrar actividades académicas.',
                    'verdict' => 'not_covered',
                ],
            ],
        ],
    ],
];
