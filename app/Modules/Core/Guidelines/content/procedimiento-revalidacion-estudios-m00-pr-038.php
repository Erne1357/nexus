<?php

return [
    'slug' => 'procedimiento-revalidacion-estudios-m00-pr-038',
    'title' => 'Procedimiento 3.17 Resolución de Revalidación de Estudios M00-PR-038',
    'issuer' => 'TecNM Dirección de Asuntos Escolares y Apoyo a Estudiantes',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Asuntos%20Escolares%20y%20Apoyo%20a%20Estudiantes/Procedimientos%20Administrativos%20de%20Escolares/Procedimiento_M00_PR_038.PDF',
    'official' => true,
    'date' => 'PDF generado 2025-07-10',
    'version' => 'M00-PR-038',
    'validity' => 'probable',
    'evidence' => 'Está publicado en la Normateca oficial. Es un documento escaneado y su texto no se pudo leer.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Servicios Escolares'],
    'topics' => ['revalidación', 'trámite escolar'],
    'articles' => [
        [
            'ref' => 'Anexo A03 numeral 13 (p. 276-277)',
            'title' => 'Materias equivalentes y plan en que queda inscrito',
            'quote' => 'Número de materias que se consideran equivalentes y plan de estudios en el que quedará inscrito el interesado (a).',
            'summary' => 'La resolución fija cuántas materias se reconocen y el plan en que queda inscrito el alumno. Nexus debe registrar las materias acreditadas por revalidación y el plan asignado, sin calificación de curso. La forma de asentarlas (créditos y promedio) no está en el documento y hay que preguntarla.',
            'applications' => [
                [
                    'rules' => ['AC-24'],
                    'explanation' => 'Nexus ya puede mostrar materias acreditadas sin calificación y no las cuenta en el promedio, pero no registra la resolución (número de materias reconocidas y plan asignado). Cómo asentar créditos y promedio de lo revalidado debe confirmarse con Servicios Escolares.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'Marco normativo (p. 264)',
            'title' => 'Protección de datos personales',
            'quote' => 'Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados, D.O.F., 26 de enero de 2017 ... Artículo 2 fracción IV, V, VI, VII, VIII, Artículo 4, Artículo 5 y Artículo 7.',
            'summary' => 'El documento solo cita la ley. No impone un numeral concreto de privacidad. Nexus la toma como marco para los datos del expediente (acta, migración, RFC, CURP).',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Nexus trata los datos personales conforme al aviso de privacidad del TecNM: todo usuario debe aceptarlo, queda registrado cuándo y qué versión, y está siempre disponible en el login.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
