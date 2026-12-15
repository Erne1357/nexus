<?php

return [
    'slug' => 'acuerdo-20-10-22-opciones-educativas-superior',
    'title' => 'ACUERDO 20/10/22 Lineamientos de opciones educativas del tipo superior (DOF 25-10-2022)',
    'issuer' => 'SEP (copia del DOF en sitio estatal)',
    'url' => 'https://educacion.chihuahua.gob.mx/controlescolar/sites/default/files/documentos/Acuerdo%2020-10-22%20opciones%20educativas.pdf',
    'official' => false,
    'date' => '2022-10-25',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Lo modifica el Acuerdo 04/03/24 y ambos siguen vigentes juntos. Es una copia no oficial; el texto oficial está en el Diario Oficial de la Federación.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica'],
    'topics' => ['modalidades', 'escolarizada', 'mixta', 'no escolarizada'],
    'articles' => [
        [
            'ref' => 'Lineamiento Tercero, fracción XI',
            'title' => 'Plan de Estudio',
            'quote' => 'Plan de Estudio, documento en el que se establecen para el Tipo de educación superior los elementos previstos en el artículo 29, fracciones I a VI de la Ley General de Educación;',
            'summary' => 'El plan de estudios es el documento que fija los elementos curriculares; Nexus debe modelar el plan (carrera, retícula, asignaturas) como entidad versionada y no modificable por el módulo de carga.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El plan de estudios es el documento base: la carga docente lo lee pero no lo cambia. Solo Servicios Escolares puede corregir la retícula, y los planes viejos se conservan para los alumnos que aún los cursan.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Lineamiento Cuarto, fracción III',
            'title' => 'Mediación docente obligatoria u opcional',
            'quote' => 'Obligatoria para la institución educativa, por lo que deberá acreditar que cuenta con el Personal Docente con la preparación adecuada para impartir educación superior conforme a sus planes y programas de estudio;',
            'summary' => 'En opciones con mediación docente obligatoria, todo grupo debe tener docente asignado con preparación adecuada; la carga académica no debe publicarse con grupos sin docente cuando la modalidad lo exige. El perfil de flujo por modalidad (modalities.settings) puede registrar si la mediación docente es obligatoria u opcional.',
            'applications' => [
                [
                    'rules' => ['HC-15'],
                    'explanation' => 'En la carga presencial todo grupo debe tener docente antes de cerrar, porque la mediación docente es obligatoria. Si un grupo se queda sin docente, el sistema lo marca y exige una justificación.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Lineamiento Cuarto, fracción II',
            'title' => 'Espacio de aprendizaje',
            'quote' => 'Fijo, entendiéndose por el lugar físico. Diverso, entendiéndose por las opciones de espacios remotos a distancia o representados por espacios virtuales. Libre, entendiéndose en los casos en los que las y los estudiantes decidan por un espacio desligado de la institución educativa.',
            'summary' => 'Solo las opciones con espacio fijo (presencial) requieren asignar salón físico; en espacios diversos o libres el grupo puede tener aula virtual o ningún espacio. Las instalaciones incluyen aulas virtuales, salas multimedia y espacios especiales (Lineamiento Tercero, III).',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Solo se pide salón físico cuando la modalidad usa salones y la sesión es presencial. Las sesiones virtuales o de modalidades sin salones no lo necesitan.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Lineamiento Sexto, fracción I (Escolarizada, Presencial)',
            'title' => 'Reglas de la opción presencial',
            'quote' => 'Cuentan con mediación docente en el 100% de los créditos de la duración del Plan de Estudio; ... Tienen en el plantel un espacio de estudio fijo; Siguen una trayectoria curricular preestablecida o rígida; Deben ajustarse a un calendario y horario fijos; ... Deberán sujetarse a las evaluaciones ... de manera presencial',
            'summary' => 'Perfil PRESENCIAL: 100% de los créditos con mediación docente, salón fijo en plantel, trayectoria rígida, calendario y horario fijos, evaluación presencial, documento de la institución. Implica que todas las asignaturas del plan llevan docente, grupo, horario y salón.',
            'applications' => [
                [
                    'rules' => ['HC-01', 'HC-02', 'HC-04'],
                    'explanation' => 'La modalidad presencial exige docente, horario fijo y salón en el plantel para cada grupo, que es lo que piden los lineamientos. Los demás rasgos (trayectoria rígida, evaluación presencial) están implícitos, no configurados.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
