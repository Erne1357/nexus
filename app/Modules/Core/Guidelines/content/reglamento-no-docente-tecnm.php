<?php

return [
    'slug' => 'reglamento-no-docente-tecnm',
    'title' => 'Reglamento Interno de Trabajo del Personal No Docente de los Institutos Tecnológicos',
    'issuer' => 'TecNM / SEP',
    'url' => 'https://www.tecnm.mx/pdf/jurídico/REGLAMENTO_NO_DOCENTE.pdf',
    'official' => true,
    'date' => 'desconocida',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Está publicado en la sección Jurídico del TecNM y lo enlaza la sección de personal del sitio del ITCJ. No se halló una versión posterior.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Recursos Humanos'],
    'topics' => ['personal no docente', 'jornada', 'funciones'],
    'articles' => [
        [
            'ref' => 'art. 8',
            'title' => 'Definición de personal no docente',
            'quote' => 'son trabajadores no docentes, todo aquel personal que no desempeña funciones inherentes al proceso enseñanza-aprendizaje en el Sistema de Institutos Tecnológicos.',
            'summary' => 'Delimita el alcance: quien da clase queda fuera de este reglamento. Nexus no debe aplicar estas reglas laborales a docentes ni a su carga académica.',
            'applications' => [
                [
                    'rules' => ['AZ-S11'],
                    'explanation' => 'Este reglamento es solo para quien no da clase. Por eso la carga y las horas de los docentes se rigen por el reglamento docente y no por estas reglas.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 16',
            'title' => 'Designación del personal de confianza',
            'quote' => 'El personal de confianza en los Institutos Tecnológicos será designado por el Director del Instituto Tecnológico correspondiente con anuencia del interesado',
            'summary' => 'Los nombramientos de jefes los hace el Director del instituto con anuencia del interesado. Respalda que la asignación de puestos la haga el Director o quien este delegue, y que quede en bitácora.',
            'applications' => [
                [
                    'rules' => ['AZ-S11', 'HC-18'],
                    'explanation' => 'Los puestos los asigna el administrador del sistema y todo queda en bitácora. El nombramiento oficial lo decide la Dirección fuera de Nexus; el sistema solo lo refleja.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 68',
            'title' => 'Lugar o área de trabajo asignada',
            'quote' => 'Los trabajadores no docentes tendrán asignados un lugar específico o área de trabajo para la realización de sus actividades',
            'summary' => 'Cada trabajador no docente tiene un área o departamento asignado. Respalda ligar el nombramiento no docente a un departamento (unidad).',
            'applications' => [
                [
                    'rules' => ['AZ-02', 'AZ-S10'],
                    'explanation' => 'Cada puesto se liga a un departamento o unidad del organigrama, así que cada quien trabaja en su área asignada.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 72',
            'title' => 'Manual descriptivo del puesto',
            'quote' => 'En cada Instituto Tecnológico deberá existir un manual descriptivo del puesto para cada trabajador, en el que se fijará con precisión sus atribuciones de acuerdo con su cargo ... se indicará quien es su superior inmediato o directo.',
            'summary' => 'Cada puesto debe tener atribuciones definidas y un superior inmediato. Respalda que los permisos de Nexus por puesto sean explícitos y que cada puesto tenga superior en el organigrama.',
            'applications' => [
                [
                    'rules' => ['CF-03'],
                    'explanation' => 'Lo que cada puesto puede hacer en Nexus está definido y es auditable, y el organigrama muestra de quién depende cada unidad. El manual descriptivo del puesto es un documento aparte.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 74',
            'title' => 'Órdenes solo al personal adscrito',
            'quote' => 'Las órdenes directas únicamente podrán ser al personal que esté adscrito a su departamento o división respectiva y que administrativamente dependan de ellos.',
            'summary' => 'Un jefe de División o Departamento solo manda sobre personal adscrito a su unidad. Respalda limitar el alcance de acciones de un jefe al personal de su departamento.',
            'applications' => [
                [
                    'rules' => ['AZ-02', 'AZ-S16', 'CV-S1'],
                    'explanation' => 'Un jefe solo actúa sobre lo de su departamento, no sobre el de otros. Lo hace por la unidad a la que está nombrado.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 117 frac. 2',
            'title' => 'Reserva de datos del Instituto',
            'quote' => 'Queda prohibido a los trabajadores: ... Proporcionar a los particulares, sin la debida autorización, documentos, datos o informar de los asuntos del Instituto Tecnológico de su adscripción.',
            'summary' => 'El personal no docente no debe dar datos o documentos del instituto a terceros sin autorización. Respalda el control de accesos y que las exportaciones de datos personales de alumnos requieran autorización y bitácora. No es una norma de protección de datos personales en sentido estricto.',
            'applications' => [
                [
                    'rules' => ['HC-18', 'CF-S5', 'CF-03'],
                    'explanation' => 'Los datos de Nexus se ven solo con el permiso y alcance del puesto y todo queda en bitácora. Los horarios publicados son públicos a propósito, y no incluyen datos personales sensibles.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 162, 163, 164',
            'title' => 'Recurso de reconsideración',
            'quote' => 'podrán presentar recursos de reconsideración dentro de los diez días hábiles en que se les hayan sido notificados.',
            'summary' => 'Los trabajadores no docentes pueden impugnar decisiones en 10 días hábiles ante la Dirección General, que resuelve en máximo 30 días hábiles. Es un trámite laboral ajeno a Nexus.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Impugnar una decisión laboral se hace ante la Dirección General, fuera de Nexus.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 165, 166, 167, transitorios I y II',
            'title' => 'Vigencia, revisión y fecha del reglamento',
            'quote' => 'El presente Reglamento será revisado cada dos años, o antes a solicitud de cualquiera de las partes ... Este Reglamento Interior sustituye a todos los acuerdos anteriores',
            'summary' => 'Reglamento de 1982 con revisión bienal prevista; la vigencia real debe confirmarse con Recursos Humanos. No es fuente para reglas académicas de Nexus.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Este artículo solo dice cuándo se revisa el reglamento. Nexus no toma ninguna regla académica de él y su vigencia debe confirmarse con Recursos Humanos.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
