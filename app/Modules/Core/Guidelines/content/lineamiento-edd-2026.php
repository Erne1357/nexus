<?php

return [
    'slug' => 'lineamiento-edd-2026',
    'title' => 'Lineamiento para la Operación del Programa de Estímulos al Desempeño del Personal Docente (Institutos Tecnológicos Federales y Centros), junio 2026, más Convocatoria EDD 2026',
    'issuer' => 'TecNM, Secretaría Académica, de Investigación e Innovación',
    'url' => 'https://edd.tecnm.mx/formatos/2026/Lineamiento_Programa_EDD_2026.pdf',
    'official' => true,
    'date' => 'junio 2026',
    'version' => '2026',
    'validity' => 'confirmed',
    'evidence' => 'El portal del programa solo publica los formatos 2026. Su art. 46 dice que sustituye a los documentos anteriores y que sigue vigente mientras no se emita otra normativa; no hay versión 2027. El art. 6 exige cumplir la carga horaria del Reglamento docente (arts. 143 a 156) y el art. 7 pide 12 horas mínimas frente a grupo a quien responde un proyecto de investigación. También existe una convocatoria de 2 páginas.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Desarrollo Académico', 'Recursos Humanos'],
    'topics' => ['EDD', 'estímulos docentes', 'carga horaria reglamentaria', 'horas frente a grupo', 'tiempo completo'],
    'articles' => [
        [
            'ref' => 'art. 04',
            'title' => 'Requisito de plaza y nombramiento para ingresar al EDD',
            'quote' => 'El personal docente que solicite ingresar al Programa deberá tener nombramiento de tiempo completo con categoría de técnico docente, profesor asociado o titular o profesor investigador de carrera, con nombramiento definitivo (estatus 10) a partir de la quincena 01 del año anterior a la Convocatoria, y cumplir con lo dispuesto en los Artículos 143, 144, 146, 147, 148 y 156 del Reglamento Interior de Trabajo del Personal Docente',
            'summary' => 'El expediente del docente debe registrar tipo de nombramiento (tiempo completo/parcial), categoría, estatus (10 = definitivo) y fecha de movimiento, para poder certificar elegibilidad EDD. El Programa remite a los arts. 143-156 del Reglamento Interior de Trabajo como fuente de la carga reglamentaria.',
            'applications' => [
                [
                    'rules' => ['PL-01', 'HC-22'],
                    'explanation' => 'Nexus conoce la plaza de cada docente (tiempo completo, medio tiempo, categoría) porque de ahí sale cuántas horas debe dar frente a grupo. El estatus definitivo y la fecha de movimiento no los lleva, porque Nexus arma la carga y no certifica quién entra al estímulo.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 06',
            'title' => 'Carga horaria reglamentaria cumplida cada semestre',
            'quote' => 'el personal docente debió cumplir con la carga horaria reglamentaria en cada semestre del período a evaluar y continuar impartiendo clase con su carga horaria reglamentaria durante el semestre actual a la convocatoria ... debiendo las instituciones observar estas disposiciones de manera permanente y, en caso contrario, reportar de inmediato al TecNM.',
            'summary' => 'Nexus debe poder demostrar por docente y por semestre (ene-jun y ago-dic) que se cubrió la carga reglamentaria frente a grupo; conviene un indicador de cumplimiento/incumplimiento de carga por periodo y conservar el histórico.',
            'applications' => [
                [
                    'rules' => ['HC-08', 'PL-01', 'PL-04'],
                    'explanation' => 'Nexus compara las horas que se le dan a cada docente con las que le corresponden por su plaza, y guarda los grupos que impartió en cada periodo. Todavía no emite un dictamen de cumplimiento por semestre; eso lo puede armar Subdirección con el histórico.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 13 incisos a-f',
            'title' => 'Horas mínimas frente a grupo para docentes con cargo',
            'quote' => 'a) ... titular de las Subdirecciones y Departamentos ... mínimo de cuatro horas-semana-mes de clase frente a grupo en cada semestre ... b) Coordinaciones de Carrera o de Posgrado y de las Jefaturas de Oficina ... mínimo de cuatro horas ... c) Jefaturas de Laboratorios y Talleres ... mínimo de ocho horas-semana-mes ... d) Jefaturas de Proyectos de Docencia, Investigación o Vinculación ... ocho horas ... e) comisiones como responsables de proyectos institucionales ... al menos el 50% de su carga…',
            'summary' => 'Mínimos de horas frente a grupo para quien ocupa un cargo, a efectos de elegibilidad EDD: subdirección, jefatura de departamento, coordinación de carrera/posgrado y jefatura de oficina = 4 h-semana-mes; jefe de laboratorio/taller y jefe de proyecto = 8 h; comisionado a proyecto institucional fuera de estructura con oficio del Director = 50% de la carga reglamentaria; participantes en Proyectos Estratégicos Federales (inciso f) exentos durante la comisión. Nexus debe permitir asignar carga a quien tiene puesto y verificar estos mínimos; además los cargos con compensación DT o I8 no deben cobrarla en la vigencia del pago (inciso a). Convocatoria bases segunda y tercera repiten 4 h y 8 h para 2025 y primer semestre 2026.',
            'applications' => [
                [
                    'rules' => ['HC-08', 'HC-22', 'PL-01'],
                    'explanation' => 'Nexus permite que jefes y coordinadores den clase, pero todavía no verifica el mínimo de horas que el lineamiento pide a quien tiene un cargo. Ese mínimo se revisa aparte, al armar el expediente del estímulo.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 05',
            'title' => 'Carta de exclusividad laboral compatible con la carga horaria',
            'quote' => 'deberá suscribir una carta de exclusividad laboral ... compatible con la carga horaria reglamentaria asignada. La carta de exclusividad laboral considera que se podrá trabajar en otra institución pública o federal hasta un máximo de 08 horas-semana-mes, siempre y cuando los horarios establecidos para el desempeño de estas sean compatibles.',
            'summary' => 'Quien firma exclusividad puede laborar fuera hasta 8 horas-semana-mes con horarios compatibles. Al construir horarios de docentes de tiempo completo en EDD, no debe haber traslape con esas horas externas; Nexus podría guardar disponibilidad/horas externas declaradas.',
            'applications' => [
                [
                    'rules' => ['HC-01', 'HC-09', 'HC-22'],
                    'explanation' => 'Si un docente trabaja fuera, Nexus puede guardar esas horas y marcar bloques en los que no está disponible, para no ponerle clases encimadas. No revisa la carta de exclusividad ni el tope de 8 horas.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 22 inciso c',
            'title' => 'Horarios que demuestren la carga frente a grupo',
            'quote' => 'Presentar sus horarios que demuestren la impartición de clases de acuerdo con la carga horaria reglamentaria frente a grupo, en el período de evaluación y en el semestre actual a la Convocatoria ... Para docentes que atienden clases a nivel posgrado deberán impartir al menos una asignatura a nivel licenciatura al año (Lineamientos para la Operación de los Estudios de Posgrado en el TecNM 2023 en su numeral 2.4.2).',
            'summary' => 'Nexus debe poder emitir el horario oficial por docente y semestre como evidencia. Regla: quien imparte posgrado debe impartir al menos una asignatura de licenciatura al año; validar en la asignación de carga de docentes de posgrado.',
            'applications' => [
                [
                    'rules' => ['HC-01', 'HC-15'],
                    'explanation' => 'El horario de cada docente por periodo se puede consultar y sirve como evidencia. Nexus todavía no revisa la regla de que quien da posgrado también debe dar al menos una materia de licenciatura al año.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 22 inciso g',
            'title' => 'Constancia de Servicios Escolares sobre materias y alumnos atendidos',
            'quote' => 'Constancia expedida por la persona Titular del Departamento de Servicios Escolares que indique por semestre, el nivel, el nombre y clave de las materias que impartió, así como la cantidad de los alumnos atendidos en cada grupo durante el periodo a evaluar.',
            'summary' => 'Nexus debe poder generar por docente y semestre una constancia con nivel (licenciatura/posgrado), nombre y clave de cada materia impartida y número de alumnos por grupo, conservando el histórico de grupos y matrícula por periodo.',
            'applications' => [
                [
                    'rules' => ['AC-15'],
                    'explanation' => 'Nexus guarda qué grupos dio cada docente en cada periodo y cuántos alumnos tuvieron, que es la materia prima de esa constancia. Aún no genera el documento formal para Servicios Escolares.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 22 incisos l y m',
            'title' => 'Evaluación departamental y evaluación del desempeño frente a grupo',
            'quote' => 'l) Presentar las dos evaluaciones Departamentales del periodo a evaluar, realizadas por la persona Titular del Departamento Académico incluyendo la autoevaluación, las cuales deberán tener una calificación global mínima de BUENO. m) Presentar las dos evaluaciones del desempeño Frente a Grupo del período a evaluar selladas y firmadas por el Departamento de Desarrollo Académico con Vo.Bo. de la persona Titular de la Subdirección Académica, con una calificación mínima de BUENO, las cuales deberán…',
            'summary' => 'Dos evaluaciones por año (una por semestre): la departamental (con autoevaluación) y la de desempeño frente a grupo, mínimo BUENO; esta última debe cubrir al menos 60% de los estudiantes atendidos por el docente. Si Nexus aplica la evaluación docente, debe medir la tasa de respuesta por grupo (umbral 60%) y conservar resultados por semestre.',
            'applications' => [
                [
                    'rules' => ['SEL-05'],
                    'explanation' => 'Nexus usa las evaluaciones estudiantil y departamental de cada docente para ordenar la selección de materias. Las guarda por periodo, pero no mide cuántos alumnos respondieron ni emite el dictamen mínimo de BUENO del estímulo.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 22 incisos f, j, k',
            'title' => 'CVU, liberación de actividades docentes y académicas',
            'quote' => 'f) ... constancia emitida por la persona Titular de la Jefatura del Departamento de Desarrollo Académico donde indique tener registrado y actualizado su Currículum Vitae (CVU-TecNM) ... j) Entregar la constancia de liberación de actividades docentes del periodo a evaluar ... Este documento debe indicar que el personal docente está LIBERADO. k) Entregar cartas de liberación de actividades académicas por el periodo a evaluar',
            'summary' => 'Si Nexus lleva el estado de cierre de actividades del docente por periodo, debe distinguir LIBERADO / no liberado y vincularlo al Departamento de adscripción; el CVU-TecNM se valida en Desarrollo Académico (dato externo, portal cvu.dpii.tecnm.mx).',
            'applications' => [
                [
                    'rules' => ['VC-04'],
                    'explanation' => 'El CVU y la liberación de actividades se tramitan en Desarrollo Académico y en el departamento. Nexus no los registra; solo lleva la validación de la carga de cada periodo.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 22 incisos a, b',
            'title' => 'Cumplimiento de jornada y compensaciones administrativas',
            'quote' => 'a) ... haber cumplido con al menos el 90% de su jornada y horario de trabajo durante el periodo a evaluar y además de no haber sido acreedor a algún tipo de sanción. b) No ser acreedor al pago o ajuste del concepto de compensación DT o I8 por cargos administrativos o actividades directivas, desde la quincena 07 del año de la Convocatoria y durante la vigencia del pago del estímulo.',
            'summary' => 'Referencia a cumplimiento mínimo de 90% de jornada; Nexus no controla asistencia pero puede exponer horario asignado. Los cargos con compensación DT/I8 deben quedar identificables para la excepción del art. 13.',
            'applications' => [
                [
                    'rules' => ['HC-22', 'PL-03'],
                    'explanation' => 'Nexus no mide asistencia ni compensaciones; eso es de Recursos Humanos. Sí sabe quién tiene un puesto de jefatura o coordinación, información útil para identificar a quienes cobran ese tipo de compensación.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
    ],
];
