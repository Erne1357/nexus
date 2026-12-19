<?php

return [
    'slug' => 'ley-reglamentaria-art5-profesiones',
    'title' => 'Ley Reglamentaria del Art. 5o. Constitucional relativo al ejercicio de las profesiones en la CDMX (última reforma DOF 19-01-2018)',
    'issuer' => 'Congreso de la Unión',
    'url' => 'https://www.diputados.gob.mx/LeyesBiblio/pdf/208_190118.pdf',
    'official' => true,
    'date' => '2018-01-19',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Es el texto publicado por la Cámara de Diputados. No se confirmó con otra fuente que no exista una reforma posterior a 2018.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Servicios Escolares', 'Vinculación'],
    'topics' => ['servicio social', 'títulos', 'cédula'],
    'articles' => [
        [
            'ref' => 'art. 10',
            'title' => 'Instituciones de educación profesional',
            'quote' => 'Las instituciones que impartan educación profesional deberán cumplir los requisitos que señalen las leyes y disposiciones reglamentarias que las rijan.',
            'summary' => 'Marco general: el ITCJ se sujeta a su normativa (TecNM). Las reglas de Nexus deben derivar de lineamientos oficiales vigentes, no de criterio local.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no usa criterios locales: sus reglas salen de la normativa del TecNM y se documentan con un identificador.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 11',
            'title' => 'Quién puede expedir títulos',
            'quote' => 'Sólo las instituciones a que se refiere el artículo anterior están autorizadas para expedir títulos profesionales de acuerdo con sus respectivos ordenamientos.',
            'summary' => 'La expedición del título es atribución institucional, conforme a su normativa. Nexus solo registra el trámite y no sustituye al acto de expedición.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Quien expide el título es la institución; Nexus solo registra información académica y no emite títulos.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 52',
            'title' => 'Obligatoriedad del servicio social',
            'quote' => 'Todos los estudiantes de las profesiones a que se refiere esta Ley ... deberán prestar el servicio social en los términos de esta Ley.',
            'summary' => 'El servicio social es obligatorio para todo estudiante. Nexus debe llevar el control de servicio social por alumno como requisito de egreso.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus pide avance de créditos y servicio social acreditado para avanzar a Residencia, pero no es aún un control completo de egreso.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
        [
            'ref' => 'Transitorios (arts. 1º y 2º) y decretos de reforma',
            'title' => 'Vigencia y abrogación',
            'quote' => 'Esta Ley deroga todas las leyes y disposiciones de carácter general que se le opongan.',
            'summary' => 'Texto vigente con última reforma DOF 19-01-2018. Se cita como marco legal general de profesiones, servicio social y títulos, no como fuente de reglas operativas. Las reglas operativas deben salir de lineamientos del TecNM.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Esta ley es el marco general; las reglas concretas de Nexus se toman de los lineamientos del TecNM.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
