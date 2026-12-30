<?php

return [
    'slug' => 'manual-procedimientos-tecnm',
    'title' => 'Manual de Procedimientos del Tecnológico Nacional de México (registrado SEP, oficio ago-2018)',
    'issuer' => 'TecNM Dirección de Planeación y Evaluación',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Planeación y Evaluación/Manual_de_Procedimientos_del_Tecnológico_Nacional_de_México_2.pdf',
    'official' => true,
    'date' => '2018-08',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Es el manual que enlaza la sección de personal del sitio del ITCJ y no se halló una versión posterior. El documento es una imagen sin texto, así que su contenido no se pudo leer completo.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Planeación'],
    'topics' => ['procedimientos', 'funciones por área'],
    'articles' => [
        [
            'ref' => 'M00-PR-01, Presentación y Responsabilidades (pdf 19-20)',
            'title' => 'Diseño y seguimiento curricular: definición de plan y programa de estudios',
            'quote' => 'Plan de estudios: Documento rector autorizado que contiene el listado de las asignaturas y los créditos de una carrera.',
            'summary' => 'El plan de estudios es un documento rector autorizado por el TecNM. Nexus debe tratar plan, retícula y créditos como datos de origen central, de solo lectura para el instituto. Los cambios entran solo con una autorización registrada, no por edición local. El plan y el programa de estudios son entidades distintas.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus separa el plan de estudios de las materias y guarda créditos y retícula. Hoy el personal autorizado puede corregir un plan con bitácora.',
                    'verdict' => 'complies',
                ],
                [
                    'rules' => [],
                    'explanation' => 'Todavía no se exige adjuntar la autorización del TecNM para cada cambio al plan.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
        [
            'ref' => 'M00-PR-01, Tiempo aproximado (pdf 22)',
            'title' => 'Ciclo de diseño y seguimiento curricular',
            'quote' => 'El tiempo para la elaboración del Plan de Estudios es de 6 meses. La etapa de Seguimiento Curricular es de aproximadamente 12 meses.',
            'summary' => 'Los planes cambian por ciclos largos y por reunión nacional, no por periodo. Nexus debe versionar los planes y conservar los alumnos en el plan con el que ingresaron. Esto es un indicio de diseño: el manual no lo ordena de forma expresa.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Los planes cambian en ciclos largos, así que Nexus guarda cada versión y deja a cada alumno en el plan con el que ingresó. Solo el plan actual se usa para el nuevo ingreso.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'M00-PR-36 Responsabilidades y Descripción de actividades (pdf 290, 292)',
            'title' => 'Registro de planes de estudio autorizados ante DGP y archivo histórico en servicios escolares',
            'quote' => 'Los Departamentos de Servicios Escolares de los Institutos Tecnológicos Federales: Llevar un archivo histórico con los oficios de autorización y de registro ante la dirección General de Profesiones de los planes de estudios que ha ofrecido.',
            'summary' => 'Nexus debe guardar el historial de planes ofrecidos por carrera, con oficio de autorización, clave, vigencia y acuerdo de enmienda de la DGP. Los planes inactivos no se borran. El oficio de solicitud pide título, plan, clave y vigencia.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus conserva el historial de planes de cada carrera, con clave y vigencia, y no borra los inactivos. Falta anexar los oficios de autorización y registro.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
        [
            'ref' => 'M00-PR-41, Glosario (pdf 331-332)',
            'title' => 'Modalidades escolarizada, no escolarizada a distancia y mixta',
            'quote' => 'Modalidad escolarizada: ... bajo la conducción de un(a) profesor(a) en el Instituto Tecnológico de un mínimo de 2,400 horas. Acuerdo 279... Modalidad mixta: ... el número de horas bajo la conducción de un(a) profesor(a) sea menor al establecido en la modalidad escolarizada.',
            'summary' => 'Las modalidades son escolarizada (mínimo 2,400 horas con profesor), no escolarizada a distancia y mixta. Con esto se justifica que el perfil de flujo por modalidad en Nexus sea configurable y no esté fijo en el código. Las horas bajo conducción de profesor definen la modalidad.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las modalidades (escolarizada, mixta, a distancia) se configuran como perfil en la base y no están fijas en el código, porque lo que las define es cuántas horas hay con profesor.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
