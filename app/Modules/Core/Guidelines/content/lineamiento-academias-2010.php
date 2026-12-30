<?php

return [
    'slug' => 'lineamiento-academias-2010',
    'title' => 'Lineamiento para la Integración y Operación de las Academias (planes 2009-2010)',
    'issuer' => 'TecNM / DGEST',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Docencia e Innovación Educativa/Lineamientos Académico-Administrativos versión 1 para los planes 2009-2010/Lineamiento_para_la_Integracin_y_Operacin_de_Academias.pdf',
    'official' => true,
    'date' => '2010-08',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Está publicado en la Normateca del TecNM y aplica a los planes 2009-2010.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Departamentos Académicos'],
    'topics' => ['academias'],
    'articles' => [
        [
            'ref' => 'numeral 4.2 (tutorías y asesorías)',
            'title' => 'Tutorías y asesorías académicas',
            'quote' => 'Los integrantes de la Academia podrán participarán en el Programa Institucional de Tutorías... realizarán asesorías académicas de acuerdo a las necesidades de aprendizaje de los estudiantes.',
            'summary' => 'Tutoría y asesoría son actividades docentes distintas de la docencia frente a grupo. Si Nexus las registra en la carga, deben ir como actividades de apoyo, no como horas frente a grupo.',
            'applications' => [
                [
                    'rules' => ['PL-02', 'HC-08'],
                    'explanation' => 'Las tutorías no cuentan como horas frente a grupo, tal como las distingue el lineamiento. Esas horas quedan fuera de la banda del docente y se ven como apoyo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 4.6 inciso c',
            'title' => 'Asistencia y liberación de actividades',
            'quote' => 'En caso de acumular tres inasistencias sin previa justificación, no será liberado de sus actividades académicas al final del semestre por el Jefe del Departamento Académico.',
            'summary' => 'Tres inasistencias injustificadas a reuniones de Academia impiden la liberación de actividades al cierre del semestre. Es un posible dato de la liberación de carga del docente. La parte administrativa queda fuera de Nexus hasta que se defina.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'La liberación de actividades por inasistencias es administrativa y Nexus todavía no la lleva.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4.6 incisos e, n, o, p',
            'title' => 'Obligaciones docentes: formación, docencia, asesoría, tutoría',
            'quote' => 'e) Participar en al menos uno de los programas de formación docente y actualización profesional, en cada periodo semestral... n) Preferentemente, impartir alguna asignatura en áreas afines a su perfil profesional. o) Realizar actividades de asesoría académica. p) Participar en el programa institucional de tutorías.',
            'summary' => 'Cada periodo el docente debe participar en un curso de formación. La asignación de asignaturas debe preferir materias afines al perfil. Nexus puede ofrecer la afinidad perfil-asignatura como sugerencia, no como bloqueo, porque dice «preferentemente».',
            'applications' => [
                [
                    'rules' => ['PL-02', 'SEL-05'],
                    'explanation' => 'Como el lineamiento dice «preferentemente», Nexus usa la experiencia del docente para sugerir y ordenar, pero no impide asignar otra materia.',
                    'verdict' => 'complies',
                ],
                [
                    'rules' => [],
                    'explanation' => 'La formación docente y actualización profesional por periodo no se lleva en Nexus.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4.6 incisos f, h, i, l',
            'title' => 'Titulación, residencias y servicio social',
            'quote' => 'f) Participar como asesores en el proceso de titulación... h) Participar en asesorías y revisiones de residencias profesionales e informes técnicos del proceso de titulación. i) Participar como jurados en actos de examen profesional. l) Colaborar en la generación de un banco de proyectos para residencias profesionales, servicio social',
            'summary' => 'Asesoría de titulación, revisión de residencias y jurado de examen profesional son obligaciones de todo integrante de Academia. Si Nexus registra asesores o sinodales, el universo son docentes miembros de Academia. El banco de proyectos incluye servicio social.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las asesorías y los jurados de titulación no forman parte de la carga ni del horario que arma Nexus.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 4.6 inciso k',
            'title' => 'Mejora de planes y programas',
            'quote' => 'Presentar propuestas por escrito para el mejoramiento de los planes y programas de estudio.',
            'summary' => 'Las propuestas de mejora a planes y programas las presenta por escrito cada integrante a su Academia. Se registran como propuestas de plan, no como cambios directos a la retícula.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las propuestas escritas de mejora de planes se hacen fuera de Nexus. Se podrían registrar como propuestas separadas, sin tocar la retícula.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
