<?php

return [
    'slug' => 'decreto-creacion-tecnm-2014',
    'title' => 'DECRETO que crea el Tecnológico Nacional de México (DOF 23-07-2014)',
    'issuer' => 'Presidencia de la República / SEP (DOF)',
    'url' => 'https://www.tecnm.mx/pdf/jurídico/decreto_tecnologico_nacional_mexico.pdf',
    'official' => true,
    'date' => '2014-07-23',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'El TecNM lo publica en su sección Jurídico. No se halló un decreto de reforma. El Aviso de Privacidad 2026 y el Manual de Organización de 2018 lo citan como fundamento vigente (arts. 1 a 3).',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Dirección'],
    'topics' => ['marco jurídico', 'estructura TecNM'],
    'articles' => [
        [
            'ref' => 'art. 1o',
            'title' => 'Naturaleza del TecNM y adscripción de los institutos',
            'quote' => 'Se crea el Tecnológico Nacional de México [...] como un órgano administrativo desconcentrado de la Secretaría de Educación Pública, con autonomía técnica, académica y de gestión.',
            'summary' => 'Marco jerárquico. El ITCJ es un instituto adscrito al TecNM y sujeto a su normativa académica. Nexus debe regirse por los lineamientos que expida el TecNM, no por normas propias del instituto que los contradigan.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El ITCJ forma parte del TecNM, así que Nexus se apoya en los lineamientos del TecNM y no en reglas inventadas por el instituto; lo que aún no está en un documento oficial se marca como supuesto por confirmar.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 8o, fracc. IX',
            'title' => 'Normatividad de selección, ingreso, trayectoria y egreso',
            'quote' => 'Emitir, previa opinión del Consejo Académico, la normatividad para regular los procedimientos de selección, ingreso, trayectoria y egreso de estudiantes;',
            'summary' => 'Identifica quién emite la normativa estudiantil: el Director General del TecNM con opinión del Consejo Académico. Sirve para saber qué documentos son oficiales (lineamientos académicos del TecNM) y buscar su versión vigente.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'La normativa estudiantil la emite la Dirección General del TecNM. Nexus no tiene una función que lo vigile; es un criterio de trabajo: buscar la versión oficial vigente antes de fijar una regla.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'Transitorio SEXTO',
            'title' => 'Situación académica de los alumnos',
            'quote' => 'Los alumnos que cursan sus estudios en los institutos tecnológicos que dependen de la Secretaría de Educación Pública no tendrán afectación alguna en sus situaciones jurídicas o académicas con motivo de la entrada en vigor del presente Decreto.',
            'summary' => 'Principio de no afectación a alumnos ante cambios normativos. Apoya conservar el plan con el que cada alumno ingresó cuando cambia la normativa. El decreto lo dice solo para su propia entrada en vigor.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Cuando un plan cambia, los alumnos ya inscritos siguen con el plan con el que ingresaron, para que ningún cambio normativo los perjudique.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Transitorio CUARTO',
            'title' => 'Derechos laborales y reglamentos de trabajo docente',
            'quote' => '[...] así como el Reglamento Interior de trabajo del personal docente de los Institutos Tecnológicos y el Reglamento Interno de trabajo del personal no docente de los Institutos Tecnológicos, vigentes.',
            'summary' => 'El decreto remite al Reglamento Interior de trabajo del personal docente para las condiciones laborales. Las horas frente a grupo y la carga docente salen de ese reglamento y no del decreto.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las horas frente a grupo salen del Reglamento de trabajo del personal docente, no del decreto; Nexus aplica ese reglamento para que la carga de cada docente sea la correcta.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
