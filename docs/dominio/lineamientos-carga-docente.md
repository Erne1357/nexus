# Lineamientos de carga docente: horas frente a grupo

Resumen de lo que dice la normativa oficial sobre cuántas horas debe dar un docente frente a grupo y de cómo las usa Nexus (regla **PL-01**, [reglas-de-negocio.md](reglas-de-negocio.md)). Lo que es de la norma va citado; lo que Nexus decidió por su cuenta va marcado **(supuesto por confirmar)**. Desde la tarea 1.50 HC-08 también se mide contra ellas (ver abajo).

## Fuentes oficiales

- **Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos** (Recursos Humanos, TecNM, 14 de febrero de 2008): <https://www.tecnm.mx/pdf/jur%C3%ADdico/REGLAMENTO_DOCENTE.pdf>
- **Catálogo de claves de categoría**: Documento del Proceso de Promoción para el Personal Docente de los ITs 2022: <https://www.tecnm.mx/menu/academicos/convocatorias_tecnm/Documento_del_Proceso_de_Promocion_para_el_Persomal_Docente_de_los_ITs_2022.pdf?doc=000858>

## Qué dice el Reglamento

| Artículo | Contenido |
|---|---|
| 140 | El personal docente de asignatura imparte cátedra según el número de horas que especifique su nombramiento. |
| 143 | Profesor de carrera de educación superior, horas frente a grupo por jornada (tiempo completo / tres cuartos / medio tiempo): **titular 22 / 16 / 12**, **asociado 24 / 18 / 12**, **asistente 26 / 20 / 14**. |
| 144 | Profesor investigador titular: **12 / 10 / 6**. |
| 146 | Técnico docente de carrera: **36 / 28 / 18**. |
| 147 | Si las horas frente a grupo asignadas a un profesor de carrera no coinciden con las de su categoría, se ajusta al límite inmediato superior o inferior más cercano, «sin que la diferencia exceda de dos horas»: **±2**. El resto de sus horas se dedica a apoyo a la docencia. |
| 149 | Quien tiene plaza de carrera de medio tiempo o de tres cuartos y además horas de asignatura cubre su plaza de carrera y, de las horas de asignatura, da frente a grupo: 1→1, 2→1, 3→2, 4→2, 5→3, 6→3, 7→4, 8→4, 9→5. Las demás horas van a apoyo a la docencia (art. 147). |
| 155 | Profesores y técnicos docentes de asignatura laboran las horas de su nombramiento, entre 1 y 19, y a lo más tres materias diferentes. |
| 156 | Los de carrera laboran: tiempo completo 40 h a la semana, tres cuartos 30 h, medio tiempo 20 h; a lo más tres materias diferentes. |

Las 40, 30 y 20 horas son la **jornada** (lo que se contrata y lo que Nexus llama «horas de plaza»); las horas **frente a grupo** son solo la parte de clases.

## Clave de categoría de la plaza

Una clave del SII es `E3` + jornada (2 dígitos: **35** asignatura, **36** medio tiempo, **37** tres cuartos, **38** tiempo completo) + categoría (2 dígitos); por ejemplo `E3817` es tiempo completo, titular C.

| Categoría | Claves (últimos 2 dígitos) |
|---|---|
| Profesor de carrera asociado A / B / C | 07 / 09 / 11 |
| Profesor de carrera titular A / B / C | 13 / 15 / 17 |
| Técnico docente asociado | 37 / 39 / 41 |
| Técnico docente titular | 43 / 45 / 75 |
| Investigador titular A / B / C | 59 / 61 / 63 |
| Asignatura A / B / C (E35) | 19 / 21 / 25 |
| Técnico docente de asignatura (E35) | 05 / 07 / 09 |

El catálogo no trae claves de «asistente»: la fila del art. 143 existe en la norma pero ninguna plaza la usa. Las categorías de dos letras del SII (IA, IP, IS, IT…) son personal de apoyo y asistencia a la educación.

## Cómo lo aplica Nexus (PL-01)

La categoría de cada plaza se guarda en `teacher_positions.category` (la importa el paso de plazas del SII y el comando `imports:fill-position-categories` la llena en las ya importadas). `Faculty\Rules\TeachingHours` da las horas frente a grupo de un docente; la banda de la orden de selección (SEL-05) es ese valor ±2.

- Plaza de carrera: la tabla de su familia y jornada (arts. 143, 144 y 146).
- Asignatura sola: todas sus horas (arts. 140 y 155).
- Asignatura más plaza de carrera: la tabla del art. 149. **(supuesto por confirmar)** Se aplica también con tiempo completo, aunque el artículo solo nombra medio tiempo y tres cuartos, y de 10 horas en adelante la mitad hacia arriba (la tabla llega a 9).
- Plaza de carrera sin categoría conocida: titular. **(supuesto por confirmar)**
- Apoyo y asistencia: 0 en esta cuenta, porque no es plaza docente; quien la tiene es de **plaza administrativa** y no se mide con esta tabla ni con la banda de ±2, sino con PL-03 y HC-22: sus horas administrativas (las de sus plazas de apoyo) más sus clases y horas externas no pasan de 42 h (confirmado el 27 de noviembre de 2026; que apoyo sea plaza administrativa y sus 36 h por omisión siguen siendo supuestos por confirmar). Ver PL-03 y HC-22 en [reglas-de-negocio.md](reglas-de-negocio.md).
- Honorarios: 0, lo que ya valían sus horas base; su tope sigue siendo `staffing.honorarios_max_hours` en HC-08. **(supuesto por confirmar)**
- HC-08 (tarea 1.50, confirmado el 26 de noviembre de 2026): se mide contra estas horas frente a grupo + 2 (art. 147), con el mismo respaldo del CSV que la selección, y dejó de ser tope duro: pasarse se permite con un oficio de conformidad del docente, que Nexus todavía no registra («oficio pendiente»). Ver HC-08 en [reglas-de-negocio.md](reglas-de-negocio.md).
- Varias plazas: se suman las horas de cada una (tomadas por familia y jornada).
- Sin plazas en Nexus, o con plazas que dan 0 h (solo apoyo u honorarios), el objetivo sale de las horas del CSV de la selección: 40 → 22, 30 → 16, 20 → 12 y cualquier otro valor n → n. **(supuesto por confirmar)**
- El escalón de SEL-06 sigue saliendo de las horas del CSV: no cambia.

## Horas extra y honorarios (tarea 1.81, PL-04)

Lo que pasa de las horas frente a grupo más 2 (art. 147) son **horas extra**. Por la resolución A2 (confirmado el 14 de diciembre de 2026; ver al pie), las horas extra y los honorarios aplican **solo a quien no tiene plaza de carrera**: se pagan como honorarios si el jefe de departamento las autoriza en Nexus (decisión del usuario, 27 de noviembre de 2026); sin autorización el docente firma el oficio de conformidad y no se le pagan. Al docente de carrera que pasa su banda se le pide oficio de conformidad y no se le aplica el tope de 44 h ni se le pagan honorarios. Para quien sí aplica, las horas de la plaza más las extra no pueden pasar de **44 h** (TC de 40 h con hasta 4 h de honorarios), parámetro `staffing.max_hours_with_honorarios`; la plaza administrativa sigue con 42 h (PL-03). Quien tiene un nombramiento de jefe de departamento, subdirección o dirección no puede tener honorarios. El oficio de conformidad todavía no se construye. Reglas: PL-04 y HC-22 en `reglas-de-negocio.md`.

## Resoluciones de la auditoría del 14 de diciembre de 2026

Decisiones del usuario sobre los lineamientos del TecNM frente a Nexus (confirmado el 14 de diciembre de 2026). El detalle vive en las reglas que cita cada línea, en `reglas-de-negocio.md`.

- **A1** (`reglamento-docente-tecnm#art-147`): la banda de ±2 h frente a grupo es una excepción aprobada por el ITCJ; Nexus avisa y deja pasar con oficio de conformidad. El registro del oficio en Nexus es tarea futura. Regla: HC-08.
- **A2** (`reglamento-docente-tecnm#art-147`): las horas de honorarios existen solo para quien no tiene plaza de carrera; a un docente de carrera que pasa su banda se le pide oficio de conformidad. Reglas: HC-08, HC-22, PL-04, SEL-05.
- **A3** (`reglamento-docente-tecnm#art-13` y `#art-155`): una plaza de asignatura de más de 19 h se acepta, pero se avisa. Regla: PL-05.
- **A4** (`reglamento-docente-tecnm#art-157`): el horario de lunes a viernes de 7:00 a 22:00 admite otro por convenio institucional; el sábado de EAD y de los campus que lo traen se documenta así. Reglas: PS-01, MS2.
- **A5** (Circular M00/045/2024 del TecNM): el alumno mixto se registra como EAD; excepción documentada, a revisar en la fase 10. Regla: MS7.
- **A6** (Calendario Académico TecNM 2026-2027): `20263` va del 24 de agosto al 11 de diciembre de 2026 y `20271`, del 25 de enero al 28 de mayo de 2027. Regla: TP-01.
- **A7** (aviso de privacidad del TecNM): la foto del personal y del alumno se queda en la ficha y en el organigrama como parte de la finalidad de identificación. Reglas: AC-22, CO-03, CO-06, CO-10.
- **C6** (`reglamento-docente-tecnm#art-155` y `#art-156`): HC-24 (hasta 3 materias distintas por docente) lleva candado por esos artículos. Regla: HC-24.
