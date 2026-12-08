<?php

/**
 * Información de los edificios, espacios y oficinas del Campus I del ITCJ (ubicaTec), copiada de resources/js/ubicatec/data.js
 * (BINFO, SPACE_INFO, DEPT_IMG y ROT_FIX). Las áreas de BINFO se pasan a claves de departamento con OLD_AREA; el área IDI
 * no tiene equivalente y se omite. Las fotos son nombres de archivo en img/ de ubicaTec.
 */

return [
    // Llave: nombre del polígono en piso0.json. De BINFO.
    'buildings' => [
        'Edificio Rivera Lara' => [
            'code' => 'RL', 'name' => null, 'category' => 'Salones',
            'departments' => ['110600', '110300', '112300', '110700', '111300', '111200', '110500'],
            'photo' => 'rivera_lara.webp', 'description' => 'Edificio principal del instituto. En él se encuentran la Sala de Alumnos, la Liebre Shop, el Consultorio Médico y la Sala de Descanso, además de aulas y oficinas en sus tres pisos.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Sistemas' => [
            'code' => 'SC', 'name' => null, 'category' => 'Departamentos',
            'departments' => ['110600'],
            'photo' => 'sistemas.webp', 'description' => 'Edificio de Sistemas Computacionales, con los salones de la serie 700, oficinas de maestros y el departamento de Sistemas.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Ciencias basicas' => [
            'code' => 'CB', 'name' => 'Ciencias Básicas', 'category' => 'Departamentos',
            'departments' => ['110100'],
            'photo' => 'ciencias-basicas.webp', 'description' => 'Edificio de Ciencias Básicas, donde se imparten las materias comunes a todas las carreras del instituto.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Eléctrica' => [
            'code' => 'EE', 'name' => null, 'category' => 'Departamentos',
            'departments' => ['110500'],
            'photo' => 'electro.webp', 'description' => 'Edificio de laboratorios de Eléctrica y Electrónica. Cuenta con el Laboratorio de Energías Alternativas, laboratorio de simulación y áreas de máquinas y control.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Metal Mecánica' => [
            'code' => 'MM', 'name' => null, 'category' => 'Departamentos',
            'departments' => ['110200'],
            'photo' => 'metalMecanica.webp', 'description' => 'Edificio de talleres y laboratorios de Metal Mecánica: área de máquinas, instrumentación, materiales e ingeniería térmica.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio T - Ingeniería Industrial' => [
            'code' => 'T', 'name' => null, 'category' => 'Departamentos',
            'departments' => ['110300'],
            'photo' => 'industrial.webp', 'description' => 'Edificio T, con los salones de la serie 900 usados principalmente por Ingeniería Industrial, además de cubículos y secretaría.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        "Edificio P - 800's" => [
            'code' => 'P', 'name' => null, 'category' => 'Salones',
            'departments' => ['110300', '111300'],
            'photo' => '800s.webp', 'description' => 'Edificio con las aulas de la serie 800, usadas principalmente por las carreras de Ingeniería Industrial y Logística.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Q - Editorial' => [
            'code' => 'Q', 'name' => null, 'category' => 'Administrativo',
            'departments' => [],
            'photo' => null, 'description' => 'Edificio Q, sede de la editorial del instituto y de oficinas administrativas como Compras y Activo Fijo.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio V - Centro de idiomas' => [
            'code' => 'V', 'name' => null, 'category' => 'Salones',
            'departments' => [],
            'photo' => 'centro_idiomas.webp', 'description' => 'Centro de idiomas del instituto, donde los alumnos toman cursos de idiomas extranjeros.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio W - Posgrado' => [
            'code' => 'W', 'name' => null, 'category' => 'Salones',
            'departments' => ['110900', '110300', '110700'],
            'photo' => 'posgrado.webp', 'description' => 'Edificio de posgrado, donde se imparten las clases de maestría y, en ocasiones, clases regulares de licenciatura.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Y - Laboratorio de Mecatronica' => [
            'code' => 'Y', 'name' => 'Edificio Y - Laboratorio de Mecatrónica', 'category' => 'Laboratorios',
            'departments' => ['111200'],
            'photo' => 'meca.webp', 'description' => 'Laboratorio con equipo especializado para prácticas de Mecatrónica: robótica, inteligencia artificial, IoT, impresión 3D y manufactura avanzada.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Laboratorio de manufactura' => [
            'code' => 'LM', 'name' => 'Laboratorio de Manufactura', 'category' => 'Laboratorios',
            'departments' => ['110200', '110300'],
            'photo' => 'manufactura.webp', 'description' => 'Laboratorio donde los alumnos realizan sus prácticas de manufactura. Cuenta con áreas de automatización, metrología, carpintería y máquinas-herramienta.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Aulas 400/Audiovisual' => [
            'code' => '400', 'name' => null, 'category' => 'Salones',
            'departments' => ['110700', '112300'],
            'photo' => '400s.webp', 'description' => 'Edificio con las aulas de la serie 400 y el auditorio Audiovisual, donde se imparten clases y se proyectan eventos académicos.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Centro de cómputo/Lab de contabilidad' => [
            'code' => 'CC', 'name' => null, 'category' => 'Laboratorios',
            'departments' => ['110600', '110700'],
            'photo' => 'centro_comp.webp', 'description' => 'Centro de cómputo donde alumnos y maestros pueden recuperar su usuario y contraseña institucionales y resolver asuntos de cómputo. A un lado se encuentra el laboratorio especializado para los alumnos de Contaduría.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'División de estudios' => [
            'code' => 'DE', 'name' => 'División de Estudios', 'category' => 'Administrativo',
            'departments' => [],
            'photo' => 'div_estudios.webp', 'description' => 'Edificio donde se encuentran los coordinadores de cada carrera y la coordinación de la división, además de oficinas de vinculación, investigación y proyectos docentes.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Guillot' => [
            'code' => 'G', 'name' => null, 'category' => 'Servicios',
            'departments' => [],
            'photo' => 'gillot.webp', 'description' => 'Edificio donde los alumnos acuden a asesorías, tutorías y trámites de titulación y residencias. Alberga el Laboratorio de Alta Tecnología (LAT), la incubadora de empresas y varias salas de titulación.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Edificio Administración' => [
            'code' => 'AD', 'name' => null, 'category' => 'Administrativo',
            'departments' => [],
            'photo' => null, 'description' => 'Edificio administrativo del instituto. Aquí se encuentran Servicios Escolares, Recursos Humanos, Recursos Financieros y Caja, así como la Dirección y las subdirecciones Académica, Administrativa y de Planeación y Vinculación.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Centro de Información' => [
            'code' => 'CI', 'name' => 'Centro de Información (Biblioteca)', 'category' => 'Servicios',
            'departments' => [],
            'photo' => 'Biblioteca.webp', 'description' => 'Edificio del Centro de Información (Biblioteca), con acervo bibliográfico, salas de estudio, cubículos y equipo de cómputo.', 'phone' => '(656) 688-2500 Ext. 2181', 'synonyms' => 'biblioteca ci', 'height' => null,
        ],
        'Gimnasio' => [
            'code' => 'GM', 'name' => null, 'category' => 'Deportes',
            'departments' => [],
            'photo' => 'gym.webp', 'description' => 'Gimnasio del instituto, usado para clases de educación física y eventos deportivos.', 'phone' => '(656) 688-2500 Ext. 2161', 'synonyms' => 'gym', 'height' => 15,
        ],
        'Alberca' => [
            'code' => 'AL', 'name' => null, 'category' => 'Deportes',
            'departments' => [],
            'photo' => 'Alberca.webp', 'description' => 'Alberca del instituto, usada para clases de natación y actividades deportivas.', 'phone' => '+52 (656) 7054568', 'synonyms' => 'piscina', 'height' => 10,
        ],
        'Auditorio Multifuncional' => [
            'code' => 'AM', 'name' => null, 'category' => 'Servicios',
            'departments' => [],
            'photo' => 'multi.webp', 'description' => 'Auditorio donde se realizan conferencias, ceremonias y eventos especiales del instituto. Incluye el auditorio principal, uno secundario, la sala de ajedrez y la jefatura de Extraescolares.', 'phone' => null, 'synonyms' => null, 'height' => 13,
        ],
        'Nodo' => [
            'code' => 'N', 'name' => 'Nodo de Creatividad', 'category' => 'Servicios',
            'departments' => ['112300'],
            'photo' => 'nodo.webp', 'description' => 'Espacio de innovación donde los estudiantes experimentan con herramientas y tecnología de punta.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Oficinas de mantenimiento' => [
            'code' => 'MT', 'name' => 'Oficinas de Mantenimiento', 'category' => 'Servicios',
            'departments' => [],
            'photo' => 'mantenimiento.webp', 'description' => 'Oficinas donde se solicitan reparaciones y mantenimiento del equipo e instalaciones del instituto. Incluye talleres de carpintería y mantenimiento, y el área de jardinería.', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        'Cafeteria' => [
            'code' => 'CF', 'name' => 'Cafetería', 'category' => 'Comida',
            'departments' => [],
            'photo' => 'Cafeteria.webp', 'description' => 'Cafetería principal del instituto, donde los estudiantes pueden comer entre clases.', 'phone' => null, 'synonyms' => 'comedor comida', 'height' => null,
        ],
        'Coffee Shop' => [
            'code' => 'CS', 'name' => null, 'category' => 'Comida',
            'departments' => [],
            'photo' => 'Coffee-Shop.webp', 'description' => 'Puesto de café frente al gimnasio, donde puedes comprar café, matcha, paninis y otros snacks.', 'phone' => '+52 (656) 3308840', 'synonyms' => 'cafe comida', 'height' => 4,
        ],
    ],
    // Llave: nombre del espacio. De SPACE_INFO.
    'spaces' => [
        'Consultorio Médico' => ['photo' => 'consultorio-medico.webp', 'description' => 'Consultorio médico y de enfermería para atención de primeros auxilios a la comunidad estudiantil.', 'synonyms' => 'doctor enfermeria'],
        'Liebre Shop' => ['photo' => 'liebre-shop.webp', 'description' => 'Tienda escolar donde se venden artículos, uniformes y papelería del instituto.', 'synonyms' => 'tienda papeleria uniformes'],
        'Sala de alumnos' => ['photo' => null, 'description' => 'Espacio de descanso y convivencia para los estudiantes entre clases.', 'synonyms' => null],
    ],
    // Llave: «polígono|espacio» de la oficina del departamento. De DEPT_IMG (110700).
    'office_photos' => ['Edificio Rivera Lara|Departamento Economico Administrativo' => 'eco-admin.webp'],
    // Grados de giro del polígono completo (contorno, interiores y accesos). De ROT_FIX.
    'rotations' => ['Edificio Guillot' => 180],
];
