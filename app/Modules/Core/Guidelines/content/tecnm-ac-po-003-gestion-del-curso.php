<?php

return [
    'slug' => 'tecnm-ac-po-003-gestion-del-curso',
    'title' => 'TecNM-AC-PO-003 Procedimiento para la Gestión del Curso en Programas Educativos con Enfoque por Competencias (Rev. O), con formatos 003-01 horario, 003-02 instrumentación didáctica, 003-03 reporte final, 003-04 y formato de carga académica',
    'issuer' => 'TecNM Dirección de Aseguramiento de la Calidad',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM-AC-PO-003.pdf',
    'official' => true,
    'date' => '2016-08 (PDF 2017-03)',
    'version' => 'Rev. O',
    'validity' => 'probable',
    'evidence' => 'Es el único procedimiento de gestión del curso en la lista del SGC de TecNM (https://www.tecnm.mx/?vista=Sistema_Gestion_Calidad, consultada 2026-12-14) y no hay revisión posterior. Es de 2016 y se refiere al Manual 2015. Regla clave: el horario oficial se entrega 10 días antes del inicio, la instrumentación didáctica 3 días antes, el seguimiento es cada 4 semanas sobre 16 semanas efectivas, y la liberación es con el reporte final y las actas.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Departamentos Académicos', 'Subdirección Académica'],
    'topics' => ['gestión del curso', 'horario oficial', 'instrumentación didáctica', 'carga académica', 'liberación de actividades frente a grupo'],
    'articles' => [
        [
            'ref' => 'numeral 5, etapa 1.1',
            'title' => 'Verificación de plan vigente y entrega de programa y formatos',
            'quote' => 'Verifica que el plan de estudios con enfoque por competencias sea el vigente. Entrega programa de asignatura y formatos ... a los docentes asignados para impartir las materias del semestre; con un mínimo de 10 días hábiles antes del inicio de cursos',
            'summary' => 'Solo se asignan asignaturas de planes vigentes; el jefe académico asigna docentes por grupo y entrega programa y formatos con mínimo 10 días hábiles de anticipación al calendario escolar.',
            'applications' => [
                [
                    'rules' => ['HC-13', 'HC-15', 'PL-01'],
                    'explanation' => 'Nexus solo deja abrir grupos de materias de planes en uso y asigna al docente por grupo, como pide el procedimiento. La entrega del programa y formatos al docente se hace fuera de Nexus.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 3.1',
            'title' => 'Aplicación a programas vigentes',
            'quote' => 'Aplica para todos los programas vigentes de cada asignatura, correspondiente a los planes de estudios por competencias de las carreras ofertadas en la organización.',
            'summary' => 'El procedimiento cubre asignaturas de planes por competencias vigentes; los planes inactivos no deben recibir carga ni gestión de curso nueva.',
            'applications' => [
                [
                    'rules' => ['HC-13'],
                    'explanation' => 'Los planes dados de baja no reciben grupos nuevos. Solo se mantienen los que aún tienen alumnos cursando, para que puedan terminar su carrera.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'numeral 3.9',
            'title' => 'Sin titular de área',
            'quote' => 'En el caso de que la organización no cuente con titular de área, la actividad será responsabilidad de la persona designada por la autoridad pertinente con el nombramiento interno correspondiente.',
            'summary' => 'Un puesto vacante puede cubrirlo quien tenga nombramiento interno; coherente con puestos y nombramientos en Nexus.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'En Nexus los permisos pertenecen al puesto y al nombramiento, no a la persona. Si no hay titular, quien sea designado con el nombramiento interno puede cubrirlo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
