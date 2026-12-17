<?php

return [
    'slug' => 'reglamento-docente-tecnm',
    'title' => 'Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos',
    'issuer' => 'TecNM, Dirección Jurídica y Departamento de Recursos Humanos',
    'url' => 'https://www.tecnm.mx/pdf/jur%C3%ADdico/REGLAMENTO_DOCENTE.pdf',
    'official' => true,
    'date' => '14 febrero 2008 (PDF modificado en 2019)',
    'version' => '2008',
    'validity' => 'probable',
    'evidence' => 'Sigue enlazado en el menú jurídico y en la Normateca del TecNM (2026). El Lineamiento EDD 2026 y el proceso de promoción 2026 lo citan (arts. 143 a 156 y art. 5). No se halló una versión más nueva ni una abrogación. La portada ya dice Tecnológico Nacional de México.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Recursos Humanos', 'Subdirección Académica'],
    'topics' => ['reglamento docente', 'horas frente a grupo', 'categorías y niveles', 'jornada', 'promoción', 'derechos y obligaciones'],
    'articles' => [
        [
            'ref' => 'art. 13',
            'title' => 'Profesor de asignatura: rango de horas',
            'quote' => '«Son profesores de asignatura, aquéllos cuyo (s) nombramiento (s) fluctúa (n) entre 1 y 19 horas semanales»',
            'summary' => 'El nombramiento de asignatura va de 1 a 19 h/semana; validar el tope al registrar plazas y carga.',
            'applications' => [
                [
                    'rules' => ['PL-05'],
                    'explanation' => 'Una plaza de asignatura de más de 19 h se acepta pero se avisa en la ficha del docente y al importar; no se bloquea.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 14',
            'title' => 'Profesor de carrera: rango de horas',
            'quote' => '«poseen nombramientos de 20 a 40 horas semanales ... se ocupan de la docencia ... y demás funciones establecidas en el artículo 27»',
            'summary' => 'Carrera = 20 a 40 h; el resto del tiempo se asigna a funciones del art. 27, no solo a grupo.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Una plaza de carrera es de 20 a 40 horas. Nexus la guarda así y mide las clases frente a grupo; el resto de la jornada (apoyo a la docencia) aún no se captura como actividades.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 17',
            'title' => 'Asignatura sin horas de preincorporación',
            'quote' => '«tienen la obligación de impartir cátedra, según el número de horas que indique su nombramiento y no podrá tener horas de pre incorporación»',
            'summary' => 'No sumar horas de preincorporación a docentes de asignatura nuevos.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no maneja horas de preincorporación, así que no las suma a nadie. Por ahora no hay nada que validar.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 23',
            'title' => 'Modalidades de tiempo de carrera',
            'quote' => '«a) Tiempo completo, con 40 horas semanales b) Tres cuartos de tiempo, con 30 horas semanales c) Medio tiempo, con 20 horas semanales»',
            'summary' => 'Catálogo de dedicación: 40/30/20 h; la jornada puede ser continua o discontinua.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Las plazas de carrera de Nexus son de 40, 30 o 20 horas, igual que el reglamento. Nexus no distingue si la jornada es continua o discontinua.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 24 (y 46, 71)',
            'title' => 'Combinación de nombramientos de carrera y asignatura',
            'quote' => '«Los profesores de carrera de tiempo completo, no podrán tener nombramientos de asignatura ni de preincorporación. Los profesores de carrera de tres cuartos de tiempo y ... medio tiempo, podrán tener hasta 9 horas de asignatura»',
            'summary' => 'Tiempo completo: 0 h de asignatura; 3/4 y 1/2 tiempo: máximo 9 h de asignatura. Los arts. 46 (investigadores) y 71 (técnicos de carrera) repiten la regla.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'El reglamento prohíbe horas de asignatura a quien es de tiempo completo y limita a 9 a los de tres cuartos y medio tiempo. Nexus acepta lo que trae el SII sin bloquearlo; la validación queda pendiente.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 26',
            'title' => 'Categorías y niveles de profesor de carrera',
            'quote' => '«Los profesores de carrera tendrán tres categorías: Asistente, Asociado, Titular ... superior, cada categoría tendrán tres niveles: A, B y C»',
            'summary' => 'La categoría y nivel (Asistente/Asociado/Titular, A-C) determinan las horas frente a grupo; deben ser atributos del nombramiento.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'La categoría de cada plaza determina cuántas horas da el docente frente a grupo, y Nexus la guarda en la plaza. Si falta, se asume titular hasta confirmarlo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 27',
            'title' => 'Funciones del profesor de carrera además de las horas de clase',
            'quote' => '«además de impartir el número de horas de clase frente a grupo ... podrán participar ... en el tiempo restante en: a) La elaboración de programas de estudio ... d) La prestación de asesorías docentes a estudiantes y pasantes, o ... labores de extensión y servicio social»',
            'summary' => 'Las horas no frente a grupo se registran como actividades de apoyo (asesoría, material didáctico, programas, servicio social). Útil para el catálogo de actividades de carga no frente a grupo.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Nexus aún no registra las actividades de apoyo del docente de carrera (asesorías, material, servicio social). Solo planea sus clases.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 53 a 56',
            'title' => 'Directivos y funcionarios docentes; funcionarios dan cátedra',
            'quote' => '«Los funcionarios docentes, participarán en la dirección y organización de los Institutos ... teniendo obligación de impartir cátedra frente a grupo.» Funcionarios: «Los Jefes de División, Los Jefes de Departamento, ... Jefes de Centro de Cómputo, ... Centro de Información»',
            'summary' => 'Jefes de departamento/división siguen teniendo carga frente a grupo; no excluirlos del cálculo. Designación: directivos por la Subsecretaría; funcionarios por el Director con acuerdo de la Dirección General (art. 56). Es la base de la estructura de puestos.',
            'applications' => [
                [
                    'rules' => ['SEL-27', 'HC-21', 'PL-04'],
                    'explanation' => 'Los jefes de departamento también dan clase. Nexus los mantiene en el cálculo de carga y deja que su carga la capture el jefe cuando corresponde.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 57',
            'title' => 'Función de confianza y vuelta al nombramiento docente',
            'quote' => '«una vez terminado el desempeño de la función de confianza ... regresará a desempeñar las labores inherentes al nombramiento docente que posea»',
            'summary' => 'Al terminar un nombramiento de puesto (jefe) la persona retoma su plaza docente; el modelo de puestos y nombramientos debe conservar la plaza docente.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Ser jefe es un nombramiento aparte con fechas. Al terminar, la persona conserva su plaza de docente.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 125',
            'title' => 'Quién puede pedir apertura de plazas',
            'quote' => '«Pueden solicitar a la Dirección del Instituto, que se abra un concurso de oposición: a) El Subdirector del área docente b) El Jefe de la División de Estudios Superiores, el de Estudios Técnicos o el Coordinador del Centro de Graduados ...»',
            'summary' => 'Solicitar plazas corresponde a Subdirección académica y jefaturas de división; no al jefe de departamento. Referencia para permisos sobre vacantes.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus todavía no gestiona la apertura de plazas ni los concursos; eso se hace fuera del sistema.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 107 a 110',
            'title' => 'Ingreso interino, límites y preferencia por licencia',
            'quote' => '«El nombramiento ... de nuevo ingreso ... deberá ser limitado a seis meses» y «En caso de plazas docentes vacantes por licencia, tendrá preferencia ... los profesores de base (definitivos) de la asignatura requerida, siempre y cuando se encuentren dentro de los límites ... de horas máximas permitidas, y que los horarios ... no los tenga comprometidos.»',
            'summary' => 'Al cubrir una licencia, sugerir primero a docentes de base de la asignatura, sin rebasar el tope de horas ni chocar horarios; el interino por licencia no pasa de 6 meses.',
            'applications' => [
                [
                    'rules' => ['HC-09', 'HC-16', 'SEL-05'],
                    'explanation' => 'Nexus sugiere docentes por experiencia y horas, pero no distingue interinos ni licencias; esa preferencia del reglamento no está modelada.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 132',
            'title' => 'Concurso previo en la asignatura',
            'quote' => '«No se requerirá el concurso de oposición para ingreso, cuando el profesor que se haga cargo de un nuevo grupo, ya haya presentado y aprobado en el Instituto correspondiente, el concurso de oposición en la asignatura que se vaya a impartir.»',
            'summary' => 'Un docente con concurso aprobado en una asignatura puede tomar nuevos grupos de ella; permite registrar asignaturas aprobadas por docente como criterio de asignación.',
            'applications' => [
                [
                    'rules' => ['EXP-01', 'EXP-05'],
                    'explanation' => 'Nexus guarda en qué materias tiene experiencia cada docente y la usa para sugerir, pero no registra si aprobó concurso de oposición en ella.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 140',
            'title' => 'Asignatura: horas según nombramiento y horario de la autoridad',
            'quote' => '«El personal docente de asignatura, tiene la obligación de impartir cátedra según el número de horas que especifique su nombramiento y de acuerdo con el horario que establezcan las autoridades del Instituto.»',
            'summary' => 'Las horas frente a grupo de asignatura son las del nombramiento; el horario lo fija la institución.',
            'applications' => [
                [
                    'rules' => ['PL-01', 'HC-08'],
                    'explanation' => 'El docente de asignatura da las horas de su nombramiento y el horario lo arma la institución, no él.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 142',
            'title' => 'Horas frente a grupo, carrera de media superior',
            'quote' => '«a) Los titulares de: Tiempo completo, 26 horas ... Tres cuartos, 20 ... Medio tiempo, 14 ... b) Los asociados: 28 / 22 / 14 ... c) Los asistentes: 30 / 24 / 16»',
            'summary' => 'Tabla de horas frente a grupo para nivel medio superior (relevante solo si hay oferta de ese nivel).',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Esta tabla es para bachillerato tecnológico. El ITCJ lo no imparte en Nexus, así que no se usa.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 143',
            'title' => 'Horas frente a grupo, profesor de carrera de superior',
            'quote' => '«a) Los titulares de: Tiempo completo, 22 horas semanales, Tres cuartos de tiempo, 16 ... Medio tiempo, 12 ... b) Los asociados: 24 / 18 / 12 ... c) Los asistentes: 26 / 20 / 14»',
            'summary' => 'Tabla base de horas frente a grupo por categoría y dedicación: Titular 22/16/12, Asociado 24/18/12, Asistente 26/20/14 (TC/3/4/MT). Es la meta de carga por docente.',
            'applications' => [
                [
                    'rules' => ['PL-01', 'SEL-05'],
                    'explanation' => 'Las horas frente a grupo de cada docente de carrera salen de la tabla del reglamento por categoría y jornada, y son su meta de carga.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 144',
            'title' => 'Horas frente a grupo, profesor investigador',
            'quote' => '«Los titulares de: Tiempo completo, 12 horas semanales, Tres cuartos de tiempo, 10 ... Medio tiempo, 6 ... El resto del tiempo ... a los proyectos de investigación»',
            'summary' => 'Investigadores titulares: 12/10/6 h frente a grupo; el resto a proyectos de investigación.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Los investigadores titulares tienen menos clases (12, 10 o 6 horas), y Nexus lo aplica.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 145 y 146',
            'title' => 'Horas frente a grupo, técnicos docentes de carrera',
            'quote' => '«Los técnicos docentes de carrera de enseñanza superior, podrán impartir cátedra ... a) Los titulares de: Tiempo completo, 36 horas ... Tres cuartos de tiempo, 28 ... Medio tiempo, 18» (igual para asociados y auxiliares; media superior en art. 145)',
            'summary' => 'Técnicos docentes de carrera: 36/28/18 h para todas las categorías; la impartición es opcional («podrán»).',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Los técnicos docentes de carrera tienen hasta 36, 28 o 18 horas de clase. Nexus las usa como su meta, aunque para ellos dar clase es opcional.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 147',
            'title' => 'Tolerancia de ±2 h y 50% de apoyo para preparación',
            'quote' => '«se deberá ajustar al límite inmediato superior o inferior más cercano, sin que la diferencia exceda de dos horas, en cada caso. Todas las horas que el personal docente no dedique a impartir clases, las dedicará ... a otras actividades de apoyo a la docencia ... de las cuales el 50% le serán asignadas a la preparación, control y evaluación de las materias que imparta.»',
            'summary' => 'Regla de validación de carga: horas frente a grupo = tabla de los arts. 142-146 con tolerancia de ±2 h. Las horas restantes se registran como apoyo a la docencia y la mitad es preparación/control/evaluación.',
            'applications' => [
                [
                    'rules' => ['HC-08', 'PL-01', 'SEL-05'],
                    'explanation' => 'El reglamento fija la banda de horas frente a grupo por categoría. El ITCJ aprobó una excepción: Nexus avisa y deja pasar la banda de más o menos 2 h con oficio de conformidad del docente.',
                    'verdict' => 'approved_exception',
                    'decided_on' => '2026-11-26',
                    'decision' => 'Excepción aprobada por el ITCJ: Nexus avisa y deja pasar la banda de ±2 h con oficio de conformidad del docente. El registro del oficio en Nexus es tarea pendiente.',
                ],
                [
                    'rules' => ['PL-04', 'SEL-05'],
                    'explanation' => 'Solo la plaza de asignatura pasa a honorarios, tras algunas horas sobre su nombramiento (parámetro, de fábrica 2); a un docente de carrera que se pasa de su banda Nexus le pide oficio de conformidad.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 148',
            'title' => 'Cubrir el tiempo contratado',
            'quote' => '«deberá cubrir totalmente el tiempo contratado en alguna o algunas de las funciones de docencia, investigación, extensión o apoyo docente, debiendo desempeñarlas en los horarios y lugares definidos»',
            'summary' => 'La carga debe sumar el total contratado (horas de grupo + apoyo); alertar si queda tiempo sin asignar.',
            'applications' => [
                [
                    'rules' => ['SEL-05', 'HC-08'],
                    'explanation' => 'Nexus avisa si a un docente le faltan clases según su plaza. No revisa todavía que el resto de su tiempo contratado esté asignado.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 149',
            'title' => 'Horas de asignatura de docentes de 1/2 y 3/4 de tiempo',
            'quote' => '«Nombramientos asignatura 1→1, 2→1, 3→2, 4→2, 5→3, 6→3, 7→4, 8→4, 9→5 horas frente a grupo. Las horas que no se apliquen ante grupo, deberán ser aplicadas en actividades de apoyo a la docencia»',
            'summary' => 'Tabla de conversión: de las horas de asignatura de un docente de carrera, solo aproximadamente la mitad (redondeo hacia arriba) va frente a grupo (n → ceil(n/2)); el resto es apoyo.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Si un docente de carrera tiene además horas de asignatura, solo la mitad (redondeada hacia arriba) cuenta como clase frente a grupo, tal como dice la tabla del reglamento.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 154',
            'title' => 'Jornada continua o discontinua',
            'quote' => '«La jornada de trabajo, podrá ser continua o discontinua de acuerdo a las necesidades del Instituto Tecnológico correspondiente.»',
            'summary' => 'La jornada del docente puede ser continua o discontinua según las necesidades del Instituto; Nexus no la restringe.',
            'applications' => [],
        ],
        [
            'ref' => 'art. 157',
            'title' => 'Horario diario de actividades',
            'quote' => '«El inicio y terminación de las actividades docentes diarias de los Institutos Tecnológicos, será de las 7 a las 22 horas de lunes a viernes, excepto en aquellos Institutos en que así lo convengan las autoridades y el personal docente de que se trate»',
            'summary' => 'Rejilla de horarios: lunes a viernes, 7:00 a 22:00 por defecto; otra franja requiere convenio con el docente. Se puede configurar por campus.',
            'applications' => [
                [
                    'rules' => ['HC-04'],
                    'explanation' => 'Los horarios caben en una ventana configurable por modalidad. El reglamento permite de 7 a 22 h; Nexus viene con 7 a 21 y se puede cambiar.',
                    'verdict' => 'complies',
                ],
                [
                    'rules' => ['PS-01', 'PS-03', 'MS2', 'HC-04'],
                    'explanation' => 'El reglamento fija el horario de lunes a viernes. Por convenio institucional, Nexus usa el sábado en EAD y en los campus que lo traen en sus días.',
                    'verdict' => 'approved_exception',
                    'decided_on' => '2026-12-14',
                    'decision' => 'Excepción por convenio institucional: Nexus usa el sábado en EAD y en los campus que lo traen en sus días.',
                ],
            ],
        ],
        [
            'ref' => 'art. 155',
            'title' => 'Plaza de asignatura: 1 a 19 horas y máximo de tres materias',
            'quote' => '«laborarán según las horas consideradas en su nombramiento, entre 1 y 19 horas, y en ningún caso se les asignarán más de tres materias diferentes.»',
            'summary' => 'Profesores y técnicos docentes de asignatura laboran de 1 a 19 horas según su nombramiento y no se les asignan más de tres materias diferentes.',
            'applications' => [
                [
                    'rules' => ['PL-05'],
                    'explanation' => 'Una plaza de asignatura de más de 19 h se acepta pero se avisa en la ficha del docente y al importar; no se bloquea.',
                    'verdict' => 'complies',
                ],
                [
                    'rules' => ['HC-24'],
                    'explanation' => 'HC-24 avisa con tope de 3 materias distintas en lo que se llega a una conclusión; la jefa del usuario habló de 4 o 5.',
                    'verdict' => 'to_review',
                    'issue' => 1185,
                ],
            ],
        ],
        [
            'ref' => 'art. 156',
            'title' => 'Jornada de carrera y máximo de tres materias',
            'quote' => '«De tiempo completo, 40 horas a la semana; de tres cuartos de tiempo, 30 horas a la semana; de medio tiempo, 20 horas a la semana. En ningún caso se les asignará más de tres materias diferentes.»',
            'summary' => 'Docentes de carrera laboran 40, 30 o 20 horas a la semana según su plaza y no se les asignan más de tres materias diferentes. Se cuentan materias diferentes, no grupos.',
            'applications' => [
                [
                    'rules' => ['HC-24'],
                    'explanation' => 'HC-24 avisa con tope de 3 materias distintas en lo que se llega a una conclusión; la jefa del usuario habló de 4 o 5.',
                    'verdict' => 'to_review',
                    'issue' => 1185,
                ],
            ],
        ],
        [
            'ref' => 'art. 10 fr. X y art. 11 fr. XIII',
            'title' => 'Horario asignado y cambios',
            'quote' => '«Conservar el horario de labores que le sea asignado en cada período o solicitar con oportunidad el cambio del mismo.» / «No modificar los horarios de clase, salvo autorización de las autoridades del Instituto.»',
            'summary' => 'Todo cambio de horario de un docente publicado requiere autorización y registro en bitácora; el docente puede solicitarlo con oportunidad.',
            'applications' => [
                [
                    'rules' => ['CR-01', 'CR-04', 'HC-18', 'HC-15'],
                    'explanation' => 'Cambiar un horario ya publicado requiere una solicitud que el jefe aprueba, y todo queda en la bitácora.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 10 fr. IX',
            'title' => 'Notificación por escrito de resoluciones',
            'quote' => '«Ser notificado por escrito de las resoluciones que afecten su situación docente en los Institutos Tecnológicos.»',
            'summary' => 'Cambios de carga o nombramiento que afecten al docente deben notificarse y dejar constancia (correo/bitácora).',
            'applications' => [
                [
                    'rules' => ['HC-18', 'CR-01', 'CR-04', 'AC-07'],
                    'explanation' => 'Nexus deja constancia de los cambios en la bitácora. Avisar por escrito al docente de cada cambio todavía no es automático.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 10 fr. XII',
            'title' => 'Adscripción a materias equivalentes tras cambio de plan',
            'quote' => '«Los profesores con nombramiento base (definitivo) podrán ser adscritos, previa capacitación, a materias equivalentes o afines de un nuevo plan de estudios, cuando por reformas se modifiquen o supriman las asignaturas que impartan.»',
            'summary' => 'Al migrar planes, los docentes de base de materias suprimidas se reasignan a materias equivalentes del plan nuevo; el sistema debe guardar equivalencias de materias y la capacitación.',
            'applications' => [
                [
                    'rules' => ['EXP-03', 'EXP-01', 'EXP-05'],
                    'explanation' => 'Nexus guarda equivalencias entre materias para sugerir docentes, pero no reasigna automáticamente a docentes de base cuando cambia un plan.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 11 fr. V, VI y VII',
            'title' => 'Programación, exámenes e informe por periodo',
            'quote' => '«Diseñar y presentar al inicio del semestre la programación de las actividades docentes ...», «Aplicar exámenes de acuerdo al calendario oficial del Instituto» y «Presentar ... al final de cada período escolar un informe sobre el resultado de las actividades realizadas»',
            'summary' => 'El periodo requiere entregables del docente: programación al inicio, exámenes conforme al calendario y un informe final. Se pueden modelar como hitos/fechas de captura del periodo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus controla las fechas de la carga académica, no las entregas del docente (programación, exámenes, informe).',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 11 fr. IV',
            'title' => 'Evaluación y calificación a cargo del docente',
            'quote' => '«Impartir enseñanza, organizar y coordinar el proceso de aprendizaje, evaluar y calificar los conocimientos y capacidades prácticas de los alumnos»',
            'summary' => 'La captura de calificaciones es responsabilidad del docente asignado al grupo; el permiso de captura sigue a la carga.',
            'applications' => [
                [
                    'rules' => ['HC-19'],
                    'explanation' => 'La captura de calificaciones llegará con inscripción en una etapa posterior; por ahora no es parte de Nexus.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'art. 11 fr. XII',
            'title' => 'Control de asistencia docente',
            'quote' => '«Asistir con puntualidad ... registrando la asistencia mediante el sistema de control establecido por la Institución.»',
            'summary' => 'Las horas asignadas son la base del control de asistencia del docente. Fuera del alcance de R1.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El registro de asistencia del docente no forma parte de esta entrega de Nexus.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 159 (A, II y III)',
            'title' => 'Licencias con goce para cursos o congresos',
            'quote' => '«no podrán exceder de 15 días hábiles en un semestre.»',
            'summary' => 'Las ausencias autorizadas por cursos/congresos pueden afectar la carga del periodo (tope de 15 días hábiles por semestre); posible regla para sustituciones.',
            'applications' => [
                [
                    'rules' => ['HC-09'],
                    'explanation' => 'Nexus no registra licencias por cursos o congresos; solo la disponibilidad que declara el docente.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 160',
            'title' => 'Comisiones administrativas internas',
            'quote' => '«El Director del Instituto, podrá conferir comisiones a los miembros del personal docente, para desempeñar dentro de la propia institución funciones administrativas, contando con la anuencia del interesado.»',
            'summary' => 'Las comisiones administrativas se registran con la anuencia del docente y reducen su carga de apoyo (no es automático).',
            'applications' => [
                [
                    'rules' => ['PL-03', 'HC-22'],
                    'explanation' => 'Nexus considera las horas administrativas de quien tiene plaza de apoyo para no pasar de 42 horas, pero no registra comisiones internas.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 90 a 93',
            'title' => 'Año sabático',
            'quote' => '«El personal docente de tiempo completo, podrá solicitar cada seis años ... el goce de un año sabático ... La solicitud deberá presentarse, cuando menos seis meses antes de su inicio»',
            'summary' => 'Un docente en sabático queda sin carga frente a grupo; el sistema debe permitir marcar la licencia y excluirlo de la asignación en ese periodo. Solo tiempo completo.',
            'applications' => [
                [
                    'rules' => ['HC-09'],
                    'explanation' => 'Nexus aún no marca a un docente en año sabático. Hoy se maneja con su disponibilidad o dándolo de baja del periodo.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'art. 3',
            'title' => 'Revisión del reglamento',
            'quote' => '«El presente Reglamento será revisado cada dos años, o antes a solicitud de cualquiera de las partes»',
            'summary' => 'Los topes de carga están sujetos a revisión; deben ser parámetros configurables (no constantes en código) y con referencia al artículo.',
            'applications' => [
                [
                    'rules' => ['CF-S7'],
                    'explanation' => 'Algunos topes de Nexus se cambian desde Parámetros, pero las tablas de horas del reglamento están fijas en el código. Si el reglamento se revisa, hay que actualizar el sistema.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
    ],
];
