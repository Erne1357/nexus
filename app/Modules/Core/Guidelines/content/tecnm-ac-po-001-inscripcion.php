<?php

return [
    'slug' => 'tecnm-ac-po-001-inscripcion',
    'title' => 'TecNM-AC-PO-001 Inscripción de Estudiantes (Rev. 2) y anexos A01, A02',
    'issuer' => 'TecNM Dirección de Aseguramiento de la Calidad',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-AC-PO-001.pdf',
    'official' => true,
    'date' => '2025-08',
    'version' => 'Rev. 2',
    'validity' => 'confirmed',
    'evidence' => 'Es la revisión 2, con PDF del 28 de agosto de 2025, la que aparece en la lista del Sistema de Gestión de la Calidad del TecNM el 14 de diciembre de 2026. El PDF principal está escaneado; los anexos sí tienen texto.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Servicios Escolares'],
    'topics' => ['inscripción', 'asignación de carga académica a estudiantes', 'servicios escolares'],
    'articles' => [
        [
            'ref' => 'numeral 4, Servicios Escolares',
            'title' => 'Responsable de inscripción, reinscripción, cambios y traslados',
            'quote' => 'Coordinar la operación de los procesos de inscripción, reinscripción, cambios y traslados de los alumnos del instituto tecnológico, conforme a las normas y lineamientos establecidos.',
            'summary' => 'Servicios Escolares es dueño de los procesos de inscripción, reinscripción, cambios y traslados. Los permisos de estos flujos deben recaer en ese departamento.',
            'applications' => [
                [
                    'rules' => ['AZ-02'],
                    'explanation' => 'Servicios Escolares ya tiene su lugar en Nexus para revisar catálogos. Los permisos de inscripción se le darán cuando esos procesos se construyan.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4, División de Estudios Profesionales',
            'title' => 'Cargas, calendario y horarios',
            'quote' => 'Organizar, coordinar, controlar y evaluar la atención de alumnos relacionada con cargas, procesos y seguimiento académico-administrativo [...]. Elaborar el calendario y horarios de actividades académicas de las carreras que se imparten en el instituto tecnológico, en coordinación con los departamentos académicos.',
            'summary' => 'La División de Estudios Profesionales elabora calendario y horarios en coordinación con los departamentos académicos, y atiende las cargas de los alumnos. Los horarios deben salir de esa división con participación de los departamentos académicos.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Los horarios se arman con los departamentos académicos y se revisan antes de publicar, como pide el lineamiento. La División de Estudios Profesionales aún no aparece con ese nombre.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4, Subdirección Académica',
            'title' => 'Estructura y verificación',
            'quote' => 'Aplicar la estructura orgánica autorizada para la subdirección y verificar el cumplimiento de los procedimientos establecidos para el desarrollo de las actividades del docente, investigación y vinculación del instituto tecnológico.',
            'summary' => 'La Subdirección Académica verifica las actividades del docente. Nexus debe reflejar la estructura orgánica autorizada.',
            'applications' => [
                [
                    'rules' => ['AZ-02'],
                    'explanation' => 'La Subdirección Académica tiene su puesto y revisa la carga antes de publicarla, porque el lineamiento le asigna verificar las actividades del docente.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4, párrafo final',
            'title' => 'Suplencia de áreas',
            'quote' => 'En caso de no contar con todas las áreas mencionadas en la descripción del procedimiento la actividad será responsabilidad de la persona designada por la autoridad pertinente.',
            'summary' => 'Si el plantel no tiene alguna de las áreas, la persona designada por la autoridad asume la actividad. Los puestos y nombramientos de Nexus deben permitir esa designación.',
            'applications' => [
                [
                    'rules' => ['AZ-02'],
                    'explanation' => 'Si el plantel no tiene una de las áreas, la autoridad puede nombrar a otra persona y Nexus le da los permisos necesarios.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 4, Desarrollo Académico',
            'title' => 'Departamento de Desarrollo Académico',
            'quote' => 'Coordinar la investigación, diseño y utilización de los materiales y auxiliares didácticos requeridos para el desarrollo del proceso enseñanza aprendizaje.',
            'summary' => 'Desarrollo Académico programa el curso de inducción; no interviene en cargas ni horarios.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Desarrollo Académico no interviene en cargas ni horarios, así que Nexus no le da funciones ahí.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 6, etapa 5 (5.2)',
            'title' => 'Consentimiento de datos personales',
            'quote' => 'Carta de consentimiento para tratamiento de datos personales (TecNM-AC-PO-001-06). Formato Universal para recabar el consentimiento escrito del titular de los datos personales.',
            'summary' => 'El alumno firma consentimiento de datos personales en la inscripción. Nexus debe registrar que existe consentimiento y mostrar el aviso de privacidad. La conservación es durante la estancia del estudiante.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Nexus muestra el aviso de privacidad y pide aceptarlo. Falta registrar la carta de consentimiento que el alumno firma al inscribirse.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'numeral 6, etapa 8 (8.1, 8.2)',
            'title' => 'Credencial',
            'quote' => 'Expide las credenciales de los estudiantes, en concordancia con las Aplicaciones para identificación Credencial Estudiante del Manual de Identidad Gráfica del TecNM vigente.',
            'summary' => 'Servicios Escolares expide la credencial conforme al Manual de Identidad Gráfica vigente. Si Nexus genera credencial o QR, debe seguir ese diseño.',
            'applications' => [
                [
                    'rules' => ['AC-20'],
                    'explanation' => 'La credencial digital sigue la plantilla institucional del ITCJ y del TecNM, como pide el lineamiento.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 6, etapa 9 (9.2)',
            'title' => 'Inicio de semestre',
            'quote' => 'Inicia semestre de acuerdo con las fechas establecidas en el calendario escolar.',
            'summary' => 'El inicio del periodo se rige por el calendario escolar del TecNM. Nexus debe tomar las fechas del calendario oficial.',
            'applications' => [
                [
                    'rules' => ['TP-03', 'TP-01'],
                    'explanation' => 'El inicio y el fin del semestre salen de las fechas registradas de cada periodo, para que todo el sistema use el mismo calendario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 8 Registros',
            'title' => 'Conservación de registros',
            'quote' => 'Libro de registro de números de control: Permanente. Carga académica: Durante la estancia del estudiante en el plantel. Recibo oficial de cobro: 10 años. Formato para lista de aspirantes aceptados: Un semestre.',
            'summary' => 'Retención: números de control permanente; carga académica y expediente durante la estancia del alumno (no purgar antes); recibo de cobro 10 años; lista de aspirantes un semestre. Compatible con bitácora inmutable y sin borrado físico.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no borra registros: los desactiva y guarda una bitácora que no se edita, así que lo que el lineamiento manda conservar queda conservado.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 9 Glosario, «Carga académica»',
            'title' => 'Definición de carga académica',
            'quote' => 'Documento en donde se registra el número de asignaturas con la cantidad de créditos autorizados a cursar en un periodo escolar.',
            'summary' => 'La carga del alumno registra asignaturas y créditos autorizados por periodo. Este documento no fija mínimo ni máximo de créditos ni de materias.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El documento define la carga del alumno como materias y créditos autorizados por periodo. Nexus tiene el kárdex y el avance, pero aún no esa carga por periodo.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 9 Glosario, «Número de control»',
            'title' => 'Identificador único del alumno',
            'quote' => 'Dígito que el plantel asigna como identificador único por estudiante durante su estancia académica.',
            'summary' => 'El número de control es único por estudiante y lo asigna el plantel. Debe ser único e inmutable durante la estancia.',
            'applications' => [
                [
                    'rules' => ['AC-10'],
                    'explanation' => 'Cada alumno tiene un número de control único que es también su usuario, y no se reutiliza.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'numeral 9 Glosario, «Estudiante» e «Inscripción»',
            'title' => 'Definiciones de estudiante y modalidades',
            'quote' => 'Estudiante: Persona admitida y matriculada en algún Programa Educativo de nivel superior del TecNM, bajo cualquiera de sus modalidades de estudio: escolarizada, no escolarizada o mixta.',
            'summary' => 'Las modalidades reconocidas son escolarizada, no escolarizada y mixta; apoya el perfil de flujo por modalidad. Inscripción es registrar como estudiante al aspirante aceptado que cumple requisitos.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus separa modalidades con su propio perfil de flujo, que equivale a las que reconoce el TecNM. La inscripción como acto formal todavía no está.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 9 Glosario, «Equivalencia» y «Revalidación»',
            'title' => 'Equivalencia y revalidación de estudios',
            'quote' => 'Equivalencia de estudios: Acto administrativo a través del cual el TecNM declara equiparables entre sí estudios realizados dentro del Sistema Educativo Nacional [...]. Revalidación de Estudios: [...] estudios realizados en el extranjero.',
            'summary' => 'Hay dos trámites distintos: equivalencia (estudios nacionales) y revalidación (extranjero). Nexus debe distinguirlos si registra alumnos que vienen de otros planes.',
            'applications' => [
                [
                    'rules' => ['EXP-02', 'EXP-03'],
                    'explanation' => 'Las equivalencias de Nexus sirven para reconocer la experiencia de los docentes. Los trámites de equivalencia y revalidación de alumnos aún no existen.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 9 Glosario, «CURP certificada»',
            'title' => 'CURP verificada',
            'quote' => 'Clave Única de Registro de Población que coincide con los datos asentados en el acta de nacimiento de una persona mexicana, verificada en la Base de Datos Nacional del Registro Civil.',
            'summary' => 'La CURP certificada es dato de identidad verificado. Nexus puede marcar si la CURP del alumno está certificada; es dato personal protegido.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no guarda la CURP de nadie para proteger datos personales. Si algún día se necesita, se guardará solo como dato protegido.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
    ],
];
