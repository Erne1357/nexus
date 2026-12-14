<?php

return [
    'slug' => 'promocion-docente-2026',
    'title' => 'Proceso de Promoción Docente 2026: Documento del Proceso de Promoción para el Personal Docente de los ITs (con catálogo de claves de plaza), Convocatoria, Cronograma y Circulares M00/008/2026 y M00/009/2026',
    'issuer' => 'TecNM, Dirección General y Dirección de Personal',
    'url' => 'https://www.tecnm.mx/menu/academicos/convocatorias_tecnm/2026/Documento_Proceso_Promocion_Personal_Docente_ITs_2026.pdf',
    'official' => true,
    'date' => 'febrero 2026 (circulares del 6-feb-2026)',
    'version' => '2026',
    'validity' => 'confirmed',
    'evidence' => 'Es el único proceso que aparece en la página de convocatorias académicas de tecnm.mx (?vista=Convocatorias_TecNM_Academicos). Sustituye al de 2022 que conocían. Incluye tablas de claves de plaza (E3519, E3521, E3525, E3607/E3707/E3807, etc.). Es un proceso anual, así que lo vigente es el de 2026. La convocatoria, el cronograma y las circulares son imágenes sin texto; el documento del proceso sí tiene texto.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Recursos Humanos', 'Desarrollo Académico'],
    'topics' => ['promoción docente', 'claves de plaza', 'categorías', 'comisión dictaminadora', 'cronograma'],
    'articles' => [
        [
            'ref' => 'RIT Docente art. 134 g)',
            'title' => 'Cambio de tiempo parcial a completo',
            'quote' => 'El cambio de un miembro del personal docente de carrera de medio tiempo a tres cuartos de tiempo, o de tres cuartos de tiempo a tiempo completo, dentro de la misma categoría y nivel, se podrá efectuar siempre y cuando exista partida presupuestal.',
            'summary' => 'El tipo de dedicación (medio, 3/4, tiempo completo) de un docente depende de partida presupuestal; la carga permitida cambia solo con asignación de plaza, no por decisión del departamento.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'La carga que se le puede dar a un docente depende de su plaza, no de lo que decida el departamento. Si cambia de medio tiempo a tiempo completo, es porque cambió su plaza.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 5, catálogo de claves (Prof. Asignatura)',
            'title' => 'Claves de plaza E35xx',
            'quote' => 'PROFESOR DE ASIGNATURA DE E.S. “A” Clave: E3519; “B” Clave: E3521; “C” Clave: E3525',
            'summary' => 'Catálogo oficial de claves: Prof. Asignatura A=E3519, B=E3521, C=E3525; Técnico Docente Asignatura A=E3505, B=E3507, C=E3509. Útil para validar claves de plaza en nombramientos.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Nexus reconoce las claves oficiales de plaza (por ejemplo E3519 es profesor de asignatura A) para saber cuántas horas corresponden.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 5, arts. 37-42 (Prof. Carrera)',
            'title' => 'Claves de plaza de carrera por tiempo (3 claves por categoría)',
            'quote' => 'ASOCIADO “A” E3607, E3707 y E3807; “B” E3609, E3709 y E3809; “C” E3611, E3711 y E3811; TITULAR “A” E3613, E3713 y E3813; “B” E3615, E3715 y E3815; “C” E3617, E3717 y E3817',
            'summary' => 'Cada categoría de carrera tiene tres claves (patrón E36xx/E37xx/E38xx) que corresponden a las tres dedicaciones (probablemente medio, 3/4 y tiempo completo; el documento no lo dice). Investigador Titular A/B/C: E3659/E3759/E3859, E3661/E3761/E3861, E3663/E3763/E3863 (arts. 48-50). No asumir la correspondencia dedicación-clave sin otra fuente.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Cada categoría de carrera tiene tres claves, una por dedicación. Nexus las usa para saber si la plaza es de medio tiempo, tres cuartos o tiempo completo.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 5, arts. 84-88 (Técnico Docente de Carrera)',
            'title' => 'Claves de Técnico Docente de Carrera',
            'quote' => 'ASOCIADO “A” E3637, E3737 y E3837; “B” E3639, E3739 y E3839; “C” E3641, E3741 y E3841; TITULAR “A” E3643, E3743 y E3843; “B” E3645, E3745 y E3845; “C” E3675, E3775 y E3875',
            'summary' => 'Completa el catálogo de claves para técnicos docentes de carrera; la clave debe poder ligarse a categoría, nivel y horas del nombramiento.',
            'applications' => [
                [
                    'rules' => ['PL-01'],
                    'explanation' => 'Las claves de técnico docente de carrera están en el catálogo de Nexus y ligan la plaza con su categoría y horas.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 8.4, Cotejo y resguardo (pp. 81-82)',
            'title' => 'Resguardo de expedientes y conflicto de interés',
            'quote' => 'cada centro de trabajo será responsable de mantener en resguardo, el expediente completo de cada participante, con la documentación soporte debidamente foliada, firmada y cotejada.',
            'summary' => 'Los expedientes de promoción contienen datos personales (RFC, CURP, talones de pago, títulos); el plantel los resguarda. Si el directivo participa debe excusarse y delegar el cotejo al Subdirector de Servicios Administrativos (Ley General de Responsabilidades Administrativas, art. 7, fr. IX y XII). Nexus no debe almacenar estos expedientes sin aviso de privacidad y control de acceso. No se cita ley de datos personales en el documento.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Los expedientes de promoción tienen datos personales muy sensibles. Nexus no los guarda y protege los datos que sí maneja con aviso de privacidad y permisos por puesto.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
