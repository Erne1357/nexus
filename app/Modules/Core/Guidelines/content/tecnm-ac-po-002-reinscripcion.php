<?php

return [
    'slug' => 'tecnm-ac-po-002-reinscripcion',
    'title' => 'TecNM-AC-PO-002 Reinscripción de Estudiantes (Rev. O) y formato 002-01 calendario escolar',
    'issuer' => 'TecNM Dirección de Aseguramiento de la Calidad',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-AC-PO-002.pdf',
    'official' => true,
    'date' => '2016-08',
    'version' => 'Rev. O',
    'validity' => 'probable',
    'evidence' => 'Es la única revisión listada en la página del Sistema de Gestión de la Calidad del TecNM el 14 de diciembre de 2026. Se emitió en 2016 y el PDF es de 2022. Dice que Planeación elabora el calendario escolar y que el coordinador de carrera autoriza la carga académica del estudiante.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Servicios Escolares', 'Planeación', 'Coordinaciones de carrera'],
    'topics' => ['reinscripción', 'calendario escolar', 'carga académica del estudiante'],
    'articles' => [
        [
            'ref' => 'numeral 3.5',
            'title' => 'Suplencia de responsable',
            'quote' => 'En su caso de no contar con el responsable del área, la actividad será ejecutada por la persona que sea designada por la autoridad inmediata.',
            'summary' => 'Las funciones de un puesto pueden ejecutarlas suplentes designados por la autoridad inmediata; coherente con puestos/nombramientos y alcance en Nexus.',
            'applications' => [
                [
                    'rules' => ['AC-21'],
                    'explanation' => 'En Nexus lo que importa es el puesto, no la persona. Si falta el responsable, se nombra a otra persona en ese puesto y hereda sus funciones y alcance.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 5, etapa 2 (2.1)',
            'title' => 'Difusión del calendario con periodo de reinscripción',
            'quote' => 'Realiza la difusión del calendario escolar, donde se especifique el periodo de reinscripción. TecNM-AC-PO-002-01.',
            'summary' => 'El calendario escolar difundido debe especificar el periodo de reinscripción; Nexus debe guardar las fechas de reinscripción dentro del calendario del periodo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El calendario del periodo ya vive en Nexus con ventanas por etapa. Falta añadir la ventana de reinscripción para que el calendario difundido la incluya.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'numeral 7',
            'title' => 'Registros y tiempos de conservación',
            'quote' => 'Calendario Escolar: Un año (Planeación) | Recibo Oficial de Cobro: 10 años (Recursos Financieros) | Carga Académica: Durante la estancia del estudiante en el plantel (Servicios Escolares), identificada por número de control del estudiante.',
            'summary' => 'Retención: calendario escolar 1 año, recibo de cobro 10 años, carga académica mientras el alumno esté en el plantel, identificada por número de control; Nexus no debe borrar cargas de alumnos activos y debe indexarlas por número de control.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no borra datos académicos: los desactiva y conserva el historial, así que cumple de sobra con los tiempos mínimos. No hay plazos de depuración automáticos.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
