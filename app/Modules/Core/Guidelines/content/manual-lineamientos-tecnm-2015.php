<?php

return [
    'slug' => 'manual-lineamientos-tecnm-2015',
    'title' => 'Manual de Lineamientos Académico-Administrativos del TecNM (octubre 2015) y Circular M002.1/017/15',
    'issuer' => 'TecNM, Dirección de Docencia e Innovación Educativa',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Docencia%20e%20Innovaci%C3%B3n%20Educativa/Manual%20Lineamientos%20TecNM%202015/Manual_de_Lineamientos_TecNM.pdf',
    'official' => true,
    'date' => 'octubre 2015',
    'version' => '2015',
    'validity' => 'probable',
    'evidence' => 'Aparece en la Normateca del TecNM (2026) como manual vigente; los lineamientos 2009-2010 y el normativo 2007 aparecen aparte, como anteriores. No se halló una versión posterior. Para docentes importan el capítulo 18 (academias: el punto 18.4.1.1 da hasta 4 horas de apoyo a la docencia al presidente y al secretario de academia) y el capítulo 15 (tutorías).',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica', 'Desarrollo Académico'],
    'topics' => ['apoyo a la docencia', 'academias', 'tutorías', 'evaluación de asignaturas'],
    'articles' => [
        [
            'ref' => 'numeral 5.4.1.2 y 5.4.1.3',
            'title' => 'Tipos de curso y duración del periodo',
            'quote' => 'Cada asignatura del plan de estudios es instrumentada a través de cursos, los cuales son de carácter: ordinario, repetición, y especial; y pueden impartirse en periodo semestral o de verano. ... cada curso tendrá una duración de 16 semanas efectivas ... Para el caso del periodo de verano, tendrá una duración de seis semanas efectivas.',
            'summary' => 'El tipo de curso (ordinario, repetición, especial) y el tipo de periodo (semestral 16 semanas efectivas, verano 6 semanas) son atributos del grupo/inscripción. Un periodo semestral debe poder validar 16 semanas efectivas.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus sabe si un periodo es semestral o de verano por su código, pero todavía no cuenta las semanas efectivas ni valida que sean 16 o 6.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'numeral 5.4.2.2 a 5.4.2.5',
            'title' => 'Oportunidades y curso ordinario, repetición y especial',
            'quote' => 'El curso de repetición es cuando el estudiante no alcanzó las competencias en el curso ordinario y cursa la asignatura por segunda vez. Debe cursarse de manera obligatoria en el período posterior ... El curso especial es cuando el estudiante no acreditó la asignatura en curso de repetición y cursa dicha asignatura por tercera vez.',
            'summary' => 'La inscripción debe llevar el número de intento por asignatura (1 ordinario, 2 repetición, 3 especial) y exigir la repetición en el periodo inmediato en que se ofrezca la asignatura; una tercera reprobación implica baja definitiva.',
            'applications' => [
                [
                    'rules' => ['HC-19'],
                    'explanation' => 'Nexus ya lleva el número de oportunidad de cada materia y muestra al alumno qué le toca; la inscripción obligatoria llegará con R3.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 5.4.2.9',
            'title' => 'Mezcla de tipos de curso en un mismo grupo',
            'quote' => 'En un solo curso se pueden inscribir indistintamente estudiantes en ordinario, repetición y especial.',
            'summary' => 'Un grupo puede mezclar alumnos en ordinario, repetición y especial; el tipo de curso va en la inscripción y no en el grupo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Un mismo grupo puede tener alumnos en cualquier oportunidad, porque la oportunidad se guarda en el historial de cada alumno, no en el grupo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 5.4.6.1 a 5.4.6.5',
            'title' => 'Baja parcial y baja temporal',
            'quote' => '... baja parcial en algunas asignaturas en curso ordinario, durante el transcurso de 10 días hábiles a partir del inicio oficial de los cursos, respetando siempre el criterio de carga mínima ... baja temporal ... dentro de los 20 días hábiles a partir del inicio oficial de los cursos.',
            'summary' => 'Baja parcial: solo ordinario (no repetición ni especial), solo alumnos con al menos un semestre cursado, dentro de 10 días hábiles del inicio, sin bajar de la carga mínima; no registra calificación. Baja temporal: total, dentro de 20 días hábiles; fuera de plazo la decide el Comité Académico. Las fechas se calculan del calendario del periodo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus muestra el estatus de baja que trae el SII y no gasta oportunidades por bajas, pero no calcula plazos de baja.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 5.4.6.7 a 5.4.6.9 y 5.4.2.5 a 5.4.2.6',
            'title' => 'Causas de baja definitiva',
            'quote' => 'No acredite una asignatura en curso especial. / Cuando haya agotado los 12 (doce) periodos escolares semestrales permitidos como máximo',
            'summary' => 'Baja definitiva por no acreditar curso especial, por agotar 12 periodos o por indisciplina. Por única vez puede reingresar a otro plan en el mismo instituto previa recomendación del Comité Académico y proceso de admisión.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus ya trata como baja a quien reprueba el curso especial; los demás motivos de baja definitiva aún no se calculan.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 10.4.1.3 y 10.4.1.4',
            'title' => 'Actividades complementarias: créditos',
            'quote' => 'El valor curricular para el conjunto de las actividades complementarias establecidas en el plan de estudios es de cinco créditos, considerando que por cada crédito equivale a veinte horas efectivas y verificables, su cumplimiento debe ser dentro de los seis primeros semestres. ... no deben de tener más de dos créditos asignados.',
            'summary' => '5 créditos totales, 20 horas por crédito, máximo 2 créditos por actividad, cumplimiento en los primeros 6 semestres; no se califica numéricamente sino por nivel de desempeño; lengua extranjera no cuenta como actividad complementaria (10.4.1.10). Se registran en el expediente y en la carga (10.4.1.7, 10.4.1.9).',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus reconoce las actividades complementarias como un tipo de materia que no genera grupos, pero no controla sus créditos ni horas.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
        [
            'ref' => 'numeral 11.4.1.3 a 11.4.1.5',
            'title' => 'Servicio social: créditos y horas',
            'quote' => 'El Servicio Social tiene un valor de 10 créditos en los planes de estudio, donde un crédito equivale a 50 horas. ... Para ser liberado el Servicio Social se tiene que cumplir con los 10 créditos en un periodo no menor de seis meses.',
            'summary' => 'Servicio social = 10 créditos x 50 h = 500 h, duración mínima 6 meses; se puede iniciar al aprobar el porcentaje de créditos de la normativa vigente (el glosario menciona 70% de créditos aprobados). Se registra como requisito del alumno, con evaluación bimestral.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no deja marcar el servicio social como disponible hasta que el alumno tiene el 70 % de créditos; el seguimiento de horas no está.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
        [
            'ref' => 'numeral 12.4.4.5 a 12.4.4.8',
            'title' => 'Requisitos del residente y asignación de proyecto',
            'quote' => 'Acreditación del Servicio Social. Acreditación de todas las actividades complementarias. Tener aprobado al menos el 80% de créditos de su plan de estudios. No contar con ninguna asignatura en condiciones de “curso especial”. ... La asignación de proyectos ... en periodos previos a la elección de la carga académica',
            'summary' => 'Para asignar residencia: servicio social acreditado, actividades complementarias acreditadas, 80% de créditos y sin curso especial. La asignación de proyecto debe ocurrir antes de la selección de carga del periodo; en periodos intermedios solo bajo demanda de la empresa.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'La residencia solo se habilita con 80 % de créditos y servicio social acreditado; faltan otros requisitos del Manual.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
        [
            'ref' => 'numeral 19.4.1.1, 19.4.1.3, 19.4.1.5 y 19.4.1.7',
            'title' => 'Especialidades',
            'quote' => 'La especialidad se debe constituir por un rango de 25 a 35 créditos ... al menos una especialidad y hasta un máximo de tres especialidades por programa educativo ... elegida por el estudiante a partir de haber acreditado el 60% de su plan de estudios. ... por única ocasión podrá solicitar su cambio ... siempre y cuando no haya cubierto el 30% de los créditos',
            'summary' => 'Una especialidad tiene 25-35 créditos, 1 a 3 por programa; el alumno la elige con 60% de créditos; un solo cambio posible si no ha cubierto 30% de los créditos de la especialidad y puede terminar en 12 semestres. Vigencia de la especialidad: mínimo 1 y máximo 3 años (19.4.3.2), se evalúa cada 2 años, ampliación por solo un año y cancelación automática al vencer (19.4.5).',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus respeta el 60 % de créditos para cursar especialidad; el resto de reglas de especialidades no se valida.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
        [
            'ref' => 'numeral 21.4.2 y 21.4.1.1',
            'title' => 'Comité Académico: integración y facultad del Director',
            'quote' => 'Presidente(a): Es el (la) Subdirector(a) Académico(a) ... Jefes(as) de Departamentos Académicos. Jefe(a) de la División de Estudios Profesionales ... Desarrollo Académico ... Servicios Escolares ... El (la) Director(a) del Instituto es el (la) único(a) facultado(a) para autorizar o declinar las propuestas del comité académico.',
            'summary' => 'Casos no previstos (excepciones de carga, bajas fuera de plazo, reingresos, ampliaciones) se resuelven por Comité Académico y dictamen del Director: el sistema debe registrar autorizaciones excepcionales con fuente (acta/dictamen) y no concederlas automáticamente.',
            'applications' => [
                [
                    'rules' => ['HC-08', 'HC-16', 'HC-18'],
                    'explanation' => 'Nexus no concede excepciones en automático y guarda quién y por qué las hizo, pero todavía no registra el dictamen oficial.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 21.4.14.1',
            'title' => 'Calendario de cursos',
            'quote' => 'Ajustes e inclusión de eventos académicos al calendario de cursos, con base en el calendario oficial y las necesidades institucionales.',
            'summary' => 'Los ajustes al calendario de cursos se hacen sobre el calendario oficial y los recomienda el Comité Académico; el calendario del periodo debe poder ajustarse con trazabilidad.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus tiene un calendario por periodo que se puede ajustar con bitácora, pero es el de la carga académica, no el de eventos del curso.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 1 (Capítulo 4) Marco jurídico y Capítulo 5 numeral 5.5',
            'title' => 'Situaciones no previstas',
            'quote' => 'Las situaciones no previstas en el presente Lineamiento serán analizadas por el Comité Académico del Instituto y presentadas como recomendaciones al (a la) Director(a) del Instituto para su dictamen.',
            'summary' => 'Cláusula repetida en los 17 lineamientos: las excepciones no previstas deben pasar por el Comité Académico y el dictamen del Director; no inventar reglas en Nexus sin esa fuente.',
            'applications' => [
                [
                    'rules' => ['HC-16', 'HC-08'],
                    'explanation' => 'Nexus no inventa reglas: lo que la norma no prevé se pregunta y se marca como supuesto hasta que la autoridad lo confirme.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
