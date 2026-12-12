# Asignación docente: el jefe da docente a cada grupo

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Para cada grupo de la carga de su departamento (el que **imparte** el grupo, GD-01: por omisión el de su materia, y otro si la coordinación lo cambió), Nexus calcula solo un **ranking** de los docentes que pueden darlo y
lo recalcula cada vez que cambia algo que lo afecta. El jefe de departamento o el jefe de proyecto docente (JPD)
asigna el docente desde «Asignación docente» (o desde el cajón del grupo en «Carga actual»): el primer lugar es un clic;
cualquier otro, con motivo. Las reglas duras del docente (choque, disponibilidad, tope duro de horas) impiden asignar.
Cada asignación queda en el historial del grupo y recalcula la **carga por docente**, donde el jefe ve las horas de
cada docente y decide sus horas extra (honorarios). El docente ve la oferta de su departamento y su carga en «Mi
espacio». Termina cuando todos los grupos tienen docente (o justificación) y la carga pasa al cierre
([Validación, cierre y aprobación](15-validacion-cierre-y-aprobacion.md)).

El otro camino para dar docente a los grupos, que los docentes elijan por turnos, está en
[Orden de selección](13-orden-de-seleccion.md); los dos conviven sobre la misma carga.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Jefe de departamento | `staffing.ranking.view`, `staffing.teacher.assign`, `staffing.teacher_load.view`, `staffing.honorarios.authorize`, `staffing.load_validation.department` (puesto `jefe_departamento`) | Ve el ranking, asigna y quita docentes, ve la carga por docente, decide las horas extra y marca revisada la carga de cada docente (VC-07) |
| Jefe de proyecto docente (JPD) | `staffing.ranking.view`, `staffing.teacher.assign`, `staffing.teacher_load.view`, `staffing.load_validation.department` (puesto `jefe_proyecto_docente`) | Ve el ranking, asigna y quita docentes (solo en su campus si su nombramiento lo tiene), ve la carga por docente y marca revisada la carga de cada docente (VC-07); no decide horas extra |
| Subdirección y directivos | `staffing.ranking.view`, `staffing.teacher_load.view` (puestos `subdireccion`, `directivo`) | Consultan el ranking y la carga por docente, de solo lectura |
| Administrador | Todos los permisos del módulo menos `staffing.offer.view` y `staffing.my_load.view` (`adminDenies()`) | Puede hacer lo mismo que el jefe |
| Docente | `staffing.offer.view`, `staffing.my_load.view` (puesto `docente`, permisos personales) | Ve la oferta de los departamentos donde está adscrito y «Mi carga» |
| Nexus (automático) | Jobs `ComputeRankings` y `RefreshTeacherLoads` | Recalcula el ranking y la carga por docente |

Los permisos de gestión se preguntan con la modalidad y el departamento que imparte el grupo (GD-01); asignar, además, con su campus
(`GroupTeacherAssignmentPolicy`).

**Cómo llega cada quien a estas pantallas.** «Carga actual», «Asignación docente» y «Carga por docente» están en el
área «Carga académica», grupo «Asignación»; a quien no administra solo le salen en el menú mientras el periodo de su
credencial tiene alguna carga sin publicar (MN-02).

- **Jefe y JPD:** las ven y las abren solo si la carga de su departamento está en una etapa de la pantalla (MN-06):
  «Asignación docente» y «Carga por docente» con la carga en Borrador, Propuesta, Asignación, Ajustes o Re-análisis;
  «Carga actual» en cualquier etapa. Fuera de esa etapa, la ruta responde 403.
- **Jefe de departamento enfocado** (MN-09, `core.department_heads_focused`, encendido por omisión, para el jefe de
  departamentos académicos con ese perfil activo): su menú, el buscador, la banda, los atajos de Inicio y las páginas
  recientes solo traen Inicio, Mi espacio, «Validar catálogos» y «Validar la carga». No tiene en el menú «Carga
  actual», «Asignación docente» ni «Carga por docente», aunque las puede abrir con el permiso y la etapa. Con ese menú
  asigna así:
  - desde «Validar la carga» (`/validacion/carga/departamento`): «Asignar», junto a un grupo sin docente, abre el
    cajón del grupo de «Carga actual» en su pestaña «Docente» (el mismo paso 4); «Editar» lo abre en «Sesiones y
    salones», desde donde pasa a «Docente»;
  - con una orden de selección a la vista, desde «Mi espacio › Orden de selección», con «Asignar a…»
    ([Orden de selección](13-orden-de-seleccion.md));
  - «Asignación docente» la abre por su dirección o desde los enlaces de otras pantallas de la carga que tampoco
    están en su menú («Cierre de la carga», «Choques y avance», «Paralelos», las sugerencias del re-análisis).
    Ningún aviso de la campana lleva a «Asignación docente».
  - A «Carga por docente», donde se deciden las horas extra y se marca la revisión de cada docente, llega desde la
    franja de «Validar la carga» del departamento: «Carga por docente» y, si puede marcar revisiones, «Revisar por
    docente», que la abre filtrada «Por revisar» (VC-07); también por su dirección.
- **JPD, Subdirección y directivos:** no los afecta el enfoque. Con «Mostrar la carga académica» apagado (MN-05),
  Subdirección y directivos no ven estas pantallas; el jefe y el JPD siguen viendo las de su etapa.
- **Docente:** «Mi espacio › Oferta Académica» y «Mi espacio › Mi carga» se ven siempre (MN-05).

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        S1[["Cambia un grupo, un docente o una materia"]]
        S2[["Recalcula el ranking del departamento<br/>en la cola, 5 s después"]]
        S3[["Recalcula la carga por docente<br/>en la cola, 5 s después"]]
        C1{"¿Choque, no disponible<br/>o pasa un tope duro?"}
    end
    subgraph JEFE["Jefe de departamento o JPD"]
        J1(["Abre «Asignación docente»"])
        J2{"¿La carga está en Asignación,<br/>Ajustes o Re-análisis?"}
        J3["Solo consulta; en Propuesta<br/>puede pasarla a Asignación"]
        J4["Elige un docente del ranking<br/>o lo busca por nombre o RFC"]
        J5{"¿Es el primer lugar<br/>del ranking?"}
        J6["Escribe el motivo"]
        J7(["El grupo queda con docente"])
        J8["Quita al docente con motivo"]
        J9["Marca revisada la carga de cada docente<br/>en «Carga por docente»"]
    end
    subgraph JD["Jefe de departamento"]
        H1["Abre «Carga por docente»"]
        H2{"¿El docente tiene horas extra<br/>y puede tener honorarios?"}
        H3["Autoriza o no sus horas extra"]
    end
    subgraph DOC["Docente"]
        D1["Ve el grupo en su oferta<br/>y en «Mi carga»"]
    end

    S1 --> S2
    S1 --> S3
    S2 --> J4
    J1 --> J2
    J2 -->|"no"| J3
    J2 -->|"sí"| J4
    J2 -->|"sí"| J8
    J4 --> J5
    J5 -->|"sí"| C1
    J5 -->|"no"| J6
    J6 --> C1
    C1 -->|"sí"| J4
    C1 -->|"no"| J7
    J7 --> S1
    J8 --> S1
    J7 --> D1
    S3 --> H1
    S3 --> J9
    H1 --> H2
    H2 -->|"sí"| H3
    H3 --> D1
```

### Cómo se ordena el ranking de un grupo

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        R1[["Junta candidatos: adscritos al departamento que imparte el grupo<br/>y preferentes de otros departamentos,<br/>con su experiencia en la materia y en sus equivalentes"]]
        R2[["Pregunta al validador por cada candidato<br/>con el grupo puesto"]]
        R3{"¿Choque, no disponible<br/>o no le caben las horas?"}
        R4[["Bloque final: no pueden tomarlo"]]
        R5{"¿Con el grupo pasa<br/>su banda de horas?"}
        R6[["Bloque «Pasan su banda»,<br/>se puede asignar"]]
        R7[["Bloque principal"]]
        R8[["Dentro de cada bloque: horas base, puntaje,<br/>lugar del semestre anterior, nombre"]]
        R9[["Guarda el ranking con su desglose"]]
    end

    R1 --> R2
    R2 --> R3
    R3 -->|"sí"| R4
    R3 -->|"no"| R5
    R5 -->|"sí"| R6
    R5 -->|"no"| R7
    R4 --> R8
    R6 --> R8
    R7 --> R8
    R8 --> R9
```

## Estados

Ninguno de estos estados se guarda: Nexus los calcula cada vez que pinta la pantalla.

### Ranking de un grupo (`RankingState`)

```mermaid
stateDiagram-v2
    [*] --> pending : Nace el grupo después del último recálculo
    pending --> ready : El recálculo le deja candidatos
    pending --> empty : El recálculo no encuentra candidatos
    ready --> empty : Un recálculo ya no encuentra candidatos
    empty --> ready : Un recálculo encuentra candidatos
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `ready` | El ranking con sus lugares | El grupo tiene renglones en `staffing_rankings` |
| `pending` | Espera su ranking; la pantalla se refresca cada 5 s | Sin renglones y el departamento no se ha recalculado desde que nació el grupo |
| `empty` | Nadie entró a su ranking | Ya se recalculó y ningún docente es candidato |

### Horas extra de un docente en el periodo (`ExtraHoursState`)

```mermaid
stateDiagram-v2
    [*] --> pending : Sus horas pasan de frente a grupo más 2 y la tolerancia
    [*] --> jefatura : Las pasa y es jefe, subdirector o director
    pending --> authorized : El jefe autoriza los honorarios
    pending --> unauthorized : El jefe no los autoriza
    authorized --> unauthorized : El jefe decide otra vez
    unauthorized --> authorized : El jefe decide otra vez
    authorized --> pending : Le suben las horas extra
    unauthorized --> pending : Le suben las horas extra
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `pending` | «N h extra · honorarios por autorizar (jefe de depto)» | Tiene horas extra y no hay decisión, o la decisión cubrió menos horas de las que ya tiene |
| `authorized` | «N h de honorarios autorizadas» | El jefe autorizó esas horas como honorarios |
| `unauthorized` | «N h extra no autorizadas · requiere oficio del docente (pendiente)» | El jefe no las autorizó; el oficio de conformidad todavía no existe en Nexus |
| `jefatura` | «N h extra · Jefatura: sin honorarios · requiere oficio del docente (pendiente)» | Tiene nombramiento de jefe de departamento, subdirección o dirección: nadie decide sus horas |

`jefatura` se calcula con el nombramiento vigente hoy y va antes que la decisión: quien recibe un nombramiento de jefe de departamento, subdirección o dirección pasa a `jefatura` desde cualquier estado, y al dejarlo vuelve a lo que diga su decisión guardada (o a `pending`). Sin horas extra no hay estado ni nada que decidir. Quien tiene plaza administrativa no tiene horas extra por banda
(PL-03); su límite es HC-22.

### Revisión de la carga de un docente (`TeacherLoadReviewState`, VC-07)

```mermaid
stateDiagram-v2
    [*] --> pending : Sin marca de este departamento
    pending --> reviewed : El jefe o el JPD la marca revisada
    reviewed --> changed : Le cambian los grupos
    changed --> reviewed : La marcan revisada otra vez
    reviewed --> pending : Quitan la revisión
    changed --> pending : Quitan la revisión
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `pending` | «Por revisar» (insignia neutra) | El departamento de la pantalla no tiene marca para el docente en el periodo |
| `reviewed` | «Revisada» (insignia de éxito) y, en el cajón, «Revisada por … · fecha» | La marca guarda los mismos grupos que la pantalla le cuenta hoy |
| `changed` | «Cambió desde la revisión» (insignia de advertencia) | Hay marca, pero sus grupos de hoy no son los guardados: le asignaron, quitaron o cancelaron alguno |

El mosaico y el filtro «Por revisar» cuentan `pending` y `changed`. La marca es por docente, periodo y departamento:
cada jefatura ve solo la suya.

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Nexus | Cola `bulk` | `QueueRankings` → job `ComputeRankings` → `RankGroups` | Lo disparan: nacen grupos; cambia el horario de un grupo (no un cambio solo de salón), se cancela, cambia de docente o de campus; cambian plaza, horas externas, disponibilidad, experiencia académica, adscripción, datos, acceso u horas frente a grupo del CSV de un docente; cambia si una materia cuenta en la carga del docente; se declara, veta o revoca una equivalencia entre materias (EXP-05); cambia el departamento que imparte un grupo (GD-01). Espera 5 s, uno por periodo, modalidad y departamento, sin encimarse | Borra y reescribe en una transacción los renglones de `staffing_rankings` de todos los grupos del departamento en esa modalidad y periodo, de todos los campus. Tabla derivada, sin bitácora | Nadie |
| 2 | Jefe, JPD, Subdirección, directivo, admin | «Asignación docente», `/staffing/assign` (`?vista=materia\|paneles`, `?grupo=`, `?depto=`, `?modalidad=`, `?campus=`, `?q=`, `?estado=`, `?materia=`, `?carrera=`, `?semestre=`) | Lee `AssignmentBoardQuery` y `GroupRankingQuery` | `staffing.ranking.view` en la modalidad y el departamento; periodo de carga de la credencial | Nada. Por materia muestra los 3 primeros lugares de cada grupo sin docente y el ranking completo al abrirlo; en dos paneles, el ranking y el historial del grupo elegido. En la vista por materia, sin `?estado=` ni `?grupo=`, abre en «Sin docente» si la carga recibe docentes y le quedan grupos sin docente | — |
| 3 | Quien tiene `academic_load.load.start_staffing` | «Asignación docente» | `StartStaffing` | La carga en Propuesta; Scheduling la veta con choques duros o grupos sin horario (el botón sale deshabilitado si ya se sabe) | La carga pasa a Asignación: sigue en [Estados de la carga](09-estados-de-la-carga.md) | Ver 09 |
| 4 | Jefe, JPD, admin | «Asignación docente» (ficha o ranking), o la pestaña «Docente» del cajón del grupo de «Carga actual» (`/staffing/carga-actual`), que también abre «Validar la carga» (`/validacion/carga/departamento`) | Pantalla: si el docente es el primer lugar, asigna; si no, pide el motivo. Luego `AssignTeacher` → `RecordTeacherAssignment` → `SetGroupTeacher` | `staffing.teacher.assign` en la modalidad, el campus y el departamento que imparte el grupo (GD-01); carga en Asignación, Ajustes o Re-análisis; docente activo; grupo no cancelado; sin HC-01, HC-09 ni HC-22; motivo si no es el primer lugar o no está en el ranking (HC-16). La pantalla pide el motivo siempre que no es el primer lugar; la Action no lo exige si hay una orden de selección viva o terminada que incluye la carga y guarda «Asignación durante la orden de selección» | Cierra la asignación vigente (`replaced_at`), cambia `groups.teacher_id`, crea la fila de `group_teacher_assignments` con el lugar («lugar N de M» o «fuera del ranking») y el motivo; bitácora `teacher_assigned` y la del grupo. Asignar al mismo docente no cambia nada. Si pasa su banda (HC-08) asigna y el aviso sale en el mensaje | Después del commit sale el evento del cambio de docente (pasos 1 y 7). VC-06: el docente asignado y, si reemplaza a otro, el que pierde el grupo reciben `TeacherAssignmentChanged` (campana; correo con su envío `staffing.teacher_assignment_changed` encendido, CE-03), salvo que quien actúe sea el propio docente, no tenga usuario o lo cargue el jefe (SEL-27: lo dice su renglón de la selección viva de la carga, donde gana la elección previa, o, sin él, su ficha) |
| 5 | Jefe, JPD, admin | «Buscar otro docente · nombre o RFC», bajo el ranking | `TeacherSearchQuery`, luego el paso 4 | Al menos 3 caracteres, hasta 10 resultados; cualquier docente activo de cualquier departamento (HC-21) | Lo mismo que el paso 4 | Nadie |
| 6 | Jefe, JPD, admin | «Quitar» junto al docente («Asignación docente») o en el cajón de «Carga actual» | `UnassignTeacher` → `SetGroupTeacher` | El mismo permiso del paso 4; carga en Asignación, Ajustes o Re-análisis; el grupo tiene docente; motivo obligatorio (hasta 500 caracteres en pantalla) | Marca reemplazada la asignación vigente, deja el grupo sin docente; bitácora `teacher_unassigned` con el motivo. Los salones del grupo no cambian | VC-06: el docente al que se le quita recibe `TeacherAssignmentChanged` con el motivo (como en el paso 4; tampoco al que carga el jefe) |
| 7 | Nexus | Cola | `QueueTeacherLoadRefresh` → job `RefreshTeacherLoads` → `RefreshTeacherTermLoads` | Lo disparan: cambio de docente, grupo cancelado con docente, grupos que nacen con docente, plazas, horas externas, horas autorizadas, horas del CSV, datos o adscripción del docente, materias que dejan o vuelven a contar. Espera 5 s, uno por periodo | Reescribe `teacher_term_loads` del periodo (base, frente a grupo, tope, externas, asignadas, extra, restantes, grupos) de cada docente activo con adscripción; sin bitácora | Nadie |
| 8 | Jefe, JPD, Subdirección, directivo, admin | «Carga por docente», `/carga-por-docente` (`?depto=`, `?modalidad=`, `?q=`, `?plaza=`, `?estado=`, también `?estado=por-revisar`) | Lee `TeacherLoadsBoardQuery`; «Calcular ahora» despacha `RefreshTeacherLoads` | `staffing.teacher_load.view` en la modalidad y el departamento; periodo de carga | Nada (o encola el recálculo). Mosaicos por estado: con horas extra, sin carga, con horas libres, completa, honorarios; cada mosaico lleva su revisión (VC-07) y la franja de cifras suma «Por revisar». El cajón muestra la revisión, los grupos por campus y la semana | — |
| 8 bis | Jefe, JPD, admin | Cajón del docente en «Carga por docente»: «Marcar revisada» o «Quitar revisión» | `MarkTeacherLoadReviewed` o `UnmarkTeacherLoadReviewed` | `staffing.load_validation.department` en la modalidad de la página y el departamento de la pantalla (`LoadTeacherReviewPolicy::review`); el docente sigue en el tablero. Subdirección y directivos ven el estado sin el botón | Crea o renueva el renglón de `load_teacher_reviews` con quién, cuándo y los grupos que la pantalla le cuenta (marcar otra vez con los mismos grupos no cambia nada), o lo borra; bitácora `teacher_load_reviewed` o `teacher_load_unreviewed`. No cambia la carga ni detiene el cierre | Nadie |
| 9 | Jefe de departamento, admin | Cajón del docente en «Carga por docente» | `DecideExtraHours` («Autorizar honorarios» o no autorizar) | `staffing.honorarios.authorize` en la modalidad de la página y en algún departamento donde el docente está adscrito; el docente tiene horas extra y no tiene jefatura, subdirección ni dirección | Crea o reemplaza la fila de `teacher_extra_hours_decisions` con la decisión y las horas que cubre; bitácora `extra_hours_decided` | Nadie; el docente lo ve en «Mi carga» |
| 10 | Docente | «Oferta Académica», `/mi-espacio/oferta` (`?depto=`, `?q=`, `?semestre=`, `?estado=`; `?seleccion=` y `?grupos=` son del horario de la selección) | Lee `TeacherOfferQuery` | `staffing.offer.view` y una ficha de docente activa ligada a su usuario; solo cargas en Asignación o un estado posterior de los departamentos donde está adscrito. Si hay una orden de selección a la vista para él, la página muestra esa orden en su lugar (flujo 13) | Nada: todos los grupos, sin forma de esconder uno (HC-17); con la carga publicada, los de la última versión. Ve las marcas de cada grupo (choque, no disponible, con horas extra, no le caben); su lugar en el ranking solo con `staffing.offer_shows_ranking` encendido (SEL-21) | — |
| 11 | Docente | «Mi carga», `/mi-espacio/mi-carga` (`?periodo=`) | Lee `MyLoadQuery` | `staffing.my_load.view` y ficha ligada | Nada: sus grupos del periodo en curso por día, con huecos y traslados; de una carga publicada, la última versión. La cuenta de horas (tope, autorizadas, asignadas, restantes) y el estado de sus horas extra. Si ya tiene grupos en el periodo en planeación y la carga no está oculta, ofrece verlo. Las solicitudes de cambio siguen en [Solicitudes de cambio](14-solicitudes-de-cambio.md) | — |

## Reglas que aplican

- `HC-01` — el docente no puede tener dos sesiones empalmadas en ningún campus: `AssignTeacher` lo veta con el
  validador y `SetGroupTeacher` lo vuelve a revisar, con la exclusión de la base como respaldo.
- `HC-09` — no se asigna en bloques que el docente marcó no disponibles: veto en `AssignTeacher`.
- `HC-22` — tope duro: quien tiene plaza administrativa no pasa de `staffing.administrative_max_hours` (42 h) y en quien
  tiene plaza docente las horas de su plaza más sus horas extra no pasan de `staffing.max_hours_with_honorarios` (44 h). Veto en
  `AssignTeacher`; en el ranking es la marca «No le caben».
- `HC-08` — pasar la banda de horas frente a grupo (más la tolerancia `staffing.extra_hours_tolerance`) no veta: se
  asigna y el mensaje dice que falta el oficio de conformidad. En el ranking baja al bloque «Pasan su banda».
- `HC-16` — fuera del primer lugar, o sin lugar en el ranking, se exige motivo y se guarda el lugar; la Action no lo
  exige con una orden de selección viva o terminada sobre la carga.
- `HC-17` — el docente ve toda la oferta de su departamento desde que la carga está en Asignación.
- `HC-21` — el jefe o el JPD puede asignar a un docente de cualquier departamento que encuentre buscando.
- `PL-01`, `PL-02`, `PL-03`, `PL-04` — de dónde salen las horas frente a grupo, qué materias cuentan 0 h, la plaza
  administrativa sin banda y las horas extra con su decisión.
- `VC-06` — la jefatura que asigna, quita o reemplaza al docente de un grupo le avisa por la campana y, con su envío `staffing.teacher_assignment_changed` encendido (CE-03), por correo; no avisa lo que el docente hace en su turno, al docente que carga el jefe (SEL-27) ni los paquetes de datos, los importadores y los datos de demostración.
- `GD-01` — el grupo que imparte otro departamento es de ese departamento en todo: su jefatura lo asigna, entra a su ranking (con sus docentes adscritos), a su carga por docente, a su validación y a su orden de selección.
- `VC-07` — en «Carga por docente», el jefe o el JPD marcan revisada la carga del periodo de un docente para su departamento, con quién, cuándo y sus grupos (todos los que la pantalla le muestra, también los que imparte otro departamento); sigue revisada mientras sus grupos no cambien. No detiene el cierre ni avisa.
- `EXP-01` a `EXP-05` — en el ranking, la experiencia académica y las veces que impartió la materia cuentan también por sus equivalentes (el mejor nivel; sin contar dos veces el mismo grupo); el `preferente` de otro departamento en una equivalente entra como candidato. El ranking aún no muestra de qué materia viene (EXP-06).
- `LV-01`, `LV-02`, `LV-03` — todo grupo con docente se pinta «asignado» (lila) en esta pantalla y en las demás de la carga (salvo el horario de la orden de selección que ve un docente de la cola: [Orden de selección](13-orden-de-seleccion.md)); nombres de docente, salones y materias son enlace solo si quien mira puede abrir el destino; «Sin docente» es la misma ficha punteada `warning` en todas.
- `HC-23` — «Carga actual» muestra una etiqueta «Salones distintos» en la ficha del grupo cuyas sesiones usan más de un salón; es un aviso, no impide asignar ni cerrar (supuesto por confirmar).
- `MN-06` — el jefe y el JPD ven «Asignación docente» y «Carga por docente» según la etapa de su carga.
- Ranking docente (reglas-de-negocio.md, «Ranking docente (desempate)»): candidatos, puntaje
  (`staffing.weights`: grupo impartido 1, preferente 3, apto 1, punto de evaluación 2), ventanas
  (`staffing.history_terms` 6 semestres, `staffing.evaluation_terms` 2) y desempate. Orden real del código
  (`RankingScorer`): bloque (principal, «Pasan su banda», final), horas base de mayor a menor, puntaje de mayor a
  menor, mejor lugar del semestre anterior en la misma materia, modalidad y campus, nombre sin acentos, id.

## Lo que hace solo el sistema

- **Recálculo del ranking** (`ComputeRankings`, cola `bulk`, después de los avisos y correos de `default`): uno por
  periodo, modalidad y departamento; espera 5 s para juntar cambios; si ya corre, el siguiente espera y reintenta cada
  10 s hasta una hora; límite de 900 s. Al terminar emite `RankingsComputed`, que hoy nadie escucha: la pantalla de
  asignación se entera porque consulta cada 5 s mientras algún grupo a la vista está en `pending`.
- **Recálculo de la carga por docente** (`RefreshTeacherLoads`): uno por periodo, 5 s de espera, siempre todo el
  periodo; límite de 300 s.
- **Choques guardados:** el mismo cambio de docente recalcula los choques de Scheduling (ver
  [Horarios y motor](10-horarios-y-motor.md)).
- **Comandos y paquetes de datos** para operadores: `staffing:rank` (ranking de un periodo sin la cola),
  `staffing:teacher-loads` (carga por docente), y los tipos `staffing.group_teacher` (asignar o quitar con motivo,
  por `AssignTeacher` y `UnassignTeacher`) y `staffing.recompute_term` (ranking, carga por docente y choques al día).
- **Avisos:** asignar o quitar un docente avisa al docente (VC-06); decidir sus horas extra y marcar revisada su
  carga (VC-07) no avisan a nadie.

## Dónde está en el código

- Actions: `app/Modules/Staffing/Actions/AssignTeacher.php`, `UnassignTeacher.php`, `RecordTeacherAssignment.php`,
  `RankGroups.php`, `RankTermGroups.php`, `QueueRankings.php`, `RefreshTeacherTermLoads.php`, `DecideExtraHours.php`,
  `Validation/MarkTeacherLoadReviewed.php`, `Validation/UnmarkTeacherLoadReviewed.php`;
  `app/Modules/Scheduling/Actions/SetGroupTeacher.php`.
- Reglas del ranking: `app/Modules/Staffing/Rules/RankingScorer.php`, `RankingWeights.php`, `RankingWindow.php`,
  `RankingWindowSizes.php`, `CandidateMarks.php`, `RankingCandidate.php`; insumos en
  `app/Modules/Staffing/Queries/RankingInputsQuery.php`; equivalencias de materias en
  `app/Modules/Academic/Queries/EquivalentSubjectsQuery.php` y los listeners `RerankOnSubjectEquivalence` y
  `RerankOnTeachingDepartmentChange`.
- Enums: `app/Modules/Staffing/Enums/RankingState.php`, `RankingMark.php`, `ExtraHoursState.php`,
  `ExtraHoursDecision.php`, `TeacherLoadReviewState.php`, `StaffingPermission.php`.
- Pantallas: `app/Modules/Staffing/Livewire/pages/assign/`, `teacher-loads/`, `offer/`, `my-load/`, `current-load/`;
  componentes `current-load-drawer/`, `teacher-search/`; parciales en `app/Modules/Staffing/Views/assign/`.
- Policies: `app/Modules/Staffing/Policies/StaffingRankingPolicy.php`, `GroupTeacherAssignmentPolicy.php`,
  `TeacherTermLoadPolicy.php`, `TeacherExtraHoursDecisionPolicy.php`, `LoadTeacherReviewPolicy.php`.
- Jobs y listeners: `app/Modules/Staffing/Jobs/ComputeRankings.php`, `RefreshTeacherLoads.php`;
  `app/Modules/Staffing/Listeners/RerankOn*.php`, `QueueTeacherLoadRefresh.php`, `FollowGroupMovedToCampus.php`.
- Permisos, menú y parámetros: `app/Modules/Staffing/StaffingServiceProvider.php`.
- Pruebas: `tests/Feature/Staffing/AssignTeacherTest.php`, `UnassignTeacherTest.php`, `AssignPage*Test.php`,
  `RankGroupsTest.php`, `ComputeRankingsTriggersTest.php`, `ExtraHoursDecisionTest.php`, `TeacherLoadsPageTest.php`, `TeacherLoadReviewTest.php`,
  `TeacherOfferPageTest.php`, `MyLoadPageTest.php`, `CurrentLoadDrawerTest.php`; `tests/Unit/Staffing/RankingScorerTest.php`.
