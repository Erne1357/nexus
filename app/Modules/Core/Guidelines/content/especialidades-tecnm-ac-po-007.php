<?php

return [
    'slug' => 'especialidades-tecnm-ac-po-007',
    'title' => 'Procedimiento para el Diseño y Desarrollo de Especialidades TecNM-AC-PO-007 Rev. O',
    'issuer' => 'TecNM, Dirección de Calidad (SGC)',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-AC-PO-007.pdf?archivo=01',
    'official' => true,
    'date' => '2017-03',
    'version' => 'Rev. O',
    'validity' => 'probable',
    'evidence' => 'Sigue publicado en el sitio de gestión de calidad del TecNM y no se halló una revisión posterior. La especialidad va de 25 a 35 créditos, de 1 a 3 por programa, se elige con 60 % de créditos, se evalúa cada 2 años y usa los formatos -01, -02 y -03.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['División de Estudios Profesionales', 'Departamentos Académicos'],
    'topics' => ['especialidades', 'créditos SATCA', 'retícula', '60% créditos'],
    'articles' => [
        [
            'ref' => 'numeral 3.1.3',
            'title' => 'Número de especialidades por programa',
            'quote' => 'La ORGANIZACIÓN deberá ofrecer al menos una especialidad y hasta un máximo de tres especialidades por programa educativo.',
            'summary' => 'Un plan o carrera tiene de 1 a 3 especialidades. Advertir si se superan 3 activas. El mínimo de 1 es un requisito institucional, no una restricción de captura.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus ya maneja de dos a tres especialidades por plan y deja desactivarlas sin perder historial, pero no avisa si un plan pasa de tres especialidades activas.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
        [
            'ref' => 'numeral 3.1.4',
            'title' => 'Congruencia con la carrera',
            'quote' => 'Todas las especialidades deberán corresponder con el objetivo y el perfil de egreso de la carrera para la cual se ofrezcan.',
            'summary' => 'Cada especialidad se liga a una o varias carreras o planes. No se asigna a una carrera ajena, salvo el caso de carrera afín del 3.2.5 g.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Cada especialidad nace dentro del plan de una carrera y no se puede asignar a otra, por eso siempre corresponde a la carrera que la ofrece.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 3.1.5',
            'title' => 'Elección de especialidad por el estudiante',
            'quote' => 'La especialidad debe ser elegida por el estudiante a partir de haber acreditado el 60% de créditos del plan de estudio correspondiente.',
            'summary' => 'Solo se permite registrar o elegir especialidad si el alumno tiene al menos 60% de créditos acreditados del plan. Es una regla de inscripción y de kárdex.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Un alumno no ve disponibles las materias de especialidad hasta que lleva el 60% de los créditos de su plan, como pide el TecNM. Su especialidad se deduce de las materias que cursa.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 3.2.5 e-f',
            'title' => 'Estructura curricular de la especialidad y retícula',
            'quote' => 'Elaboración de la estructura curricular de la especialidad, considerando su integración con la parte genérica de la carrera, debiendo utilizar el Formato de Retícula Oficial del Plan de Estudio TecNM-AC-PO-007-01 y el Formato de Programa de Estudio de asignatura de Especialidad TecNM-AC-PO-007-02.',
            'summary' => 'La retícula incluye las asignaturas de especialidad integradas a la parte genérica, con sus créditos dentro del rango del 3.1.1. Los formatos -01 y -02 son los registros oficiales de retícula y programa. Nexus debe poder generar o reflejar esa retícula.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'La retícula de Nexus ya junta el tronco común con las materias de cada especialidad y se puede corregir en la revisión de planes. Todavía no emite los formatos oficiales -01 y -02.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
        [
            'ref' => 'numeral 3.5.1 y 3.5.2',
            'title' => 'Cancelación y ampliación de vigencia',
            'quote' => 'La ampliación de vigencia de una especialidad se autorizará solamente por un año, siempre que se justifique plenamente que las condiciones que limitaron su vigencia han evolucionado',
            'summary' => 'La ampliación de vigencia es de un solo año. El Departamento Académico puede pedir la cancelación antes de que termine la vigencia, con base en la evaluación. Una especialidad cancelada o vencida deja de ofertarse sin borrar el historial. Los alumnos que la cursaron conservan su registro.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Al desactivar una especialidad, Nexus conserva su historial y el avance de los alumnos, como pide el TecNM. No maneja la ampliación de un año ni la solicitud formal de cancelación.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
    ],
];
