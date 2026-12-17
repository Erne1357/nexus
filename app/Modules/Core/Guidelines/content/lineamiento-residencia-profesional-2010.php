<?php

return [
    'slug' => 'lineamiento-residencia-profesional-2010',
    'title' => 'Lineamiento para la Operación y Acreditación de la Residencia Profesional (planes 2009-2010)',
    'issuer' => 'TecNM / DGEST',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Docencia e Innovación Educativa/Lineamientos Académico-Administrativos versión 1 para los planes 2009-2010/Lineamiento_para_la_Operacion_y_Acreditacion_de_la_Residencia_Profesional.zip',
    'official' => true,
    'date' => '2010-08',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Aplica solo a los planes 2009-2010; el capítulo 12 del Manual 2015 rige los planes 2015 en adelante.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Vinculación'],
    'topics' => ['residencia profesional'],
    'articles' => [
        [
            'ref' => 'numeral 7.5',
            'title' => 'Requisitos del candidato a residencia',
            'quote' => 'a) Tener acreditado el Servicio Social. b) Tener acreditado las actividades complementarias. c) Tener aprobado al menos el 80% de créditos de su plan de estudio d) No contar con ninguna asignatura en condiciones de «Curso Especial»',
            'summary' => 'Para habilitar la residencia hay cuatro condiciones: servicio social acreditado, actividades complementarias acreditadas, al menos 80% de créditos del plan aprobados y ninguna materia en curso especial. Nexus puede calcularlo con kárdex y retícula.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus ya exige 80 % de créditos y servicio social para habilitar residencia. Faltan las actividades complementarias y la condición de no tener curso especial.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
        [
            'ref' => 'numeral 11.2',
            'title' => 'Horario del residente',
            'quote' => 'El horario diario de actividades del residente en el desarrollo de su proyecto lo establecerá la empresa, organismo o dependencia.',
            'summary' => 'El horario del residente no lo fija el instituto; Nexus no debe generar horario de clases de la residencia y debe permitir que el alumno no tenga choques con él.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no genera horario de clases para la residencia, porque lo fija la empresa. Todavía no se contemplan choques con las demás materias del residente.',
                    'verdict' => 'not_covered',
                    'issue' => 1251,
                ],
            ],
        ],
    ],
];
