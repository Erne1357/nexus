# Oferta académica y grupos del docente, Ene-Jun 2027

Plan de las tareas 1.230 a 1.239. Riel `riel/oferta-20271`. Escrito el 28 de diciembre de 2026. Las clases empiezan el 25 de enero de 2027.

## Objetivo

1. El alumno ve, sobre todo en el celular, lo que se ofrece en Ene-Jun 2027 y puede comparar opciones.
2. El docente ve sus grupos con los inscritos del último corte, imprime su horario y sus listas.
3. Los datos del SII entran a Nexus en minutos, desde una pantalla, y se pueden repetir cada día.

## Decisiones del usuario (confirmadas el 28 de diciembre de 2026)

| # | Decisión |
|---|---|
| OF-1 | La oferta de 20271 sale del SII para todos los departamentos. La carga de Sistemas en Nexus se conserva para comparar. |
| OF-2 | Es pública. Con sesión, el alumno abre directo en su carrera, retícula y semestre. |
| OF-3 | El alumno no ve cupos ni inscritos. |
| OF-4 | Los CSV se suben en una pantalla de Nexus. La lógica de las cargas masivas, la nueva y las que ya existen, pasa a procedimientos almacenados. |
| OF-5 | El código de los procedimientos vive en un repositorio privado y entra a producción por paquete. Nexus guarda el catálogo ([ADR-0044](../decisiones/0044-procedimientos-almacenados-para-cargas-masivas.md)). |
| OF-6 | De los docentes, el SII actualiza plazas y horas, y propone altas y bajas. Lo demás se queda como está en Nexus, igual que lo ya confirmado, como los docentes de Sistemas. |
| OF-7 | De los alumnos, grupos, calificaciones y demás se migran tal cual vienen del SII. |
| OF-8 | La oferta abre en la cuadrícula «Por hora» (hora por materia) y un control la cambia a «Por materia» (un renglón por grupo con días, hora, salón y docente). Las dos comparten filtros y selección. |
| OF-9 | El alumno arma posibles horarios (la maqueta trae tres opciones, número por confirmar). Se guardan solo en su dispositivo, y la pantalla dice siempre que no es una inscripción y que no aparta lugar. |
| OF-10 | La semana muestra los huecos y cuántas horas son: por hueco, por día y en total. Las horas seguidas sin ninguna clase se juntan en un renglón bajo, para no llenar la pantalla de vacíos. |
| OF-11 | A futuro (R3): cuando el alumno se inscriba en Nexus, podrá cargar completa una de sus opciones, si todos sus grupos siguen disponibles, sin que eso confirme la inscripción. |
| OF-12 | Nada brinca al interactuar: la hoja «Posibles horarios» mide lo mismo en todas las opciones, aunque estén vacías, con el aviso y las opciones fijos arriba, y solo se desplaza su contenido; la barra inferior tiene alto fijo. Los cambios son suaves y se quitan con movimiento reducido. |

**Por responder (el usuario está preguntando):** quién llena en el horario la preparación, el apoyo a la docencia y las horas administrativas; y si la lista de asistencia y el formato de firmas van por clase o por grupo del SII. Faltan los dos formatos.

## Qué trae el archivo

`grupos` (1 827) y `horarios` (8 631 sesiones), generados el 26 de diciembre de 2026.

- **Todo cruza:** las 744 claves de materia tienen su materia, plan y semestre en Nexus (14 planes, 126 combinaciones de plan y semestre), y los 129 docentes existen (127 activos). Todos los grupos tienen horario.
- **Paralelos:** 837 grupos comparten salón y hora con su grupo padre. Las clases reales son 990.
- **Faltan docentes:** solo 508 de los 1 827 grupos traen docente. Ciencias Básicas, Eléctrica y Electrónica e Industrial no traen ninguno. Mientras el SII no los asigne, esos docentes no verán grupos.
- **Sistemas:** los 97 grupos padres del SII están en Nexus. Un grupo tiene docente distinto.
- **Grupos «1» de TICs:** 8 materias, sin horario y con cupo de 1 a 3. No están con otra clave: el archivo no trae ningún grupo de esas materias. El «1» lo puso Nexus al no haber hora. Tampoco trae EMH-1016 F, y de INC-1005 trae B, C, H y J, pero no E.
- **Días 9 a 13:** parecen el segundo bloque del mismo día (13 es viernes): 109 grupos traen lunes a viernes más un 13. El importador del historial hoy los descarta. Son 132 sesiones.
- **Por aclarar con el SII:** el día 1 (2 sesiones de 10 horas), las aulas 998, 999, PCC y 603, los 104 grupos con cupo 1, y los choques entre grupos padres: 39 de salón y 11 de docente.

## Auditoría de la consulta del alumno

Medida a 390 × 844 con datos ficticios publicados (Electrónica, semestre 1: 6 materias, 43 grupos).

| # | Hallazgo | Gravedad |
|---|---|---|
| A1 | El alumno con sesión **no tiene en su menú** ninguna entrada a los horarios. Solo la ven quienes administran la carga. | Alta |
| A2 | El primer grupo aparece en el píxel 744 de 844. Título, PDF, retícula y selectores ocupan la primera pantalla completa. | Alta |
| A3 | Cada grupo mide unos 177 px: caben 4 por pantalla. El semestre completo son 9 000 px, casi 11 pantallas. | Alta |
| A4 | La tarjeta repite hora y salón en cinco celdas. En el archivo real, 1 704 de 1 827 grupos (93 %) tienen una sola hora y un solo salón: se dicen en una línea, «L a V 07:00 a 08:00 · 118». | Alta |
| A5 | No se puede filtrar por turno, hora o día, ni buscar una materia. | Alta |
| A6 | No se ve más de un semestre a la vez; el alumno irregular tiene que ir y volver. | Alta |
| A7 | No hay forma de juntar opciones ni de ver si se empalman. | Media |
| A8 | Los enlaces a salón miden 15 px de alto con letra de 11.5 px; el mínimo táctil del proyecto es 44 px. | Media |
| A9 | En el inicio, el buscador de docente está a 2 549 px, tres pantallas abajo de las 12 carreras. | Media |
| A10 | En el encabezado, el texto de campus y periodo se encima con la flecha del selector. | Baja |
| A11 | Los textos hablan de «tú» («Tu carrera y semestre»); la norma es «usted». | Baja |

### Propuesta de pantalla «Oferta académica»

- **Un renglón por grupo** de unos 52 px: letra, días y hora, salón, docente. Meta: de 10 a 12 grupos por pantalla, sin quitar información. Los días u horas distintos bajan a una segunda línea.
- **La materia es un encabezado fijo** mientras se recorren sus grupos, con clave, nombre, créditos y número de grupos.
- **Una sola barra arriba:** carrera, semestre (uno o varios) y filtros de turno y día. El resto va en un cajón.
- **«Posibles horarios»:** el alumno marca grupos en una de sus opciones, ve la semana con sus huecos (OF-10) y se le avisa si se empalman. Cada opción guarda la clave de la materia y la del grupo, para poder cargarla después (OF-11). Si una carga diaria del SII cambia o quita un grupo guardado, la opción lo dice.
- **Vista por hora** como alternativa: qué se ofrece a las 07:00, a las 08:00, etcétera.
- En escritorio, los mismos renglones en tabla.

El 28 de diciembre de 2026 el usuario vio tres maquetas con los grupos reales (renglones, por hora y armar horario) y eligió la de por hora con los renglones como vista alterna (OF-8 a OF-11).

## Sistemas contra el SII (1.233)

Primer cruce, el 28 de diciembre de 2026, con los archivos del 26 de diciembre: los 107 grupos de Sistemas en Nexus contra los padres del SII, por materia y letra. Se cruzan 97 y el SII no trae ninguno de Sistemas que falte en Nexus.

| Diferencia | Grupos |
|---|---|
| Sin horario en Nexus (grupo «1» de TIC) y sin grupo en el SII, como se esperaba | 8 |
| Con horario en Nexus y sin grupo en el SII: Introducción a la Programación F (IEME) y Algoritmos y Lenguajes de Programación E (IIND) | 2 |
| El SII los da también a TIC y en Nexus solo tienen cupo de Sistemas | 23 |
| Horario: Fundamentos de Redes E tiene en Nexus dos horas el viernes y en el SII una | 1 |
| Salón: tres con PCC en el SII y sin salón en Nexus, uno con LABCB contra LABBC, y Programación Orientada a Objetos B con dos salones en el SII | 5 |
| Cupo de 1 en el SII y de 30 en Nexus: Fundamentos de Programación C y Tutorías D | 2 |
| Docente: la misma persona registrada dos veces en Nexus, con y sin acento (se resuelve en 1.238) | 1 |

## Alumnos y kárdex del 29 de diciembre (1.237)

Llegaron `alumnos_todos`, `historia_alumno` y la `seleccion_materias` de 20263, con Ago-Dic 2026 cerrado. Se ensayó el cruce en SQL sobre una copia (la vista de 8092): 31 s sin escribir y 38 s escribiendo, contra más de 2 h del importador. Una segunda corrida no encuentra cambios. Nada de esto está en producción.

| Resultado | Cantidad |
|---|---|
| Alumnos nuevos o que faltan | 0 (los mismos 68 727) |
| Alumnos con cambios: estatus 420, semestre 7 217, especialidad 92, nombre 32, campus 17 | 7 355 |
| Materias de Ago-Dic 2026 que pasan de cursando a aprobada | 30 240 |
| Materias de Ago-Dic 2026 que pasan de cursando a reprobada | 7 606 |
| Renglones nuevos en el kárdex | 212 |
| Renglones que el SII ya no trae (quedan con borrado lógico) | 229 |
| Siguen cursando: inscritas en 20263 y sin calificación, casi todas Residencia Profesional y Tesis | 706 |

Lo que el procedimiento debe cuidar:

- **Columnas de sobra:** `alumnos_todos` pasó por Excel y trae seis columnas vacías al final. Los renglones con coma decimal quedan del mismo ancho que el encabezado, así que `SiiCsvReader` no los repara y lee mal el campus. Hay que quitar los campos vacíos del final antes de contar.
- **Materia por plan:** la clave del SII se busca primero en lo que ya cursaron los alumnos de ese plan y luego en `subject_aliases`. Es el mismo resultado que `subject_for_plan`, que solo existe en memoria durante la migración.
- **Grupo:** en 15 642 renglones viejos la historia no trae grupo y Nexus lo tiene de la selección. Se conserva.
- **Activo:** sale del estatus del SII (OF-7). El importador actual solo avisa y no lo cambia.
- **Tamaño:** la historia pesa 245 MB y la subida acepta 20 MB. Comprimida pesa cerca de 15 MB.
- **Sin calificar:** lo inscrito en el periodo cerrado y sin calificación (735, casi todo residencias) se conserva y se muestra «Sin calificar», no como reprobado (confirmado el 29 de diciembre de 2026). El ensayo conservó las 706 que Nexus ya tenía; el procedimiento debe agregar las que falten.

La `seleccion_materias` que llegó es de 20263. Los inscritos por grupo (1.234) no la necesitan: vienen en el archivo `grupos` de cada día.

### Cómo quedó

- **Pantalla «Alumnos y kárdex del SII»** (Administración › Datos), solo del administrador, con la forma de «Oferta del SII». Recibe alumnos, historia y, opcional, selección, en CSV o ZIP. Revisar y aplicar corren en la cola.
- **Procedimientos** `sii_student_prepare`, `sii_student_review` y `sii_student_apply`. Con los archivos del 29 de diciembre sobre el espejo: 26 s la revisión y 38 s la aplicación, con los mismos números que el ensayo.
- **Pide confirmar** si quita más de 500 calificaciones y del 0.1 % del kárdex, o si faltan más de 50 alumnos y del 1 % (supuesto por confirmar).
- **El alumno que no viene en el archivo no cambia**, y tampoco las calificaciones que no salieron del SII.
- **NIP:** solo se lee para las cuentas nuevas o que cambian de vigencia, y viaja cifrado en la cola. El archivo de alumnos se borra al aplicar o descartar. Un NIP cambiado en el SII de quien ya tiene su cuenta en orden no se actualiza aquí.

## Diseño de los datos

- **La oferta va aparte de la carga.** Los grupos del SII no entran a `groups`: sus restricciones de salón y docente rechazarían los choques y los paralelos, y mezclarían dos fuentes. Van a tablas propias del módulo AcademicLoad, con su corte. Las pantallas leen el último corte aplicado.
- **Paralelos:** se guardan todos, ligados a su padre. El alumno ve el de su carrera; el docente, la clase completa.
- **Actualización diaria:** se suben los CSV, el procedimiento de revisión calcula altas, cambios y bajas, la persona confirma y el de aplicación escribe en una sola transacción. Un archivo incompleto o que quita más grupos de lo normal se detiene y lo dice.
- **Inscritos:** salen de `seleccion_materias` (alumno, materia, grupo). La columna `alumnos_inscritos` sirve para comprobar el conteo. El alumno no los ve.
- **Docentes:** nada confirmado en Nexus se pisa. Las diferencias salen en un reporte y las bajas nunca se aplican solas.
- **Accesos:** las cuentas de alumnos nuevos cifran su NIP con bcrypt. Eso no se acelera con SQL y sigue en la cola.

## Tareas

| Tarea | Qué entrega | Depende de |
|---|---|---|
| 1.230 ✅ #1284 | Instalador de procedimientos por paquete (`core.stored_procedure`): catálogo, versión, huella y aviso si lo instalado no coincide | — |
| 1.231 ✅ #1284 | Pantalla de carga de grupos y horarios del SII, con revisión y aplicación por procedimiento. Pantalla C, solo para el administrador (28 de diciembre de 2026). Con los archivos reales, subir y revisar tarda cerca de 1 s y aplicar entre 1 y 2 s, así que corre sin cola | 1.230 |
| 1.232 ✅ #1284 | «Oferta académica» del alumno (`/oferta`): maquetas, pantalla nueva, entrada en su menú (A1 a A11). `/horarios` sigue igual, con lo publicado desde Nexus | 1.231 |
| 1.233 ✅ | Reporte de diferencias entre la carga de Sistemas y el SII. En el SII cada carrera tiene su grupo y apunta a un padre; en Nexus hay un grupo con cupos por carrera: se compara el padre con sus paralelos contra ese grupo. Maqueta A, «Por tipo de diferencia» (29 de diciembre de 2026). Pantalla «Carga contra el SII», para cualquier departamento con grupos en Nexus; la ve el administrador (confirmado el 30 de diciembre de 2026) (PR #1285) | 1.231 |
| 1.234 ✅ | La carga del docente sale de la oferta del SII, con lo que se edite después en Nexus (OF-03); sus grupos con inscritos, por carrera, y la fecha del corte (OF-04), del mismo archivo diario `grupos`. Maqueta B, «Lista y semana» (30 de diciembre de 2026). En su menú, «Carga Semestre Actual» y «Oferta Académica» en gris (MN-13) (PR #1286) | 1.231 |
| 1.235 ✅ | Horario del docente en la hoja del SII, para imprimir (HT-02), con sus datos laborales traídos de los archivos del SII (HT-01). Quedan en blanco las horas de preparación, apoyo y puesto hasta que lleguen las de 20271 (HT-03) (PR #PRNUM) | 1.231 |
| 1.236 | Lista de asistencia y formato de firmas. Opcional por ahora (29 de diciembre de 2026) | 1.234, formatos y respuesta pendiente |
| 1.237 ✅ | Alumnos y kárdex por procedimiento, tal cual el SII (PR #1285) | 1.230, archivos del SII |
| 1.238 | Cruce de docentes: plazas y horas, altas y bajas propuestas | 1.230, archivos del SII |
| 1.239 | Los demás pasos de la migración a procedimientos, uno por uno, comparando el resultado con el importador actual | 1.237 |

**Orden:** 1.230 a 1.232 primero, para publicar la oferta. Después 1.234, que debe estar antes del 25 de enero, junto con 1.235 y 1.236 cuando lleguen sus respuestas. 1.237 y 1.238 en cuanto lleguen los archivos. 1.239 al final.

**Pruebas:** cada procedimiento se compara con el importador actual sobre la misma copia: mismos conteos y mismas filas. Ensayo en el espejo antes de producción. Cada pantalla lleva su prueba de alcance: un docente no ve las listas de otro.

## Qué pedir al SII

Mismo reporte y mismos encabezados que las veces anteriores, en CSV.

| Archivo | Para qué | Cuándo |
|---|---|---|
| `grupos` y `horarios` de 20271 | Oferta y grupos del docente | Cada día |
| `seleccion_materias` de 20271 | Inscritos y listas | Cada día desde que abra la inscripción |
| `historia_alumno` y `seleccion_materias` de 20263 | Calificaciones de Ago-Dic 2026 | Una vez, con el semestre cerrado |
| `alumnos_todos` | Estatus, semestre y alumnos nuevos con su NIP | Con el cierre y al terminar la inscripción de nuevo ingreso |
| `docentes` y `docentes2` | Plazas y horas; altas y bajas | Una vez, y cuando cambien |

Preguntas para ellos: ¿los días 9 a 13 son el segundo bloque del mismo día, y qué es el día 1? ¿Qué son las aulas 998, 999, PCC y 603? ¿Qué significa cupo 1? ¿Cuándo asignan docentes Ciencias Básicas, Eléctrica y Electrónica e Industrial?
