<?php

return [
    'slug' => 'reglamento-estudiantes-tecnm',
    'title' => 'Reglamento de Estudiantes del TecNM',
    'issuer' => 'TecNM Dirección General / Dirección de Asuntos Escolares y Apoyo a Estudiantes',
    'url' => 'https://www.tecnm.mx/normateca/Direcci%C3%B3n%20de%20Asuntos%20Escolares%20y%20Apoyo%20a%20Estudiantes/Reglamento_de_Estudiantes_del_TecNM.pdf',
    'official' => true,
    'date' => 'sin fecha en el texto; PDF generado 2023-02-17',
    'version' => 'vigente (única publicada)',
    'validity' => 'confirmed',
    'evidence' => 'Es el único reglamento de estudiantes de la Normateca oficial del TecNM (área de Asuntos Escolares, actualizada el 4 de diciembre de 2026). No se halló una versión posterior. Cubre derechos, obligaciones, sanciones y recurso de revisión; no regula la inscripción ni los créditos.',
    'verified_on' => '2026-12-14',
    'superseded_by' => null,
    'departments' => ['Servicios Escolares', 'Desarrollo Académico'],
    'topics' => ['derechos y obligaciones', 'sanciones', 'recurso de revisión', 'conducta estudiantil'],
    'articles' => [
        [
            'ref' => 'art. 2, fracc. II',
            'title' => 'Definición de estudiante y modalidades',
            'quote' => 'Estudiante. Es la persona inscrita en cualquiera de los Programas Educativos del TecNM en sus diferentes niveles del tipo superior y sus modalidades de estudio: escolarizada, no escolarizada o mixta',
            'summary' => 'Un alumno solo es «estudiante» si está inscrito en un programa; las modalidades válidas son escolarizada, no escolarizada y mixta (apoya el perfil de flujo por modalidad).',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'En Nexus un alumno siempre pertenece a una carrera y a un plan. La forma de impartición (presencial, a distancia, etc.) es un catálogo con su propio perfil de flujo, que se puede relacionar con las categorías del reglamento.',
                    'verdict' => 'complies',
                ],
            ],
        ],
        [
            'ref' => 'art. 3',
            'title' => 'Pérdida de la condición de estudiante',
            'quote' => 'La condición de estudiante se pierde por: I. baja definitiva a petición expresa... II. Por no concluir los estudios dentro de los términos que marcan los planes de estudio... III. ...acciones que menoscaben la disciplina... IV. Por cumplir... y convertirse en egresado/a. La baja temporal suspende la condición de estudiante',
            'summary' => 'Estados del alumno: activo, baja temporal (suspende derechos: no inscribir ni cargar materias mientras dure), baja definitiva (por solicitud, por exceder el plazo máximo del plan, por sanción) y egresado. Debe existir un tope de tiempo para concluir según el plan.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Quien está en baja temporal no se cuenta para la oferta de materias. El tope de años para terminar la carrera todavía no lo vigila Nexus.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'art. 6, fracc. I',
            'title' => 'Número de control y carga académica vigente',
            'quote' => 'Ser reconocido como estudiante del TecNM, una vez aceptado y después de concluir los trámites de inscripción y reinscripción, mediante la asignación de un número de control y una carga académica vigente de acuerdo con su plan de estudios',
            'summary' => 'Todo alumno inscrito debe tener número de control y una carga académica vigente conforme a su plan; la carga se asigna tras concluir inscripción/reinscripción.',
            'applications' => [
                [
                    'rules' => ['AC-10', 'AC-13'],
                    'explanation' => 'El número de control identifica al alumno en todo Nexus. Su carga personal se asignará cuando llegue la inscripción.',
                    'verdict' => 'not_covered',
                    'issue' => 1250,
                ],
            ],
        ],
        [
            'ref' => 'art. 6, fracc. V',
            'title' => 'Plan de estudios vigente a la inscripción',
            'quote' => 'Cursar el plan de estudios de su elección vigente a la fecha de su inscripción de acuerdo con los programas establecidos por el TecNM',
            'summary' => 'El alumno conserva el plan vigente al momento de su inscripción: planes inactivos/antiguos deben mantener a sus alumnos; versionar planes por vigencia.',
            'applications' => [
                [
                    'rules' => ['HC-13'],
                    'explanation' => 'Aunque un plan deje de ofrecerse a nuevo ingreso, sus alumnos lo conservan y se les siguen abriendo grupos, como lo marca el reglamento.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 6, fracc. X',
            'title' => 'Jefatura de Departamento Académico coordina eventos',
            'quote' => 'Proponer y colaborar en la organización de eventos académicos, seminarios, conferencias... bajo la coordinación de la Jefatura del Departamento Académico o de Apoyo respectivo',
            'summary' => 'Reconoce la estructura de departamentos académicos y de apoyo con una jefatura responsable.',
            'applications' => [
                [
                    'rules' => [],
                    'explanation' => 'Nexus refleja la estructura de departamentos académicos y de apoyo, cada uno con su jefatura responsable.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 6, fracc. XIV',
            'title' => 'Protección de datos personales del estudiante',
            'quote' => 'Contar con la protección de la información personal proporcionada al TecNM para uso exclusivo de los procesos de prestación del servicio educativo, tutorías, solicitudes de beca, actividades culturales, deportivas, cívicas, eventos de egresados... conforme a la Ley Federal de Transparencia... y la Ley General de Protección de Datos Personales en Posesión de Sujetos Obligados',
            'summary' => 'Los datos de alumnos solo se usan para esos fines; limitar acceso por alcance/rol, bitácora de consultas y aviso de privacidad conforme a la LGPDPPSO.',
            'applications' => [
                [
                    'rules' => ['AC-22', 'AC-23'],
                    'explanation' => 'Los datos de los alumnos solo los ve el personal autorizado de su carrera y campus, y cada alumno acepta el aviso de privacidad del TecNM antes de usar el sistema.',
                    'verdict' => 'not_covered',
                    'issue' => 1247,
                ],
            ],
        ],
        [
            'ref' => 'art. 7, fracc. XV',
            'title' => 'Credencial intransferible',
            'quote' => 'Portar de manera visible la credencial que otorga el TecNM... dicha credencial es intransferible y debe emplearse para realizar todos los trámites académicos y administrativos',
            'summary' => 'La credencial identifica al alumno inscrito y es intransferible; sirve de identificación en trámites (apoya credencial/QR con número de control).',
            'applications' => [
                [
                    'rules' => ['AC-20', 'CO-06', 'CO-10'],
                    'explanation' => 'La credencial digital es personal: solo el alumno genera su QR y el código vence, para que no se pueda prestar y sirva para verificar su identidad.',
                    'verdict' => 'complies',
                ],
            ],
        ],
    ],
];
