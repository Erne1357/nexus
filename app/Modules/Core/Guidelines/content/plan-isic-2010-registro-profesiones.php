<?php

return [
    'slug' => 'plan-isic-2010-registro-profesiones',
    'title' => 'Plan de estudios Ing. en Sistemas Computacionales ISIC-2010-224 (registro en Profesiones)',
    'issuer' => 'TecNM Dirección de Docencia e Innovación Educativa',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Docencia e Innovación Educativa/Planes  de Estudio Registrados en Profesiones 2009-2024/INGENIERA_EN_SISTEMAS_COMPUTACIONALES_ISIC-2010-224.pdf',
    'official' => true,
    'date' => '2010',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Aparece en el listado de planes registrados 2009-2024 de la Normateca. No se verificó si ISIC tiene un plan más nuevo.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Sistemas y Computación'],
    'topics' => ['plan de estudios', 'retícula', 'ISIC'],
    'articles' => [
        [
            'ref' => 'Página 3, párrafo 1 (requisito de certificado)',
            'title' => 'Créditos totales para certificado y periodo reglamentario',
            'quote' => 'el estudiante deberá haber aprobado un total de 260 créditos correspondientes a las asignaturas y actividades académicas del plan de estudios, concluyendo dentro del periodo reglamentario.',
            'summary' => 'El plan ISIC-2010-224 exige 260 créditos totales aprobados para certificado; Nexus debe llevar el total de créditos del plan y el avance del alumno contra 260, y vigilar que se concluya dentro del periodo reglamentario (límite de permanencia).',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus calcula tu avance en créditos contra el total que pide tu plan (260 en Sistemas). Todavía no vigila el tiempo máximo para concluir la carrera.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'Encabezado, todas las páginas',
            'title' => 'Clave y vigencia del plan; antecedente de ingreso',
            'quote' => 'Clave: ISIC-2010-224 Vigencia: Agosto de 2010 ... Antecedente: Certificado de Bachillerato ó equivalente',
            'summary' => 'La clave oficial del plan es ISIC-2010-224, vigencia desde agosto de 2010; el requisito de ingreso es certificado de bachillerato o equivalente. Nexus debe guardar la clave oficial y la fecha de vigencia del plan.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Cada plan lleva su clave oficial y la fecha desde la que vale, para saber con qué versión del plan estudia cada alumno.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
