<?php

return [
    'slug' => 'lineamiento-actividades-complementarias-2010',
    'title' => 'Lineamiento para la Acreditación de Actividades Complementarias (planes 2009-2010)',
    'issuer' => 'TecNM / DGEST',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Docencia e Innovación Educativa/Lineamientos Académico-Administrativos versión 1 para los planes 2009-2010/Lineamiento_para_la_Acreditacion_de_Actividades_Complementarias.zip',
    'official' => true,
    'date' => '2010',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Aplica a los planes 2009-2010. Para los planes 2015 en adelante rige el capítulo 10 del Manual 2015.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Actividades Extraescolares'],
    'topics' => ['actividades complementarias', 'créditos'],
    'articles' => [
        [
            'ref' => 'numeral 4.3',
            'title' => 'Valor curricular de las actividades complementarias',
            'quote' => 'El valor curricular para el conjunto de las actividades complementarias establecidas en el plan de estudios es de 5 créditos, considerando que por cada crédito equivale a 20 horas y su cumplimiento debe ser dentro de los seis primeros semestres.',
            'summary' => 'En planes 2009-2010 las actividades complementarias suman 5 créditos en total. Un crédito vale 20 horas. Deben cumplirse dentro de los semestres 1 a 6. La retícula y el avance de créditos del alumno deben reflejar esa ventana.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus guarda las actividades complementarias como una materia más de la retícula, con los 5 créditos que trae el plan. Todavía no vigila que se cumplan dentro de los primeros seis semestres ni calcula horas por crédito.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
        [
            'ref' => 'numeral 5.2',
            'title' => 'Resultado sin calificación numérica',
            'quote' => 'Se asentará como actividad complementaria acreditada (ACA), esto es, no se asignará calificación numérica.',
            'summary' => 'El resultado es binario, ACA (acreditada) o no acreditada, sin número. No debe entrar al promedio, a la boleta numérica ni al kárdex como calificación. El sistema debe guardar ACA como valor propio.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus puede marcar una materia como acreditada sin calificación y no la mete al promedio. Aún no existe el valor ACA como tal para las actividades complementarias.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
    ],
];
