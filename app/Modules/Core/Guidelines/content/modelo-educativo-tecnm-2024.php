<?php

return [
    'slug' => 'modelo-educativo-tecnm-2024',
    'title' => 'Modelo Educativo del Tecnológico Nacional de México',
    'issuer' => 'TecNM',
    'url' => 'https://www.tecnm.mx/archivos/slider/Modelo_Educativo_del_TecNM_digital_orig.pdf?documento=35',
    'official' => true,
    'date' => '2024-12',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'PDF de diciembre de 2024, 146 pp. Lo enlaza virtual.tecnm.mx como modelo educativo. No encontré uno posterior.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica'],
    'topics' => ['modelo educativo', 'competencias', 'modalidades'],
    'articles' => [
        [
            'ref' => 'Antecedentes, \'Modelo Educativo para el Siglo XXI\' (p. 21) y Figura 4 (p. 22)',
            'title' => 'Creditos y estructura de bloques del plan de estudios (historico, modelo 2004/2012)',
            'quote' => '«La distribución de asignaturas para todo programa de estudios tomó como referencia el Sistema Nacional para la Asignación y Transferencia de Créditos Académicos (SATCA)». Figura 4: Estructura Genérica (200 a 210 créditos), Especialidad (25 a 35), Residencia Profesional (10), Actividades Complementarias (5) y Servicio Social (10).',
            'summary' => 'Solo referencia historica del modelo anterior (2012), no norma del modelo 2024. El Modelo 2024 no fija creditos ni topes de carga. Nexus no debe tomar estas cifras como regla vigente; los creditos, la retícula y las cargas del alumno se rigen por los lineamientos academicos vigentes, que este documento no contiene.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las cifras de créditos del modelo anterior son solo historia. Nexus no las usa como regla: cada plan trae sus propios créditos y los requisitos de avance salen de los lineamientos académicos vigentes.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '2.1.1 Consideraciones para la elaboración de planes de estudio (pp. 73-79)',
            'title' => 'Relaciones entre componentes del plan: sincronicas, diacronicas y transversales',
            'quote' => '«En el diseño de todo plan de estudios que desarrolle el TecNM es importante considerar, por lo menos, tres tipos de relaciones entre sus componentes: Sincrónicas ... Diacrónicas ... Transversales». Sobre diacronia: «...es importante que en la construcción de los planes de estudio y de los programas de asignatura se cuide la lógica racional de los conocimientos disciplinarios, para que no se rompan las relaciones de diacronía».',
            'summary' => 'La retícula debe respetar la secuencia entre asignaturas (diacronia: antecedentes/seriacion) y agrupar por semestre o modulo lo que converge en el mismo momento (sincronia). Es un principio de diseño, no una regla de validacion explicita; justifica modelar prerrequisitos y no permitir cursar una asignatura sin sus conocimientos previos. Los componentes enumerados incluyen asignaturas, practicas, proyectos, servicio social, residencias profesionales y esquemas duales.',
            'applications' => [
                [
                    'rules' => ['HC-19', 'HC-03', 'SC-01', 'SC-07'],
                    'explanation' => 'Las materias tienen un orden lógico (unas dependen de otras) y las del mismo semestre se cursan juntas. Por eso Nexus guarda la seriación, no permite inscribir sin ella y cuida que las materias del mismo semestre no se empalmen.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '2.1.1 Consideraciones, componentes del plan de estudios (p. 77)',
            'title' => 'Servicio social, residencias profesionales y esquemas duales como componentes del plan',
            'quote' => '«...en la elaboración del plan de estudios se establecen los componentes necesarios (ejes transversales, asignaturas, prácticas, proyectos, servicio social, residencias profesionales, esquemas duales, entre otros), así como sus interrelaciones».',
            'summary' => 'Servicio social y residencia profesional son componentes del plan de estudios y deben poder representarse como tales en Nexus. El documento NO fija horas, creditos, requisitos de inscripcion ni procedimiento; estos estan en los lineamientos especificos de servicio social y residencias, que este PDF no contiene.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Servicio social y residencia forman parte del plan, así que Nexus los registra como materias especiales que no abren grupos de clase y que piden cierto avance de créditos. El seguimiento detallado de cada trámite aún no está en Nexus.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '2.1.3 Diseño Instruccional TecNM (pp. 83-85)',
            'title' => 'Evaluacion como medio de seguimiento formativo; diseño instruccional valido para cualquier modalidad',
            'quote' => '«...el diseño instruccional empleado en cualquier tipo de modalidad debe contemplar todos los elementos básicos de la propuesta pedagógica institucional (espacio, estudiantes, asesores, contenidos educativos, medios y andamiajes)». «...la evaluación será considerada como el medio para observar las trayectorias ... de evaluación no excluyente». «...todo diseño instruccional sea evaluado de manera puntual y permanente».',
            'summary' => 'Respalda que Nexus trate modalidades (presencial, a distancia, mixta) con un perfil por modalidad y que los espacios (salones/aulas) sean parte del diseño instruccional. Principio de evaluacion formativa y \'no excluyente\'; sin plazos ni formulas.',
            'applications' => [
                [
                    'rules' => ['HC-04', 'HC-14'],
                    'explanation' => 'El modelo pide que cualquier modalidad (presencial, a distancia, mixta) cuente con todos sus elementos. Nexus maneja cada modalidad con su propio perfil de horarios y reglas, sin atar nada a una modalidad en particular.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '1.5.1 Principios, \'Equidad y excelencia\' (p. 45)',
            'title' => 'Condiciones institucionales para la excelencia: infraestructura, personal con perfil, planes pertinentes',
            'quote' => '«La infraestructura necesaria y adecuada para cumplir con sus funciones, entre la cual se contemplan espacios áulicos, laboratorios, mobiliario y equipo...». «Personal con el perfil profesional y laboral adecuado para desempeñar las funciones que le son asignadas, considerando, además, su participación en procesos de formación y actualización permanentes».',
            'summary' => 'Principio general: la asignacion de docentes y de espacios debe responder al perfil profesional/laboral del docente y a la adecuacion de los espacios (aulas, laboratorios). Respalda que Nexus compare perfil docente con asignatura y tipo de espacio con tipo de asignatura. No hay horas ni topes.',
            'applications' => [
                [
                    'rules' => ['HC-05', 'HC-06', 'HC-10', 'HC-11', 'HC-16'],
                    'explanation' => 'Para dar buena educación hacen falta el espacio y la persona adecuados. Nexus revisa que el salón tenga la capacidad y el tipo que pide la materia, y ordena a los docentes por su perfil; si se elige a otro, pide anotar el motivo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '2.2 Docencia (pp. 96-101)',
            'title' => 'Perfil y formacion docente; no se fijan horas ni carga',
            'quote' => '«...el ejercicio docente promoverá el respeto a los derechos humanos y al medio ambiente». «...los programas de formación y actualización docente (independientemente del nivel educativo en el que participen), se sustentan en los principios y ejes de este Modelo Educativo». Los docentes se organizan en categorías formativas y \'Docente TecNM\'; la formación \'podrán vincularse a los procesos de evaluación docente\'.',
            'summary' => 'El modelo describe competencias docentes (empatica, prospectiva, cognitiva, comunicativa, didactico-disciplinar, creativa, ciudadana, investigativa) y formacion/actualizacion permanente, pero NO fija horas frente a grupo, topes, tipos de plaza ni carga academica. Nexus debe tomar esas reglas del reglamento/lineamientos de personal docente, no de este documento. Posible uso: registrar formacion docente y evaluacion docente como datos asociados al profesor.',
            'applications' => [
                [
                    'rules' => ['HC-08', 'HC-22'],
                    'explanation' => 'El Modelo Educativo describe cómo debe ser un docente, pero no cuántas horas debe dar. Esas horas y topes los toma Nexus del reglamento del personal docente, no de este documento.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '3 Dimensión organizacional, función de administración (p. 113-114)',
            'title' => 'Sistemas de informacion administrativa: manejo de datos con transparencia y confidencialidad',
            'quote' => '«...las innovaciones tecnológicas empleadas en las diversas instancias administrativas para el manejo de los datos debe garantizar el principio de mejora continua, operados desde la transparencia y la confidencialidad. De esta forma, se utiliza de manera responsable la información actualizada y sistematizada para generar los cambios necesarios». Y: «...respeto a los derechos humanos tanto de la comunidad institucional como de los miembros de la sociedad con los que se relacionan».',
            'summary' => 'Unica mencion de proteccion de datos del documento: los sistemas administrativos deben operar con transparencia y confidencialidad. Es un principio, sin articulado de la LGPDPPSO ni plazos; Nexus debe citarlo como respaldo del control de acceso por alcance y de la bitacora, pero apoyarse en la normativa de proteccion de datos personales para reglas concretas.',
            'applications' => [
                [
                    'rules' => ['HC-18', 'AC-22', 'AC-23'],
                    'explanation' => 'Los datos de las personas deben manejarse con transparencia y confidencialidad. Nexus muestra a cada quien solo lo de su alcance, guarda una bitácora que nadie puede borrar y publica su aviso de privacidad.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '3 Dimensión organizacional, función de planeación e innovación (pp. 115-117)',
            'title' => 'Organizar la planta docente segun las necesidades educativas de la comunidad estudiantil',
            'quote' => '«...fortalece la capacidad de las administraciones de cada uno de los Institutos Tecnológicos para utilizar sus recursos financieros y materiales, así como organizar a su planta docente en función de las necesidades educativas de la comunidad estudiantil».',
            'summary' => 'Principio que respalda que la carga docente y los grupos se determinen a partir de la demanda real de alumnos (no al reves). Es la unica referencia a organizar la planta docente; no establece procedimiento, horas ni plazos.',
            'applications' => [
                [
                    'rules' => ['HC-17', 'HC-20'],
                    'explanation' => 'La planta docente debe organizarse según lo que los alumnos necesitan. Por eso Nexus primero calcula cuántos alumnos se esperan por carrera, de ahí salen los grupos y solo después se asignan docentes.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '3 Dimensión organizacional, estructuras organizacionales (p. 114-115)',
            'title' => 'Diseño y actualizacion de estructuras organizacionales con inclusion e igualdad',
            'quote' => '«En el diseño y actualización de las estructuras organizacionales, la perspectiva intercultural deberá contribuir a crear las condiciones de inclusión e igualdad...». «...a través de la Gestión de la Calidad ... contextualizarse y adaptarse los indicadores que evalúan la mejora continua...».',
            'summary' => 'Respalda que la estructura de departamentos y puestos de cada instituto se adapte al contexto del plantel, sin imponer una organigrama unico ni nombres de departamentos. Nexus debe seguir configurable por campus/unidad (no codificar estructura rigida).',
            'applications' => [
                [
                    'rules' => ['GD-01'],
                    'explanation' => 'Cada plantel tiene su propia estructura. Nexus no la fija en el código: campus, departamentos, puestos y modalidades se configuran, de modo que se adaptan al contexto de cada instituto.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '4.3 Intercambio académico, cultural y deportivo (p. 131)',
            'title' => 'Servicio social y residencias profesionales: finalidad y lugar de realizacion',
            'quote' => '«...mediante el servicio social y las prácticas, estancias o residencias profesionales, el estudiantado complete su formación en contextos afines a sus áreas de conocimiento. Estas podrán llevarse a cabo en organizaciones sociales o comunitarias y no solamente en empresas de sectores urbanos. A través del servicio social, el estudiantado participa en la sociedad diseñando soluciones a problemas que presentan instituciones públicas y sociales».',
            'summary' => 'El servicio social puede realizarse en organizaciones sociales o comunitarias, no solo en empresas, y la residencia en contexto laboral con enfasis en etica profesional; Nexus no debe restringir los tipos de organizacion receptora. NO define horas (p. ej. 480), requisitos, duracion, ni plazos: esos datos no estan en este documento.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El servicio social puede hacerse en organizaciones sociales y no solo en empresas. Nexus no limita dónde se realiza; solo verifica el avance de créditos que piden los lineamientos.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => '1.5.1 Principios, \'Mejora continua\' (pp. 43-44)',
            'title' => 'Evaluacion y revision continua de objetivos y procesos del servicio educativo',
            'quote' => 'Segun el texto, los procesos, objetivos y metas «son establecidos, pero también revisados constantemente» y la mejora continua «está involucrada en todo el sistema», no solo en un ambito segmentado o departamentalizado.',
            'summary' => 'Respalda revisiones periodicas de los datos y procesos (cada periodo) y colaboracion horizontal entre areas en lugar de silos. Sin plazos ni calendario.',
            'applications' => [
                [
                    'rules' => ['HC-14', 'HC-15', 'RA-01', 'RA-04'],
                    'explanation' => 'Los procesos deben revisarse siempre y no por departamentos aislados. Nexus pide validar los catálogos cada periodo, reanaliza la carga con la demanda real y deja que los departamentos se coordinen en un mismo sistema.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
