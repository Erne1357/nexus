<?php

return [
    'slug' => 'acuerdo-17-11-17-sep-rvoe',
    'title' => 'ACUERDO 17/11/17 trámites y procedimientos de RVOE tipo superior (DOF 13-11-2017)',
    'issuer' => 'SEP',
    'url' => 'https://dgair.sep.gob.mx/storage/recursos/DREOE/acuerdo_171117.pdf',
    'official' => true,
    'date' => '2017-11-13',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Abroga el Acuerdo 279. Fue modificado por el Acuerdo 02/02/24 (Diario Oficial del 28 de febrero de 2024), cuyo documento no se consultó. Aplica sobre todo a los RVOE de escuelas particulares.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Subdirección Académica'],
    'topics' => ['planes de estudio', 'RVOE', 'créditos'],
    'articles' => [
        [
            'ref' => 'art. 8',
            'title' => 'Contenido mínimo del plan de estudio',
            'quote' => 'Duración mínima en semanas, sin exceder una carga máxima de 50 horas efectivas por semana... Mapa curricular... totalidad de asignaturas o unidades de aprendizaje, con su respectiva carga horaria, claves, créditos, seriación, el tipo de Instalaciones y, en su caso, Instalaciones especiales a utilizar...',
            'summary' => 'El plan/retícula debe registrar por asignatura: clave, carga horaria, créditos, seriación (prerrequisitos) y tipo de instalación/espacio requerido (útil para asignar salones/laboratorios). Carga semanal del alumno no debe exceder 50 horas efectivas.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'La retícula de Nexus guarda clave, horas, créditos, seriación y el tipo de salón que pide cada materia, para asignar bien los espacios. Aún no vigila las 50 horas semanales del alumno.',
                    'verdict' => 'not_covered',
                    'issue' => 1252,
                ],
            ],
        ],
        [
            'ref' => 'art. 16 y art. 17',
            'title' => 'Instalaciones y capacidad',
            'quote' => 'Las Instalaciones... deberán contar con espacios que satisfagan las condiciones higiénicas, de seguridad y pedagógicas... / La población estudiantil máxima que podrá ser atendida en función de la capacidad física y, en su caso, tecnológica.',
            'summary' => 'Cada espacio tiene capacidad máxima de alumnos y tipo (aula, laboratorio, taller); el equipamiento debe corresponder a las actividades de la asignatura. Nexus debe respetar capacidad al asignar salón a grupo.',
            'applications' => [
                [
                    'rules' => ['HC-05', 'HC-06'],
                    'explanation' => 'Nexus avisa cuando un grupo no cabe en su salón o cuando una materia de laboratorio queda en un aula común. Marca la sesión, pero no la bloquea.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 66',
            'title' => 'Protección de datos personales',
            'quote' => 'Respecto del tratamiento, resguardo y transmisión de datos personales el Particular deberá dar cabal cumplimiento a la normativa aplicable en la materia.',
            'summary' => 'Remite a la normativa de datos personales (para el ITCJ, la ley aplicable a sujetos obligados públicos). Sin regla técnica propia en este Acuerdo.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23', 'AC-14'],
                    'explanation' => 'Nexus muestra el aviso de privacidad oficial, pide aceptarlo y protege las contraseñas y los datos importados.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Transitorio SEXTO',
            'title' => 'Instituciones con decreto mantienen su régimen',
            'quote' => 'Las instituciones que impartan educación del tipo superior con fundamento en decretos presidenciales o acuerdos secretariales, mantendrán el régimen jurídico que tienen reconocido y por lo tanto sus relaciones con la Secretaría se conducirán de conformidad con dichos instrumentos jurídicos...',
            'summary' => 'Instituciones públicas con decreto de creación (como el TecNM) conservan su régimen propio; este Acuerdo no lo sustituye. Confirma que Nexus debe regirse por la normativa TecNM, no por este Acuerdo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El TecNM conserva su propio régimen jurídico, así que Nexus sigue sus lineamientos y no los de este Acuerdo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
