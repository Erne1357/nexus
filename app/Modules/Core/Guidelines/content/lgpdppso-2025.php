<?php

return [
    'slug' => 'lgpdppso-2025',
    'title' => 'Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados (DOF 20-03-2025, última reforma DOF 14-11-2025)',
    'issuer' => 'Congreso de la Unión',
    'url' => 'https://www.diputados.gob.mx/LeyesBiblio/pdf/LGPDPPSO.pdf',
    'official' => true,
    'date' => '2025-03-20 (reforma 2025-11-14)',
    'version' => null,
    'validity' => 'confirmed',
    'evidence' => 'Es el texto vigente que publica la Cámara de Diputados, con última reforma del 14 de noviembre de 2025. Abrogó la ley de 2017 y el Aviso de Privacidad del TecNM 2026 la cita como fundamento.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Transparencia', 'Servicios Escolares', 'Sistemas y Computación'],
    'topics' => ['privacidad', 'datos personales', 'alumnos', 'docentes'],
    'articles' => [
        [
            'ref' => 'art. 3 fracc. IX, X',
            'title' => 'Datos personales y sensibles',
            'quote' => 'Datos personales: Cualquier información concerniente a una persona identificada o identificable. [...] Datos personales sensibles: Aquellos que se refieran a la esfera más íntima de su titular [...] estado de salud presente o futuro, información genética',
            'summary' => 'Datos de alumnos y docentes (nombre, kárdex, calificaciones, foto, correo) son personales; salud, discapacidad u origen étnico, si se capturan, son sensibles y requieren consentimiento expreso y por escrito. Distinguirlos en el inventario y en el aviso.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Nexus trata nombre, RFC, correo, foto y calificaciones como datos personales. Hoy no pide datos de salud ni otros sensibles; si algún día los pide, la ley exigirá consentimiento por escrito y se anotará en el inventario.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 7',
            'title' => 'Datos sensibles y menores',
            'quote' => 'Por regla general no podrán tratarse datos personales sensibles, salvo que se cuente con el consentimiento expreso de la persona titular [...] En el tratamiento de datos personales de menores de edad se deberá privilegiar el interés superior de la niña, el niño y el adolescente',
            'summary' => 'No capturar datos sensibles sin consentimiento expreso. Alumnos de primer ingreso menores de 18 años: privilegiar su interés superior y aplicar reglas de representación.',
            'applications' => [
                [
                    'rules' => ['AC-22'],
                    'explanation' => 'Nexus no pide datos sensibles, por eso no necesita consentimiento especial. Con alumnos menores de edad se aplica el aviso general; si se agregara algo sensible habría que pedir consentimiento expreso antes.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'arts. 14-15',
            'title' => 'Consentimiento',
            'quote' => 'el responsable deberá contar con el consentimiento previo de la persona titular [...] Libre [...] Específica [...] Informada. [...] Tratándose de datos personales sensibles, el responsable deberá obtener el consentimiento expreso y por escrito de la persona titular, a través de su firma autógrafa, firma electrónica o cualquier mecanismo de autenticación',
            'summary' => 'Registrar el consentimiento cuando no aplique excepción (expreso y por escrito, puede ser electrónico autenticado, para sensibles). Tácito por regla general si el aviso estuvo disponible. Menores: reglas de representación civil.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Al entrar por primera vez debes leer y aceptar el aviso de privacidad. Nexus guarda cuándo y qué versión aceptaste, y te lo pide de nuevo si el aviso cambia.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 16',
            'title' => 'Excepciones al consentimiento',
            'quote' => 'V. Cuando los datos personales se requieran para ejercer un derecho o cumplir obligaciones derivadas de una relación jurídica entre la persona titular y el responsable; II. Cuando las transferencias que se realicen entre responsables, sean sobre datos personales que se utilicen para el ejercicio de facultades propias, compatibles o análogas',
            'summary' => 'Carga académica, inscripción, kárdex, evaluación, servicio social, residencia y titulación se apoyan en la relación jurídica (fracc. V) sin consentimiento. Fotografías, difusión pública o usos no académicos sí lo requieren.',
            'applications' => [
                [
                    'rules' => ['CO-06', 'AC-20', 'AC-22', 'CO-S10'],
                    'explanation' => 'Para tu carga, horario y kárdex Nexus no pide permiso adicional porque son parte de tu relación con el Tec. La foto es un uso aparte: hoy solo está cubierta por el aviso general, y conviene un consentimiento específico.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'arts. 17-18',
            'title' => 'Calidad, conservación, bloqueo y supresión',
            'quote' => 'mantener exactos, completos, correctos y actualizados los datos personales [...] deberán ser suprimidos, previo bloqueo en su caso, y una vez que concluya el plazo de conservación [...] establecer y documentar los procedimientos para la conservación y, en su caso, bloqueo y supresión',
            'summary' => 'Permitir corregir datos inexactos, definir plazos de conservación (alumnos egresados, docentes dados de baja, periodos antiguos), revisarlos periódicamente y bloquear/suprimir al concluir, conciliando con la bitácora inmutable y la regla de no borrado físico.',
            'applications' => [
                [
                    'rules' => ['CF-S5', 'AC-17'],
                    'explanation' => 'Nexus permite corregir datos mal capturados y no borra registros, sino que los desactiva, para conservar el historial. Aún falta definir cuánto tiempo se guardan los datos de egresados y bajas y cómo bloquearlos.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'art. 19',
            'title' => 'Proporcionalidad',
            'quote' => 'El responsable sólo deberá tratar los datos personales que resulten adecuados, relevantes y estrictamente necesarios para la finalidad que justifica su tratamiento.',
            'summary' => 'Minimizar: cada vista y exporte muestra solo lo necesario; los horarios públicos no exponen más datos del docente de los indispensables; alcance por campus/carrera.',
            'applications' => [
                [
                    'rules' => ['AZ-03', 'CF-S5', 'CF-03'],
                    'explanation' => 'Cada pantalla enseña solo lo necesario para su función. El público ve horarios y nombre del docente, sin su RFC; el personal ve solo lo de su campus, carrera o departamento.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'arts. 20-22',
            'title' => 'Aviso de privacidad',
            'quote' => 'El responsable deberá informar a la persona titular, a través del aviso de privacidad [...] deberá ponerse a disposición en su modalidad simplificada. Art. 21: La denominación y el domicilio del responsable; Los datos personales [...] identificando aquéllos que son sensibles; El fundamento legal [...]; Las finalidades [...]; Los mecanismos [...] para ejercer los derechos ARCO; El domicilio de la Unidad de Transparencia',
            'summary' => 'Nexus debe mostrar aviso integral y simplificado (fracc. I, IV, VII y VIII del art. 21, con enlace al integral) al recabar datos, con los contenidos del art. 21. Omitirlo o dejarlo incompleto es causa de sanción (art. 132 V).',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23', 'LG-03'],
                    'explanation' => 'Nexus muestra el aviso del TecNM, simplificado primero y con enlace al integral, en el login y al entrar. El texto es del propio Tec y Nexus no lo altera; hay que confirmar que esté al día con la ley de 2025.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'arts. 25-26 y art. 3 fracc. XXI',
            'title' => 'Medidas de seguridad',
            'quote' => 'el responsable deberá establecer y mantener las medidas de seguridad de carácter administrativo, físico y técnico para la protección de los datos personales contra daño, pérdida, alteración, destrucción o su uso, acceso o tratamiento no autorizado, así como garantizar su confidencialidad, integridad y disponibilidad.',
            'summary' => 'Accesos solo por usuarios identificados y autorizados, esquema de privilegios por función, bitácora, respaldos y revisión de configuración. El nivel se calibra por sensibilidad, número de titulares y vulneraciones previas.',
            'applications' => [
                [
                    'rules' => ['AC-01', 'AC-10', 'AC-14', 'AC-25', 'CF-S5', 'CF-03'],
                    'explanation' => 'Nexus protege los datos con usuarios identificados, permisos por puesto, bitácora que no se borra, sesión que se cierra por inactividad y respaldos protegidos. Así se evita que alguien sin autorización los vea o altere.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 36',
            'title' => 'Confidencialidad',
            'quote' => 'todas aquellas personas que intervengan en cualquier fase del tratamiento de los datos personales, guarden confidencialidad respecto de éstos, obligación que subsistirá aún después de finalizar sus relaciones con el mismo.',
            'summary' => 'Todo puesto con acceso (jefes, coordinadores, escolares, cómputo) queda sujeto a confidencialidad; conviene registrar la aceptación y mantener alcance por puesto/campus/carrera.',
            'applications' => [
                [
                    'rules' => ['CF-03', 'CF-S5', 'AC-21'],
                    'explanation' => 'Cada persona con acceso solo ve lo que le toca por su puesto. Falta que quienes manejan datos firmen o acepten un compromiso de confidencialidad dentro del sistema.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'arts. 37-41',
            'title' => 'Derechos ARCO',
            'quote' => 'En todo momento la persona titular o su representante podrán solicitar al responsable, el acceso, rectificación, cancelación u oposición al tratamiento de los datos personales que le conciernen. [...] Art. 41 II: tratamiento automatizado, el cual le produzca efectos jurídicos no deseados [...] a evaluar, sin intervención humana, determinados aspectos personales',
            'summary' => 'Alumnos y docentes deben poder consultar y rectificar sus datos. Decisiones automatizadas (asignación de docentes, selección o evaluación) deben tener revisión humana y vía de impugnación.',
            'applications' => [
                [
                    'rules' => ['AC-15', 'AC-20', 'SEL-06', 'HC-08'],
                    'explanation' => 'Puedes ver tus datos en Nexus y pedir que se corrijan. El motor de horarios solo propone; siempre una persona valida y publica, así que nadie es evaluado sin intervención humana.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'art. 51',
            'title' => 'Portabilidad',
            'quote' => 'la persona titular tendrá derecho a obtener del responsable una copia de los datos objeto de tratamiento en un formato electrónico estructurado y comúnmente utilizado que le permita seguir utilizándolos.',
            'summary' => 'Nexus debe poder exportar los datos de un alumno o docente en formato estructurado (CSV/JSON/xlsx) a petición del titular.',
            'applications' => [
                [
                    'rules' => ['AC-20', 'AC-24'],
                    'explanation' => 'Nexus ya exporta horarios en archivos. Todavía no hay un botón que te entregue todos tus datos en un archivo que puedas reutilizar.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'art. 115',
            'title' => 'Verificación',
            'quote' => 'El responsable no podrá negar el acceso a la documentación solicitada con motivo de una verificación o a sus bases de datos personales, ni podrá invocar la reserva o la confidencialidad de la información.',
            'summary' => 'Bitácora e inventario de Nexus deben estar disponibles ante una verificación de la Secretaría Anticorrupción y Buen Gobierno o autoridad garante.',
            'applications' => [
                [
                    'rules' => ['CF-S5', 'AZ-03'],
                    'explanation' => 'Nexus guarda una bitácora que no se puede borrar y su modelo de datos está documentado, lo que sirve si una autoridad lo verifica. Falta el inventario de datos personales.',
                    'verdict' => 'not_covered',
                    'issue' => 1249,
                ],
            ],
        ],
        [
            'ref' => 'arts. 122 y 132',
            'title' => 'Medidas de apremio y sanciones',
            'quote' => 'Art. 132 III: Usar, sustraer, divulgar, ocultar, alterar, mutilar, destruir o inutilizar, total o parcialmente y de manera indebida, datos personales que se encuentren bajo su custodia; V. No contar con el aviso de privacidad; VIII. No establecer las medidas de seguridad; X. Llevar a cabo la transferencia de datos personales en contravención a lo previsto en la presente Ley',
            'summary' => 'Hay responsabilidad administrativa personal por uso o divulgación indebidos: justifica control de acceso por puesto, bitácora inmutable y no exportar listados con datos personales fuera de canales controlados. Multa de 150 a 1,500 veces la UMA (art. 122), no pagable con recursos públicos (art. 132).',
            'applications' => [
                [
                    'rules' => ['CF-03', 'CF-S5', 'AZ-03'],
                    'explanation' => 'Quien use o divulgue datos sin permiso puede ser sancionado personalmente. Por eso Nexus da acceso por puesto, registra cada cambio en una bitácora que no se borra y prohíbe subir datos reales al código.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'Transitorios Segundo fracc. IV y Cuarto',
            'title' => 'Abrogación de la ley de 2017 y sucesión del INAI',
            'quote' => 'IV. La Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados, publicada en el Diario Oficial de la Federación el 26 de enero de 2017',
            'summary' => 'Actualizar cualquier referencia en el aviso de privacidad o en la documentación de Nexus a la ley de 2017 o al INAI: ahora rige la ley de 2025 y la autoridad es la Secretaría Anticorrupción y Buen Gobierno.',
            'applications' => [
                [
                    'rules' => ['AC-23'],
                    'explanation' => 'El aviso de privacidad es del TecNM y Nexus lo copia tal cual. Si el Tec lo actualiza por la ley de 2025, que ahora lo vigila la Secretaría Anticorrupción y Buen Gobierno, Nexus lo cambia y pide aceptarlo otra vez.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
