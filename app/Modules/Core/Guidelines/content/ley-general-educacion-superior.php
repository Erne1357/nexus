<?php

return [
    'slug' => 'ley-general-educacion-superior',
    'title' => 'Ley General de Educación Superior (DOF 20-04-2021)',
    'issuer' => 'Congreso de la Unión',
    'url' => 'https://www.diputados.gob.mx/LeyesBiblio/pdf/LGES_200421.pdf',
    'official' => true,
    'date' => '2021-04-20',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'La página de la Cámara de Diputados lista solo la publicación del 20 de abril de 2021, sin reformas, así que el texto vigente es el original.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Dirección', 'Subdirección Académica'],
    'topics' => ['marco legal', 'modalidades', 'planes', 'servicio social'],
    'articles' => [
        [
            'ref' => 'art. 3, párrafo 2',
            'title' => 'Tipo educativo superior y niveles',
            'quote' => 'El tipo educativo superior es el que se imparte después del medio superior y está compuesto por los niveles de técnico superior universitario profesional asociado u otros equivalentes, licenciatura, especialidad, maestría y doctorado.',
            'summary' => 'El catálogo de niveles de los planes (TSU/profesional asociado, licenciatura, especialidad, maestría, doctorado) debe corresponder a estos niveles; la licenciatura se cursa después del medio superior.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus hoy atiende licenciatura y agrupa todo lo demás como posgrado, porque así lo entrega el SII. Si el ITCJ necesita separar maestría o doctorado, habrá que ampliar el catálogo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 8, fracc. XIII',
            'title' => 'Protección de datos personales y transparencia',
            'quote' => 'La transparencia, el acceso a la información, la protección de los datos personales y la rendición de cuentas, a través del ejercicio disciplinado, honesto y responsable de los recursos financieros, humanos y materiales',
            'summary' => 'La educación superior se orienta por el criterio de protección de datos personales; Nexus debe limitar acceso por rol y alcance y no exponer datos de alumnos o docentes.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23', 'AC-01'],
                    'explanation' => 'Cada persona ve solo lo que su puesto permite, y hay un aviso de privacidad. Así Nexus protege datos personales de alumnos y docentes.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 8, fracc. XIV, XV y XVI',
            'title' => 'Autonomía organizativa y libertad de cátedra',
            'quote' => 'El respeto a las instituciones de educación superior a las que la ley otorga la capacidad de adoptar su organización administrativa y académica, las cuales se regirán por su normatividad interna',
            'summary' => 'La organización administrativa y académica (departamentos, jefaturas) se rige por la normatividad interna del TecNM/ITCJ; la libertad de cátedra limita imponer contenidos al docente. La ley no fija estructura de departamentos.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no fija una estructura única: departamentos, jefaturas y modalidades se configuran según la normativa interna del ITCJ. Tampoco dicta contenidos de cátedra.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 8, fracc. XX',
            'title' => 'Criterios para nombrar autoridades',
            'quote' => 'La preeminencia de criterios académicos, perspectiva de género, experiencia, reconocimiento en gestión educativa y conocimiento en el subsistema respectivo, cuando así corresponda, para el nombramiento de autoridades de las instituciones públicas de educación superior',
            'summary' => 'Los nombramientos (jefes, coordinadores) se sustentan en criterios académicos conforme a la normatividad de cada institución; Nexus registra nombramientos, no decide el criterio.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus solo registra quién ocupa cada puesto. Con qué criterios se nombra lo decide el Tec, no el sistema.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 12',
            'title' => 'Modalidades educativas',
            'quote' => 'Las modalidades que comprende la educación superior son las siguientes: I. Escolarizada... II. No escolarizada... III. Mixta... IV. Dual... V. Las que determinen las autoridades educativas',
            'summary' => 'El perfil por modalidad (escolarizada, no escolarizada, mixta, dual) debe ser configurable; la escolarizada implica coincidencia espacial y temporal (relevante para horarios y salones), la no escolarizada solo temporal.',
            'applications' => [
                [
                    'rules' => ['HC-04'],
                    'explanation' => 'Cada modalidad tiene su propio perfil: la presencial pide salón y horario; la virtual no. Así Nexus sigue la distinción de la Ley sin código fijo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 44 y 45',
            'title' => 'Tecnologías digitales en la docencia',
            'quote' => 'Las instituciones de educación superior utilizarán el avance de las tecnologías de la información, comunicación, conocimiento y aprendizaje digital, con la finalidad de fortalecer los modelos pedagógicos y la innovación educativa',
            'summary' => 'Se respalda el uso de plataformas digitales; Nexus debe distinguir grupos en línea/virtuales de presenciales.',
            'applications' => [
                [
                    'rules' => ['HC-04'],
                    'explanation' => 'Nexus separa las sesiones en línea de las presenciales: las virtuales no ocupan salón.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 58 a 60',
            'title' => 'Evaluación y acreditación con fines de mejora',
            'quote' => 'Los resultados de procesos de evaluación y acreditación deberán estar disponibles a consulta. Serán con fines diagnósticos para contribuir al proceso de mejora continua de la educación y no tendrán carácter punitivo.',
            'summary' => 'Los resultados de evaluación y acreditación de programas se tratan como diagnósticos y consultables; Nexus no debe usarlos como sanción automática. La ley no regula evaluación del aprendizaje del alumno ni calificaciones.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no evalúa ni acredita programas; este artículo no le pide ninguna función.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 47, fracc. VII',
            'title' => 'Calendario escolar (solo normales)',
            'quote' => 'determinar el calendario escolar aplicable para cada ciclo lectivo de las mismas',
            'summary' => 'La Ley solo menciona el calendario escolar para escuelas normales; para el ITCJ el calendario es el que publica el TecNM. No imponer regla de calendario a partir de esta Ley.',
            'applications' => [
                [
                    'rules' => ['TP-01', 'TP-03'],
                    'explanation' => 'El calendario de Nexus organiza las etapas del trabajo de carga y no inventa fechas escolares. El calendario del Tec lo publica el TecNM.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Transitorio Cuarto',
            'title' => 'Continuidad de lineamientos vigentes',
            'quote' => 'Hasta su emisión, seguirán aplicándose para la operación y funcionamiento de los servicios que se presten y se deriven de aquellos en lo que no contravengan a este Decreto.',
            'summary' => 'Los lineamientos y acuerdos previos siguen vigentes mientras no contravengan la Ley, hasta que la SEP emita los nuevos; no suponer abrogados los lineamientos del TecNM.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Mientras la SEP no emita nuevos lineamientos, los del TecNM siguen vigentes. Nexus los sigue y revisará si se actualizan.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
