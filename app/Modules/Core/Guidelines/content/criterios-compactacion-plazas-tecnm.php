<?php

return [
    'slug' => 'criterios-compactacion-plazas-tecnm',
    'title' => 'Criterios específicos para compactación de plazas, carga frente a grupo de profesores de carrera y regularización de técnicos docentes (oficio SEP 26-10-2023)',
    'issuer' => 'SEP Coordinación Sectorial de Administración de Personal / TecNM Dirección de Personal',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Personal/2025/CRITERIOS ESPECIFICOS PARA LA COMPACTACION DE PLAZAS 2023.pdf',
    'official' => true,
    'date' => '2023-10-26',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Está publicado en la Normateca de Personal 2025 y el ITCJ lo enlaza. Es un documento escaneado: solo se leyó la carátula, así que no se verificó su contenido ni si lo sustituye otro.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Recursos Humanos', 'Subdirección Académica'],
    'topics' => ['carga docente', 'frente a grupo', 'plazas'],
    'articles' => [
        [
            'ref' => 'Consideraciones generales 1.I',
            'title' => 'Compactación de plazas por horas frente a grupo',
            'quote' => 'ostente plazas de jornada y horas de asignatura para hacer un total de: 18-19-20, 28-29-30 y 38-39-40 horas-semana-mes, de manera definitiva (Código10) o provisional sin titular (Código 95) a la correspondiente plaza de medio tiempo, tres cuartos de tiempo o tiempo completo.',
            'summary' => 'Referencia de equivalencia: 18-20 h = 1/2 tiempo, 28-30 h = 3/4, 38-40 h = tiempo completo. Nexus puede usar estos rangos para clasificar la plaza de un docente según horas, pero el criterio fue de aplicación única en 2023, no es regla de carga vigente.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Nexus toma la plaza tal como está registrada (tiempo completo, tres cuartos, medio tiempo o asignatura). No la reclasifica por rangos de horas, porque ese criterio fue un trámite único de 2023 y no una regla de carga vigente.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Consideraciones generales 1.II y 1.III',
            'title' => 'Regularización de técnicos docentes y personal administrativo frente a grupo',
            'quote' => 'La regularización, para que el personal que ostenta plaza de Técnico Docente que se encuentre frente a grupo pueda acceder a las plazas de Profesor de Carrera.',
            'summary' => 'Distinguir en el modelo de plazas: Técnico Docente, Profesor de Carrera, y personal de apoyo con función docente. El proceso es de personal, no de carga; Nexus solo debe registrar el tipo de plaza.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Nexus guarda de qué tipo es cada plaza (profesor de carrera, técnico docente, apoyo) porque de eso dependen las horas frente a grupo. La regularización en sí es un trámite de Recursos Humanos y no se hace en Nexus.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Consideraciones generales 2.I-2.VI',
            'title' => 'Condiciones del proceso de compactación',
            'quote' => 'En el proceso de compactación de plazas sólo participará el personal docente que se encuentre frente a grupo. ... las plazas a compactar correspondan al mismo subsistema y centro de trabajo.',
            'summary' => 'Compactación es trámite presupuestal a solicitud expresa del trabajador, mismo centro de trabajo, sólo docentes frente a grupo y con consentimiento escrito si hay pérdida de percepciones. Nexus no la ejecuta; solo puede reflejar horas/plaza resultantes.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'La compactación la tramita Recursos Humanos con el trabajador. Nexus no la ejecuta; solo lee las plazas que quedaron registradas.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Consideraciones generales 4 y 5',
            'title' => 'Alcance único y responsabilidad de TecNM',
            'quote' => 'Estos criterios se aplicarán por única vez en el presente ejercicio fiscal 2023, por lo que ya no serán sujetos de estos procesos los casos que no hayan sido identificados...',
            'summary' => 'No hay procesos permanentes derivados de estos criterios; no modelar compactación/regularización como flujo recurrente. Las Direcciones Generales (TecNM) garantizan que no se afecte el servicio educativo.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Como estos criterios se aplicaron una sola vez, Nexus no tiene pantallas ni procesos de compactación; no inventa un trámite que ya no existe.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 6.I-6.II',
            'title' => 'Dos plazas de medio tiempo a tiempo completo',
            'quote' => 'Los Profesores que ostenten dos plazas de Carrera de ½ tiempo del mismo nivel se compactarán a la categoría de Profesor de Carrera de Tiempo Completo.',
            'summary' => 'Dos medios tiempos del mismo nivel (o de distinto nivel, con la categoría mayor) equivalen a un tiempo completo; útil para sumar jornada de un docente con dos claves.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Si un docente tiene dos medios tiempos, Nexus suma las horas frente a grupo de cada plaza. No las trata como un tiempo completo, porque esa fusión ya se hizo en 2023 y quedó en sus plazas registradas.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 6.III-6.VII',
            'title' => 'Compactación de horas de asignatura a medio tiempo (16-20 h)',
            'quote' => 'Los profesores que ostenten plazas de Asignatura "A" con 16, 17, 18, 19 o 20 horas-semana-mes, sus claves se compactarán a la categoría de Profesor de Carrera Asociado "A" de medio tiempo.',
            'summary' => '16-20 h de asignatura (A, B; C con 16-17) pasan a medio tiempo (Asociado A/B/C según clave). Umbral de 16 h como piso para medio tiempo; solo referencia de clasificación de plaza.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Quien tiene solo horas de asignatura se mide por esas horas. Nexus no las convierte en medio tiempo; si la plaza cambió, se refleja al actualizarla desde el SII.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 6.VIII-6.IX',
            'title' => 'Jornada más 6-10 horas adicionales',
            'quote' => 'Los Profesores que ostenten plazas de Carrera de ½ y ¾ de tiempo con 6, 7, 8, 9 o 10 horas-semana-mes de Técnico Docente de Asignatura y/o horas de profesor de asignatura, se compactarán a una plaza de Profesor de Carrera de ¾ de Tiempo o Tiempo Completo, respectivamente.',
            'summary' => 'Medio tiempo + 6-10 h = 3/4; 3/4 + 6-10 h = tiempo completo. Aplica igual a técnicos docentes.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Cuando alguien con plaza de carrera tiene horas extra de asignatura, Nexus aplica la tabla del Reglamento docente (art. 149), no la regla de compactación de 2023, que fue única.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 6.X-6.XI',
            'title' => 'Sumas de horas a 3/4 y tiempo completo',
            'quote' => 'que sumen 26, 27, 28, 29 o 30 horas-semana-mes se les asignará plazas de ¾ de tiempo ... que sumen 38, 39, 40, 41 o 42 horas-semana-mes se les asignará plazas de tiempo completo',
            'summary' => 'Rangos de horas: 26-30 h = 3/4 de tiempo; 38-42 h = tiempo completo. Categoría según mayor número de horas (Profesor Asociado C o Técnico Docente Titular B).',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Nexus no deduce el tipo de plaza por la suma de horas; usa el tipo que consta en el nombramiento.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 6.XII-6.XIII',
            'title' => 'Medio tiempo más horas de asignatura',
            'quote' => 'plazas de ½ de tiempo más plazas de profesor de asignatura ... que sumen 11, 12, 13, 14 y 15 horas-semana-mes se les asignará plazas de ¾ de tiempo',
            'summary' => '1/2 tiempo + 11-15 h = 3/4; 1/2 tiempo + 16-20 h = tiempo completo. Refuerza que 1/2 tiempo + 16 h cierra una jornada completa.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Medio tiempo más horas de asignatura se mide con la tabla del Reglamento docente, no con la equivalencia de 2023 a tres cuartos o tiempo completo.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 7',
            'title' => 'Casos fuera de supuestos',
            'quote' => 'Los presentes criterios no serán aplicables a casos que se encuentren en una situación diferente a los supuestos antes mencionados.',
            'summary' => 'Horas o combinaciones fuera de los rangos listados no generan equivalencia automática; Nexus no debe asumir plaza por interpolación.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Si una combinación de horas no encaja en una plaza conocida, Nexus no adivina una equivalencia: usa las horas tal como vienen.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Numeral 8.I',
            'title' => 'Regularización de técnicos docentes',
            'quote' => 'Los Técnicos Docentes que ostenten plazas Titular "C" se regularizarán a una plaza de Profesor Titular "A" con el mismo nivel de la plaza de jornada que ostenta el trabajador.',
            'summary' => 'Único caso de regularización de técnico docente: Titular C pasa a Profesor Titular A de igual nivel de jornada. Dato de catálogo de categorías de plaza.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Nexus conoce las categorías de técnico docente y de profesor titular y las lee del SII. La regularización la hace Recursos Humanos y Nexus muestra la categoría resultante.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
    ],
];
