<?php

return [
    'slug' => 'itcj-organigrama-2026-03',
    'title' => 'Organigrama general del ITCJ (Nuevos titulares, marzo 2026)',
    'issuer' => 'ITCJ',
    'url' => 'https://cdjuarez.tecnm.mx/img/organigrama/Nuevos_Titulares_Mar_20260304.jpg',
    'official' => true,
    'date' => '2026-03-04',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'Es la única imagen de organigrama que enlaza la sección «Nosotros» del sitio del ITCJ al 14 de diciembre de 2026; la imagen es de marzo de 2026. No se halló una versión posterior.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Dirección'],
    'topics' => ['organigrama', 'estructura ITCJ', 'Servicios Escolares', 'Desarrollo Académico', 'División de Estudios Profesionales', 'Planeación'],
    'articles' => [
        [
            'ref' => 'Subdirección Académica (rama completa)',
            'title' => 'Departamentos académicos y divisiones bajo la Subdirección Académica',
            'quote' => 'Subdirección Académica: Ciencias Básicas; Metal-Mecánica; Eléctrica y Electrónica; Desarrollo Académico; Sistemas y Computación; Industrial y Logística; Ciencias Económico-Administrativas; División de Estudios Profesionales; División de Estudios de Posgrado e Investigación; Coordinación General Campus II.',
            'summary' => 'Los departamentos académicos vigentes son Ciencias Básicas, Metal-Mecánica, Eléctrica y Electrónica, Sistemas y Computación, Industrial y Logística y Ciencias Económico-Administrativas. Dependen de la Subdirección Académica, igual que Desarrollo Académico, Estudios Profesionales, Posgrado y la Coordinación General Campus II. El catálogo de departamentos y las jefaturas de Nexus deben coincidir con esta lista. Es una estructura institucional (no por campus); el Campus II tiene una coordinación general propia.',
            'applications' => [
                [
                    'rules' => ['AZ-S1', 'AZ-S13', 'AZ-S10'],
                    'explanation' => 'Nexus ya reproduce la rama de la Subdirección Académica tal como aparece en el organigrama, con Estudios Profesionales, Posgrado, Desarrollo Académico y la Coordinación del Campus II. Los nombres de algunos departamentos vienen del SII y no son idénticos a los del organigrama; conviene revisarlos y ajustarlos con el administrador.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Subdirección de Planeación y Vinculación > Servicios Escolares',
            'title' => 'Ubicación de Servicios Escolares',
            'quote' => 'Subdirección de Planeación y Vinculación: Planeación, Programación y Presupuestación; Comunicación y Difusión; Servicios Escolares; Gestión Tecnológica y Vinculación; Actividades Extraescolares; Centro de Información.',
            'summary' => 'Servicios Escolares depende de la Subdirección de Planeación y Vinculación, no de la Académica. Los permisos sobre inscripción, alumnos y kárdex del puesto de Servicios Escolares deben ir ligados a esa unidad. Actividades Extraescolares también depende de ella.',
            'applications' => [
                [
                    'rules' => ['AZ-S1', 'AZ-S15'],
                    'explanation' => 'En Nexus, Servicios Escolares cuelga de Planeación y Vinculación, como en el organigrama oficial, y no de la Subdirección Académica. Así sus permisos y sus validaciones se ubican en la unidad correcta.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Subdirección Académica > División de Estudios Profesionales',
            'title' => 'Planes de estudio, retícula y carga académica de licenciatura',
            'quote' => 'División de Estudios Profesionales (bajo la Subdirección Académica)',
            'summary' => 'La División de Estudios Profesionales es la unidad de nivel licenciatura bajo la Subdirección Académica. Es el puesto natural para la autorización o seguimiento de planes, retículas y carga académica. El organigrama no dice qué atribuciones tiene; esas salen de los lineamientos y no de esta imagen.',
            'applications' => [
                [
                    'rules' => ['AZ-S1'],
                    'explanation' => 'La División de Estudios Profesionales aparece en el organigrama de Nexus, pero todavía no tiene funciones propias en el sistema. Hacen falta lineamientos que digan qué le toca autorizar antes de darle permisos.',
                    'verdict' => 'not_covered',
                    'issue' => 1248,
                ],
            ],
        ],
        [
            'ref' => 'Subdirección Académica > Desarrollo Académico',
            'title' => 'Desarrollo Académico (docentes)',
            'quote' => 'Desarrollo Académico (bajo la Subdirección Académica)',
            'summary' => 'Desarrollo Académico es una unidad aparte de los departamentos académicos. Sirve como ancla organizacional de lo docente (formación y actualización); no se debe confundir con una jefatura de carrera.',
            'applications' => [
                [
                    'rules' => ['AZ-S1'],
                    'explanation' => 'Desarrollo Académico existe en Nexus como unidad aparte, no como departamento con carreras ni carga de grupos. Sirve de lugar organizacional para lo docente.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Dirección > órganos colegiados',
            'title' => 'Comités y Consejo',
            'quote' => 'Consejo de Vinculación Área Externa Consultivo (Conformado por diversos actores del desarrollo, que coadyuva en la formación integral de los estudiantes y contribuye al desarrollo local, regional y nacional); Comité de Gestión Tecnológica y Vinculación; Comité de Planeación.',
            'summary' => 'Hay tres órganos colegiados ligados a la Dirección: Consejo de Vinculación, Comité de Gestión Tecnológica y Vinculación y Comité de Planeación. Son consultivos y no son puestos con carga de trabajo. Nexus no necesita modelarlos como departamentos; pueden quedar como catálogo informativo.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'El Consejo y los comités son órganos de consulta, sin carga de trabajo, así que Nexus no los trata como departamentos. No afectan horarios ni cargas.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Subdirección de Servicios Administrativos',
            'title' => 'Áreas administrativas',
            'quote' => 'Subdirección de Servicios Administrativos: Recursos Humanos; Recursos Financieros; Recursos Materiales y Servicios; Mantenimiento de Equipo; Centro de Cómputo.',
            'summary' => 'Recursos Humanos (plazas y nombramientos del personal docente) y Centro de Cómputo (soporte de sistemas) están en Servicios Administrativos. Recursos Materiales y Servicios y Mantenimiento de Equipo son los lugares naturales para espacios físicos y salones, aunque el organigrama no asigna esa responsabilidad.',
            'applications' => [
                [
                    'rules' => ['AZ-S1'],
                    'explanation' => 'Las áreas administrativas están en Nexus bajo la Subdirección de Servicios Administrativos, como en el organigrama. Los salones los administran los departamentos y campus mientras no haya un lineamiento que diga otra cosa.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Estructura general',
            'title' => 'Cadena de mando: Dirección y tres subdirecciones',
            'quote' => 'Dirección; Subdirección de Planeación y Vinculación; Subdirección Académica; Subdirección de Servicios Administrativos.',
            'summary' => 'La estructura institucional tiene una Dirección y tres subdirecciones. Los alcances por unidad de los puestos de Nexus (Subdirección Académica, jefaturas, Servicios Escolares) deben respetar esta jerarquía. Cada jefatura tiene un correo institucional con el patrón jefatura_<sigla>@cdjuarez.tecnm.mx.',
            'applications' => [
                [
                    'rules' => ['AZ-S1', 'AZ-S3', 'AZ-S10', 'AZ-S13'],
                    'explanation' => 'Nexus respeta la cadena de mando de Dirección y tres subdirecciones, y cada puesto actúa solo dentro de su unidad. Las jefaturas usan el correo institucional jefatura_<sigla>@cdjuarez.tecnm.mx.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
