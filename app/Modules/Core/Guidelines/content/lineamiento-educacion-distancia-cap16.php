<?php

return [
    'slug' => 'lineamiento-educacion-distancia-cap16',
    'title' => 'Capítulo 16. Lineamiento para la Operación de Educación a Distancia (modalidades no escolarizada a distancia y mixta), del Manual de Lineamientos Académico-Administrativos 2015',
    'issuer' => 'TecNM Dirección de Docencia e Innovación Educativa',
    'url' => 'https://losreyes.tecnm.mx/Documentos/Normativos/Lineamientos/Academico%20Administrativo/12.pdf',
    'official' => false,
    'date' => '2015-10 (PDF 2017)',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Es una copia no oficial alojada en otro tecnológico, pero es la que enlaza la página oficial de TecNM Virtual. No se halló una versión posterior. El original es el capítulo 16 del Manual de lineamientos 2015, publicado en tecnm.mx. El PDF es un escaneo de 2017.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica', 'Desarrollo Académico'],
    'topics' => ['educación a distancia', 'modalidad no escolarizada', 'modalidad mixta', 'carga de créditos 12 a 36', 'máximo 16 semestres'],
    'articles' => [
        [
            'ref' => 'numeral 16.3 (cita del Art. 15 del Acuerdo 279)',
            'title' => 'Horas mínimas bajo conducción de un académico (escolarizada) y definición de modalidad mixta',
            'quote' => 'Serán considerados como planes y programas de estudio en la modalidad mixta, aquellos que requieran del estudiante formación en el campo institucional, pero el número de horas bajo la conducción de un académico sea menor al establecido en el artículo 15... Licenciatura, 2400 horas',
            'summary' => 'La modalidad mixta se distingue de la escolarizada porque tiene menos horas bajo conducción docente que el mínimo de licenciatura (2400 h; TSU 1440 h). El perfil de flujo por modalidad (modalities.settings) puede registrar esta diferencia, sin condicionar por código de modalidad. Nexus no necesita validar las 2400 h, que son criterio de registro del plan ante la SEP. Es una cita del Acuerdo 279, no regla propia del TecNM.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus distingue las modalidades con un perfil configurable y no con reglas escritas para cada una. Las horas mínimas del plan ante la SEP no las valida Nexus; se revisan al registrar el plan.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 16.4.1.6',
            'title' => 'Periodos semestrales con dosificación trimestral',
            'quote' => 'En educación a distancia los periodos escolares serán semestrales, pudiéndose manejar la dosificación de la carga académica para los estudiantes de manera trimestral.',
            'summary' => 'Los periodos son semestrales. La carga puede dosificarse por trimestre dentro del semestre. El modelo de periodos debe permitir subdivisiones de dosificación sin crear un periodo oficial nuevo.',
            'applications' => [
                [
                    'rules' => ['TP-01', 'TP-03'],
                    'explanation' => 'Los periodos de Nexus son semestrales y cada modalidad tiene su calendario. La dosificación trimestral de la carga del alumno no se modela por ahora.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'numeral 16.4.4.1',
            'title' => 'Docente asesor: asignatura en su horario o programa de trabajo',
            'quote' => '...dicha asignatura deberá estar considerada en su horario o programa de trabajo designado por el Instituto.',
            'summary' => 'Las asignaturas del docente asesor deben constar en su horario o programa de trabajo, es decir, en su carga académica. Nexus debe registrar la carga del asesor como la de cualquier docente. La norma no fija horas frente a grupo para este rol.',
            'applications' => [
                [
                    'rules' => ['HC-08', 'PL-01'],
                    'explanation' => 'Las asignaturas del asesor entran en su carga como las de cualquier docente, y sus horas se suman entre modalidades.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 16.4.6.1 y 16.4.6.2',
            'title' => 'Derechos y becas de estudiantes de distancia',
            'quote' => 'Tienen los mismos derechos y obligaciones que los estudiantes de la modalidad escolarizada, salvo las excepciones que se especifican en este lineamiento. Son considerados para el otorgamiento de becas...',
            'summary' => 'El alumno de distancia o mixta tiene los mismos derechos que el escolarizado: kárdex, constancias, becas, servicio social y residencia. Nexus no debe crear un tipo de alumno de segunda clase fuera de las excepciones de este capítulo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El alumno a distancia o mixto se trata como cualquier otro alumno del Instituto; solo cambia su modalidad.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 16.4.6.6',
            'title' => 'Prácticas en laboratorios y talleres del Instituto',
            'quote' => 'Realizar las prácticas consideradas en las asignaturas, en laboratorios y talleres del Instituto, así como en otras organizaciones o instituciones a través de mecanismos de vinculación.',
            'summary' => 'Las prácticas de alumnos de distancia usan laboratorios y talleres del Instituto. Nexus debe poder asignar espacios de laboratorio a sesiones presenciales de esta modalidad.',
            'applications' => [
                [
                    'rules' => ['HC-06', 'SEL-01', 'SEL-02'],
                    'explanation' => 'Las prácticas de un grupo a distancia se programan en los laboratorios y talleres del Instituto, igual que en cualquier otro grupo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
