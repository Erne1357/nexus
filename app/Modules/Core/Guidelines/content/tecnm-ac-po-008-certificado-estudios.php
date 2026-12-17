<?php

return [
    'slug' => 'tecnm-ac-po-008-certificado-estudios',
    'title' => 'TecNM-AC-PO-008 Elaboración, Expedición y Legalización del Certificado de Estudios (Rev. 0)',
    'issuer' => 'TecNM SGC',
    'url' => 'https://www.tecnm.mx/dir_calidad/gestion_calidad/TecNM_AC_PO_008.pdf',
    'official' => true,
    'date' => 'Rev. 0',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Aparece en la página del Sistema de Gestión de la Calidad el 14 de diciembre de 2026. Es un documento escaneado y solo se revisó la primera página.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Servicios Escolares'],
    'topics' => ['certificados', 'kárdex', 'servicios escolares'],
    'articles' => [
        [
            'ref' => 'Glosario: Kárdex y Egresado (p. 1)',
            'title' => 'Kárdex y egresado',
            'quote' => 'Kárdex: Documento interno con registro electrónico que se elabora en el plantel y contiene las asignaturas, calificaciones y el avance académico de los(as) estudiantes.',
            'summary' => 'El kárdex electrónico es interno y es la base del certificado; egresado = quien acreditó íntegramente el plan.',
            'applications' => [
                [
                    'rules' => ['DM-02'],
                    'explanation' => 'El kárdex en Nexus es un registro interno con materias, calificaciones y avance, justo como lo define el TecNM, y de él salen el avance y la demanda.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Registros (p. 9)',
            'title' => 'Conservación permanente',
            'quote' => 'Planes de Estudio: Permanente ... Retícula: Permanente ... Libro de actas de calificaciones: Permanente ... Copia del Certificado de Estudios: Permanente',
            'summary' => 'Planes, retículas, actas y copias de certificados se conservan permanentemente: nunca borrado físico; coherente con soft delete y bitácora inmutable.',
            'applications' => [
                [
                    'rules' => ['HC-18'],
                    'explanation' => 'Nexus nunca borra planes, retículas ni bitácora: los desactiva, así se conserva la historia permanentemente como pide el TecNM.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Marco normativo (p. 2)',
            'title' => 'Protección de datos personales',
            'quote' => 'Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados, D.O.F., 26 enero 2017, Título Primero, Capítulo I, Artículo 2 fracción IV, V, VII, VIII, Artículo 4, Artículo 5 y Artículo 7.',
            'summary' => 'El tratamiento de datos de certificados (nombre, fotografía, calificaciones) se rige por la LGPDPPSO: aviso de privacidad y acceso restringido a Servicios Escolares.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Nexus muestra el aviso de privacidad del TecNM, pide aceptarlo y limita los datos por puesto y alcance, en línea con la ley de datos personales.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
    ],
];
