<?php

return [
    'slug' => 'aviso-privacidad-tecnm-2026',
    'title' => 'Aviso de Privacidad Integral y Simplificado TecNM 2026 (oficinas centrales)',
    'issuer' => 'TecNM Dirección General / Dirección Jurídica',
    'url' => 'https://www.tecnm.mx/menu/proteccion_datos_personales/AVISO_DE_PRIVACIDAD_INTEGRAL_2026.pdf?doc=1',
    'official' => true,
    'date' => '2026-03-03',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Es la versión 2026 publicada en la página oficial de Protección de Datos Personales del TecNM y se funda en la Ley General de 2025. Cubre solo las oficinas centrales; el ITCJ solo enlaza al aviso integral de gob.mx, sin un aviso propio localizable.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Transparencia'],
    'topics' => ['privacidad', 'aviso de privacidad'],
    'articles' => [
        [
            'ref' => 'Sección 1, Fundamento legal',
            'title' => 'Base legal del tratamiento y funciones del TecNM',
            'quote' => 'El tratamiento de sus datos personales se realizará de conformidad con las funciones y atribuciones establecidas en los artículos 1º, 2º y 3º del DECRETO que crea el Tecnológico Nacional de México ... así como en actividades académicas, de vinculación, de docencia e investigación',
            'summary' => 'El tratamiento de datos académicos y de personal debe tener fundamento legal explícito (LGPDPPSO, arts. 3 fr. III, 10, 11, 12, 15, 19-22 y 59) y limitarse a las funciones del Instituto. Nexus debe documentar la base legal y la finalidad de cada dato que guarda. Este aviso es de oficinas centrales. Para datos propios del ITCJ, Nexus necesita un aviso del plantel.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Nexus muestra el aviso oficial del TecNM y registra que lo aceptaste. Todavía falta documentar, dato por dato, para qué se guarda y un aviso propio del Instituto.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'Sección 2, Finalidades (promoción docente)',
            'title' => 'Proceso de promoción del personal docente',
            'quote' => 'Coordinar el proceso de promoción para el personal docente de los Institutos Tecnológicos, unidades y centros.',
            'summary' => 'Los datos de docentes (plaza, categoría, horas) pueden usarse para promoción docente. Es una finalidad declarada, no una autorización para usos distintos como evaluaciones ajenas a ella.',
            'applications' => [
                [
                    'rules' => ['PL-01', 'PL-02'],
                    'explanation' => 'Los datos de plaza y horas de los docentes se usan para armar su carga y no para evaluaciones o usos distintos.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 2, Finalidades (movimientos de personal)',
            'title' => 'Prestaciones y movimientos de personal',
            'quote' => 'Tramitar prestaciones y movimientos de personal, como altas, bajas, promociones, licencias, modificaciones de datos personales y demás incidencias del personal adscrito al Tecnológico Nacional de México.',
            'summary' => 'Las altas, bajas, licencias e incidencias de docentes que Nexus use para asignar carga son datos personales con finalidad declarada. Se tratan con acceso por puesto y alcance, y cada cambio queda en bitácora.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Los cambios de personal y docentes solo los hacen quienes tienen permiso en su alcance, y cada cambio queda en la bitácora.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 2, Finalidades (identificación con fotografía)',
            'title' => 'Credencial con fotografía para ingreso al plantel',
            'quote' => 'Elaboración de una identificación vigente con fotografía, toda vez que es indispensable, para ingresar al Instituto Tecnológico correspondiente, y así optimizar los protocolos de vigilancia y protección civil dentro de nuestras instalaciones.',
            'summary' => 'La fotografía de alumnos y personal se recaba para la credencial de ingreso y protección civil. Nexus no debe usarla para otros fines sin base legal o consentimiento, por ejemplo para publicarla en listas visibles a terceros.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'CO-03', 'CO-06', 'CO-10'],
                    'explanation' => 'La foto se queda en la ficha y en el organigrama: es parte de la finalidad de identificación.',
                    'verdict' => 'approved_exception',
                    'decided_on' => '2026-12-14',
                    'decision' => 'La foto se queda en la ficha y en el organigrama: es parte de la finalidad de identificación (decisión confirmada).',
                ],
            ],
        ],
        [
            'ref' => 'Sección 3, Datos que se recabarán (identificación y contacto)',
            'title' => 'Categorías de datos personales',
            'quote' => 'Datos de identificación personal: Nombre completo, edad, número de cuenta o de trabajador, Registro Federal de Contribuyentes (RFC), Clave Única de Registro de Población (CURP), firma autógrafa o electrónica (FIEL) y fotografía. ... Datos de contacto: Números telefónicos fijos o celulares y correos electrónicos de índole particular.',
            'summary' => 'Nombre, número de control o de trabajador, RFC, CURP y contacto son datos personales. Nexus debe minimizar su exposición: no mostrarlos fuera del alcance del puesto, no ponerlos en exportes ni en fixtures sin anonimizar, y no incluirlos en logs.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Los archivos con datos personales no se suben al repositorio. Aún se puede reducir más dónde aparece el RFC para exponerlo lo menos posible.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 3, Datos que se recabarán (académicos y laborales)',
            'title' => 'Datos académicos y laborales',
            'quote' => 'Datos académicos y/o laborales: Nivel educativo, número de control, entidad o dependencia, carrera o área de trabajo y grado.',
            'summary' => 'Carrera, número de control, grado y área de trabajo son datos tratados. Las listas de alumnos por grupo, carga y horarios con estos datos se restringen por alcance de campus, unidad y carrera.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Las listas de alumnos, cargas y horarios solo las ve quien tiene el puesto y el alcance correspondiente.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 3, Datos sensibles (último párrafo)',
            'title' => 'Datos sensibles y su régimen especial',
            'quote' => 'Datos sensibles: Grupo sanguíneo, padecimientos y alergias. En el caso del tratamiento de los datos sensibles, se estará sujeto a lo previsto por los artículos 3º, fracción X, 7º y 15 de la Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados.',
            'summary' => 'Si Nexus guarda grupo sanguíneo, padecimientos o alergias (por ejemplo para la credencial o servicio médico), son datos sensibles con régimen reforzado: acceso mínimo, sin exportar y sin mostrarlos en pantallas generales.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus no guarda grupo sanguíneo, padecimientos ni alergias, por eso no hay datos sensibles que proteger.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 4, Transferencia de datos personales',
            'title' => 'Prohibición de transferencia salvo excepciones',
            'quote' => 'Los datos personales no serán objeto de transferencia, difusión ni distribución a terceros, salvo los supuestos de excepción previstos en los artículos 16, 22 y 64 de la Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados (LGPDPPSO).',
            'summary' => 'Nexus no debe difundir ni transferir datos a terceros, como integraciones externas, correos masivos con listas o servicios en la nube ajenos, salvo excepción legal o requerimiento fundado de autoridad. Cada transferencia debe quedar en bitácora.',
            'applications' => [
                [
                    'rules' => ['AC-22'],
                    'explanation' => 'Nexus no entrega datos a terceros con fines propios, pero el correo pasa por Microsoft. Falta documentar esa transferencia y llevar su registro.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 4, párrafo 2 (negativa de tratamiento)',
            'title' => 'Oposición al tratamiento',
            'quote' => 'En caso de manifestar su negativa de tratamiento será necesario elaborar un escrito antes de conceder sus datos personales, exponiendo los motivos de su impedimento a esta Unidad Administrativa y remitirla al correo: unidaddeenlace@nube.sep.gob.mx.',
            'summary' => 'La negativa al tratamiento se presenta por escrito y antes de entregar los datos. Nexus puede ofrecer un enlace al aviso y al canal de oposición, pero no resuelve la oposición por sí mismo.',
            'applications' => [
                [
                    'rules' => ['AC-23'],
                    'explanation' => 'Nexus enlaza el aviso con el canal oficial para oponerse; no resuelve la oposición, eso se hace por escrito ante el TecNM.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 5, Derechos ARCO',
            'title' => 'Ejercicio de derechos de acceso, rectificación, cancelación y oposición',
            'quote' => 'para ejercer sus derechos de acceso, rectificación, cancelación y oposición (ARCO), puede acudir personalmente o través de su representante, a la Unidad de Transparencia de la Secretaria de Educación Pública; o bien, hacerlo por vía electrónica ... a través de la Plataforma Nacional de Transparencia',
            'summary' => 'Nexus debe poder localizar, corregir y bloquear los datos de una persona titular cuando proceda un derecho ARCO. La cancelación debe conciliarse con la regla de no borrar bitácora ni catálogos, por ejemplo con bloqueo o desactivación. Debe mostrar a dónde acudir.',
            'applications' => [
                [
                    'rules' => ['AC-23'],
                    'explanation' => 'Nexus indica a dónde acudir para ejercer ARCO. En lugar de borrar, desactiva cuentas, para conservar la bitácora; falta un procedimiento para atender estas solicitudes.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'Sección 5, Gratuidad',
            'title' => 'Gratuidad del ejercicio de derechos',
            'quote' => 'El ejercicio de este derecho es gratuito, sin embargo, en algunos casos podrán realizarse cobros para recuperar los costos de reproducción, certificación o envío.',
            'summary' => 'Atender una solicitud ARCO en Nexus no debe tener costo por el sistema. Solo puede haber cobros de reproducción, certificación o envío.',
            'applications' => [
                [
                    'rules' => ['AC-23'],
                    'explanation' => 'Nexus no cobra por ningún trámite, incluida la atención de solicitudes de datos personales.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección 7, Cambios al Aviso de Privacidad',
            'title' => 'Modificaciones y vigencia del aviso',
            'quote' => 'El Tecnológico Nacional de México se reserva el derecho de efectuar en cualquier momento modificaciones, cambios o actualizaciones al presente Aviso de Privacidad ... a través de su página electrónica: https://www.tecnm.mx/',
            'summary' => 'El aviso puede cambiar sin plazo fijo. Nexus debe enlazar al aviso vigente en lugar de copiarlo, y revisar periódicamente su versión y fecha (la actual es del 03/03/2026).',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Si el TecNM cambia el aviso, Nexus lo actualiza con su nueva fecha y pide a todos aceptarlo otra vez.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
