<?php

return [
    'slug' => 'lineamiento-tutorias-2010',
    'title' => 'Lineamiento para la Operación del Programa de Tutoría (planes 2009-2010)',
    'issuer' => 'TecNM / DGEST',
    'url' => 'https://www.tecnm.mx/normateca/Dirección de Docencia e Innovación Educativa/Lineamientos Académico-Administrativos versión 1 para los planes 2009-2010/Lineamiento_Operacion_del_Programa_de_Tutorias.zip',
    'official' => true,
    'date' => '2010',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Aplica a los planes 2009-2010; el Manual 2015 incluye las tutorías de los planes posteriores.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Desarrollo Académico'],
    'topics' => ['tutorías'],
    'articles' => [
        [
            'ref' => 'numeral 6.5',
            'title' => 'Número de estudiantes por tutor',
            'quote' => 'Cada institución define en función de sus recursos y requerimientos, el número de estudiantes asignados a cada tutor.',
            'summary' => 'No hay tope nacional de tutorados por tutor. El límite es configuración institucional. No se debe fijar un número en el código.',
            'applications' => [
                [
                    'rules' => ['PL-02', 'HC-08'],
                    'explanation' => 'El lineamiento deja a cada instituto fijar cuántos alumnos tiene cada tutor. Nexus no impone ningún número en el código; si se agrega, será configuración.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 10.1 y 10.2',
            'title' => 'Relación de tutores y asignación de estudiantes por compatibilidad de horarios',
            'quote' => 'Propone de común acuerdo con el Jefe de Departamento Académico la relación de tutores para el período escolar. Recibe del Jefe de Departamento la asignación de estudiantes a tutores en función de la compatibilidad de horarios.',
            'summary' => 'La lista de tutores y la asignación alumno-tutor son por periodo escolar. La asignación debe tomar en cuenta la compatibilidad de horarios, por lo que Nexus debería poder cruzar el horario del alumno con el del tutor. Pregunta de negocio: ¿cuenta la hora de tutoría como horas frente a grupo o como otra actividad en la carga del docente? Este texto no lo dice.',
            'applications' => [
                [
                    'rules' => ['PL-02', 'HC-01', 'HC-09'],
                    'explanation' => 'Nexus ya sabe que la tutoría ocupa el horario del docente pero no le resta de sus horas frente a grupo. Falta la lista de tutores por periodo y la asignación de alumnos según compatibilidad de horarios.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
    ],
];
