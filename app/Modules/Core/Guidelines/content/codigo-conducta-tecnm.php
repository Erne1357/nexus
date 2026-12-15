<?php

return [
    'slug' => 'codigo-conducta-tecnm',
    'title' => 'Código de Conducta del Tecnológico Nacional de México',
    'issuer' => 'TecNM CEPCI / Dirección de Personal',
    'url' => 'https://www.tecnm.mx/dir_personal/cepci/documentos/Codigo_de_Conducta.pdf',
    'official' => true,
    'date' => 'desconocida',
    'version' => null,
    'validity' => 'probable',
    'evidence' => 'El sitio del ITCJ, en la sección de personal, lo enlaza como vigente.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Dirección'],
    'topics' => ['ética', 'conducta'],
    'articles' => [
        [
            'ref' => 'Sección VII, Glosario, num. 10 (Datos personales) y 27 (Transparencia)',
            'title' => 'Protección de datos personales bajo custodia',
            'quote' => 'DATOS PERSONALES: Cualquier información concerniente a una persona física, identificada o identificable. / TRANSPARENCIA: ... protegen los datos personales que estén bajo su custodia',
            'summary' => 'Quien opere Nexus debe proteger los datos personales de alumnos y docentes bajo su custodia: acceso por alcance (campus, unidad, carrera), bitácora inmutable y no exponer datos fuera del rol. Principio rector, no regla operativa concreta.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23', 'AC-01', 'CF-03'],
                    'explanation' => 'Nexus guarda datos de alumnos y docentes, así que cada persona ve solo lo de su campus, unidad o carrera, todo cambio queda en una bitácora que no se edita y se muestra el aviso de privacidad del TecNM.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección VII, Glosario, num. 13 (Discriminación)',
            'title' => 'Discriminación en la prestación del servicio',
            'quote' => 'distinción, exclusión, restricción o preferencia ... por: origen étnico o nacional, color de piel, cultura, sexo, genero, edad, discapacidades, condición social, económica, de salud ... embarazo, lengua ... estado civil, situación familiar, responsabilidades familiares ...',
            'summary' => 'Los criterios de asignación de carga, horarios, salones e inscripción no deben usar esos motivos como criterio. Los datos de salud, embarazo, estado civil o responsabilidades familiares de docentes o alumnos no deben ser criterio automático de ordenamiento, selección ni exclusión.',
            'applications' => [
                [
                    'rules' => ['SEL-06', 'SEL-07', 'SEL-22'],
                    'explanation' => 'Nexus ordena y asigna con horas de plaza, criterios institucionales y puestos, nunca con sexo, edad, salud, embarazo ni estado civil, para no discriminar.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección VII, Glosario, num. 17 (Imparcialidad)',
            'title' => 'Imparcialidad en decisiones',
            'quote' => 'no conceden privilegios o preferencias a organizaciones o personas, ni permiten que influencias, intereses o prejuicios indebidos afecten su compromiso para tomar decisiones o ejercer sus funciones de manera objetiva.',
            'summary' => 'Las reglas de selección de grupos y horarios, y de orden de elección de carga, deben ser objetivas, documentadas y trazables (con bitácora), sin privilegios personales; las excepciones requieren motivo registrado.',
            'applications' => [
                [
                    'rules' => ['SEL-06', 'SEL-07', 'SEL-22', 'SEL-23', 'HC-08', 'PL-01'],
                    'explanation' => 'Las reglas para elegir grupos y horarios son iguales para todas las personas, están escritas y cada cambio deja huella en la bitácora, para que nadie reciba privilegios por influencias.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Sección X, num. 5 (Austeridad y sin ostentación)',
            'title' => 'No aceptar beneficios por el cargo',
            'quote' => 'sin utilizar su cargo para obtener, pretender obtener o aceptar cualquier beneficio para sí o a favor de terceras personas, rechazando todo tipo de regalos con motivo del ejercicio de su función.',
            'summary' => 'Aplica a quienes asignan cargas, horarios, salones o cupos: no deben usarlo para beneficio propio o de terceros. Respalda la bitácora inmutable de cambios manuales y la prohibición de editarla.',
            'applications' => [
                [
                    'rules' => ['CF-03', 'AZ-02'],
                    'explanation' => 'Quien asigna cargas, salones o cupos deja huella de cada cambio en una bitácora que no se puede borrar, así se evita usar el cargo para beneficio propio.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
