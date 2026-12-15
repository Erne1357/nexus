<?php

return [
    'slug' => 'manual-organizacion-tecnm',
    'title' => 'Manual de Organización General del TecNM (DOF 20-12-2018, rev. 1, junio 2018)',
    'issuer' => 'TecNM / SEP (DOF Tercera Sección)',
    'url' => 'https://www.tecnm.mx/pdf/jurídico/MANUAL_DE_ORGANIZACIÓN.pdf',
    'official' => true,
    'date' => '2018-12-20',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Sustituye al Manual publicado en el Diario Oficial el 17 de marzo de 2015. El Aviso de Privacidad 2026 lo cita como el publicado el 20 de diciembre de 2018 y el TecNM lo publica como vigente. No se halló una versión posterior.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica', 'Servicios Escolares', 'Planeación'],
    'topics' => ['funciones', 'estructura', 'puestos', 'Docencia', 'Asuntos Escolares'],
    'articles' => [
        [
            'ref' => '5. Atribuciones, num. 2',
            'title' => 'Planes y programas de estudio',
            'quote' => 'Expedir normas pedagógicas, contenidos, planes y programas de estudio, métodos y materiales didácticos, para la impartición de la educación superior tecnológica, difundir los aprobados y verificar su cumplimiento',
            'summary' => 'Los planes y retículas son expedidos por el TecNM; el instituto no crea planes propios. Nexus debe tratar los planes como catálogo de origen central.',
            'applications' => [
                [
                    'rules' => ['HC-13'],
                    'explanation' => 'Los planes de estudio los expide el TecNM. Nexus los trata como un catálogo que se carga y se corrige, no como algo que cada área invente.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '5. Atribuciones, num. 3',
            'title' => 'Sistema de evaluación',
            'quote' => 'un sistema de evaluación de la calidad de los servicios que incluya la evaluación del aprendizaje de los alumnos, del personal docente, de los planes y programas de estudio, así como de la infraestructura educativa',
            'summary' => 'Existe evaluación del aprendizaje y del desempeño docente a nivel TecNM; Nexus debe conservar datos de evaluación de alumnos y docentes.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus conserva las evaluaciones de los docentes y las calificaciones de los alumnos, porque el TecNM evalúa ambos y el desempeño docente pesa en la asignación.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '5. Atribuciones, num. 1',
            'title' => 'Modalidades educativas',
            'quote' => 'Coordinar la prestación de los servicios de educación superior tecnológica en las modalidades escolarizada, no escolarizada –a distancia– y mixta',
            'summary' => 'Las modalidades reconocidas son escolarizada, no escolarizada (a distancia) y mixta; el perfil de flujo por modalidad de Nexus debe cubrir estas tres.',
            'applications' => [
                [
                    'rules' => ['HC-04'],
                    'explanation' => 'El TecNM reconoce modalidad escolarizada, a distancia y mixta. Nexus maneja cada modalidad con un perfil propio de horarios y pasos, de modo que sirve para las tres sin escribir reglas fijas por nombre.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00 Director General, funciones 9 y 12',
            'title' => 'Normatividad de ingreso y planes',
            'quote' => 'Emitir, previa opinión del Consejo Académico, la normatividad para regular los procedimientos de selección, ingreso, trayectoria y egreso de estudiantes. / Proponer al Consejo Académico las normas pedagógicas, contenidos, planes y programas de estudio',
            'summary' => 'La normatividad de alumnos y planes se emite desde la Dirección General con opinión del Consejo Académico; los lineamientos específicos están en otros documentos, no en este manual.',
            'applications' => [
                [
                    'rules' => ['HC-19'],
                    'explanation' => 'La normatividad de alumnos y planes viene de la Dirección General del TecNM. Por eso Nexus no inventa reglas: cada una queda escrita y marcada como confirmada o por confirmar.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00 Director General, función 20',
            'title' => 'Nombramiento de subdirectores y jefes de departamento',
            'quote' => 'Nombrar a los subdirectores, jefes de departamento y demás funcionarios públicos de los institutos tecnológicos, unidades y centros de investigación, docencia y desarrollo, en los términos de la normatividad aplicable.',
            'summary' => 'Los puestos de subdirector y jefe de departamento son nombramientos formales con base en normatividad central; los puestos y nombramientos en Nexus deben reflejar esa figura. El manual NO describe las funciones internas de departamentos del instituto (solo oficinas centrales).',
            'applications' => [
                [
                    'rules' => ['AC-01', 'AC-09'],
                    'explanation' => 'Subdirectores y jefes de departamento son nombramientos formales con inicio y fin. Nexus los maneja como nombramientos, no como simples perfiles de usuario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00 Director General, función 6',
            'title' => 'Directores de institutos',
            'quote' => 'Proponer al Subsecretario de Educación Superior de la Secretaría de Educación Pública, los nombramientos de los directores de los institutos tecnológicos, unidades y centros.',
            'summary' => 'El director del plantel es nombrado desde fuera del instituto; no se asigna en Nexus por flujo interno.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El director del instituto lo nombra una instancia externa. Nexus no tiene un trámite interno para asignarlo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00.2 Secretaría Académica, func. 2',
            'title' => 'Formulación y actualización de planes',
            'quote' => 'Dirigir y coordinar la formulación y actualización de los planes y programas de estudio de técnico superior universitario, licenciatura, especialidad, maestría y doctorado, en sus modalidades escolarizada, no escolarizada -a distancia- y mixta, así como verificar su cumplimiento.',
            'summary' => 'Niveles reconocidos: TSU, licenciatura, especialidad, maestría y doctorado; los planes se actualizan centralmente y pueden cambiar de versión, por lo que Nexus debe versionar planes.',
            'applications' => [
                [
                    'rules' => ['HC-13'],
                    'explanation' => 'Los planes cambian de versión con el tiempo. Nexus guarda cada versión y deja a los alumnos en la que cursan, para no romper su historial.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00.2.1 Dirección de Docencia e Innovación Educativa, func. 9',
            'title' => 'Apertura, permanencia y cancelación de programas',
            'quote' => 'Coordinar los procesos de apertura, permanencia y cancelación de programas de técnico superior universitario y licenciatura de los institutos, unidades y centros',
            'summary' => 'La apertura o cancelación de carreras/planes es decisión central; un plan cancelado debe poder desactivarse sin borrar alumnos (consistente con soft deletes).',
            'applications' => [
                [
                    'rules' => ['HC-13'],
                    'explanation' => 'Si el TecNM cancela un plan o carrera, Nexus lo desactiva para nuevos grupos, pero los alumnos que ya lo cursan conservan su historial.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00.2.1 Dirección de Docencia e Innovación Educativa, func. 17',
            'title' => 'Evaluación del desempeño docente',
            'quote' => 'Coordinar y proponer el diseño, implementación y retroalimentación del proceso de evaluación al desempeño docente en el aspecto departamental y por los estudiantes del TecNM en los institutos',
            'summary' => 'La evaluación docente tiene dos componentes: departamental y por estudiantes; Nexus, si la registra, debe distinguirlos.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El TecNM evalúa al docente de dos formas: por sus estudiantes y por su departamento. Nexus guarda las dos por separado.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00.2 Secretaría Académica, func. 4; Glosario «Perfil deseable»',
            'title' => 'Profesor de tiempo completo y perfil deseable',
            'quote' => 'Perfil deseable: Profesores que cumplen, con eficacia y equilibrio sus funciones de profesor de tiempo completo, como atender la generación y aplicación del conocimiento, ejercer la docencia y participar en actividades de tutorías y gestión académica',
            'summary' => 'El PTC combina docencia, tutorías, gestión e investigación, por lo que la carga de un docente no es solo horas frente a grupo. Este manual NO fija horas frente a grupo (ver Reglamento docente/lineamientos de carga).',
            'applications' => [
                [
                    'rules' => ['PL-01', 'PL-02'],
                    'explanation' => 'Un profesor de tiempo completo también hace tutorías, gestión e investigación. Por eso Nexus permite que ciertas materias, como tutorías, no cuenten como horas frente a grupo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '8. M00.2.3 Dirección de Asuntos Escolares y Apoyo a Estudiantes, func. 6',
            'title' => 'Convalidaciones, equivalencias y revalidaciones',
            'quote' => 'Coordinar y resolver las solicitudes para las convalidaciones, equivalencias y revalidaciones de los planes y programas de estudios, conforme a la normatividad aplicable.',
            'summary' => 'Las materias acreditadas por convalidación, equivalencia o revalidación son un tipo de acreditación distinto al curso ordinario y deben poder registrarse en el kárdex.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las materias acreditadas por convalidación o equivalencia se registran como aprobadas sin contar como un intento del alumno.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '9. Código de Ética, Regla 10 Transparencia; Código de Conducta, valor 3 Transparencia',
            'title' => 'Protección de datos personales',
            'quote' => 'los servidores públicos en el ejercicio de sus funciones protegen los datos personales que estén bajo su custodia; privilegian el principio de máxima publicidad de la información pública',
            'summary' => 'Quien opere Nexus (servidores públicos) debe proteger los datos personales bajo su custodia: acceso por alcance y rol, y sin exposición de datos de alumnos y docentes. No es una regla técnica detallada.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23', 'AC-14', 'AC-25'],
                    'explanation' => 'Quien usa Nexus custodia datos personales. Por eso cada persona ve solo lo de su ámbito, los NIP se guardan cifrados y hay aviso de privacidad.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '9. Código de Conducta, valor 8 Igualdad y no discriminación y valor 9 Equidad de género',
            'title' => 'Igualdad y no discriminación',
            'quote' => 'Prestar el servicio público con un trato igualitario frente a la colectividad educativa, sin distinción, exclusión, restricción, preferencia o cualquier otro motivo.',
            'summary' => 'Reglas de asignación (grupos, horarios, cargas) no deben introducir preferencias o exclusiones por motivos personales.',
            'applications' => [
                [
                    'rules' => ['HC-16', 'HC-21'],
                    'explanation' => 'El reparto de grupos y horarios usa solo criterios del trabajo (experiencia, historial, evaluaciones) y pide motivo escrito si se salta el orden, para tratar a todos por igual.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
