# Orden de selección: los docentes eligen su carga por turnos

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026; orden fijo del departamento, SEL-22, docentes que carga el jefe, SEL-27, y «Turnos del día», SEL-28 a SEL-30 y CF-11, el 8 de diciembre de 2026; pasar a «Lo carga el jefe» con la selección publicada, SEL-33, el 10 de diciembre de 2026; devolver el turno a quien carga el jefe, SEL-34, el 11 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

El administrador arma la orden de selección de un departamento en un periodo y modalidad: sube un CSV de criterios,
Nexus calcula el orden y reparte turnos fijos (40 minutos por omisión, SEL-08). Al publicarla, las cargas incluidas pasan a Asignación y
cada docente recibe su día y hora. Un reloj que corre cada minuto avisa, abre y cierra los turnos, arma una ronda
extra para quien no terminó y cierra la selección. En su turno el docente toma grupos con su salón en «Oferta
Académica» y termina su carga; la jefatura puede asignar a mano en cualquier momento. Termina con la selección
`finished`: lo que quedó sin resolver lo asignan a mano el jefe o el JPD, y la carga sigue su camino hacia el cierre
([Validación, cierre y aprobación](15-validacion-cierre-y-aprobacion.md)).

Si el departamento ya armó su orden (SEL-22, tarea 1.122), el operador lo carga con un paquete de datos
(`staffing.selection_fixed_order`): cada docente de la lista con su turno, sin CSV ni ventana. Solo eligen los que vienen
en la lista; los de elección previa siguen sin turno. Lo demás (publicar, reloj, ronda extra) es igual.

El docente que carga el jefe (SEL-27, tarea 1.132: su ficha dice «Lo carga el jefe», o «Según su plaza» con todas sus
plazas vigentes al inicio del periodo de honorarios y el parámetro «Los de honorarios los carga el jefe»,
`faculty.head_loads_by_position`, encendido; viene apagado y entonces «Según su plaza» elige en su turno) sigue en la cola, esperando, sin lugar ni turno, para que la
jefatura lo elija en «Asignar a…»; no elige, no recibe avisos de turno ni de cancelación ni la invitación automática.
La marca la fija cada recálculo del borrador (`loaded_by_head` del renglón); publicada la selección ya no cambia. Todo lo
que pregunta si un renglón tiene turno lo hace con `SelectionEntry::hasTurn()` (ni elección previa ni lo carga el jefe);
si alguien trae las dos marcas, gana la elección previa (`SelectionEntry::isLoadedByHead()` es falso para él).
Con el orden fijo manda el orden del departamento: quien viene en él conserva su turno aunque sus plazas sean de
honorarios, y solo choca la ficha que dice «Lo carga el jefe», que rechaza publicar (no los demás recálculos); de los
que no vienen, entran sin turno los de elección previa y los que carga el jefe. Si ese docente abre «Oferta
Académica», en lugar de la barra del turno ve «Tu carga la captura la jefatura de tu departamento», con el botón
«Orden de selección»; sus fichas son las de los cuatro estados del docente de la cola («Tu grupo» los que le asignó la
jefatura) y el cajón del grupo le dice lo mismo en lugar de «Eliges solo en tu turno», sin invitarlo a tomar ni a soltar
un grupo.

La asignación por ranking del jefe está en [Asignación docente](12-asignacion-docente.md); las dos conviven sobre la
misma carga.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Administrador | `staffing.selection.manage` (no se concede a ningún puesto en `grants()`: lo tiene el admin) | Crea, prepara, publica y cancela la selección; sigue el monitor, donde le devuelve el turno a quien carga el jefe (SEL-34); envía o reenvía invitaciones; en «Turnos del día» (SEL-30) opera cada día: cambia el turno de quien todavía no elige (SEL-25), le da más tiempo a un turno (SEL-28), intercambia dos turnos (SEL-29), pasa a «Lo carga el jefe» a un docente por el que ya eligió la jefatura (SEL-33) y manda credenciales temporales (CF-11) |
| Docente de la cola | `staffing.selection.pick_own` (puesto `docente`, permiso personal) y un renglón en la cola de una selección ya publicada, siendo docente activo adscrito al departamento | Toma y suelta grupos en su turno, elige salón, termina o confirma su carga, confirma horas de su elección previa |
| Jefe de departamento y JPD | `staffing.selection.view` y `staffing.teacher.assign` (puestos `jefe_departamento`, `jefe_proyecto_docente`) | Ven el horario de la selección, asignan o quitan docentes a mano a cualquier hora; reciben la lista de pendientes al terminar |
| Subdirección y directivos | `staffing.selection.view` | Ven el horario de la selección, de solo lectura |
| Operador del servidor | Paquetes de datos (`nexus datos aplicar`) y comando `staffing:import-prior-choices` | Carga las elecciones previas y el orden fijo del departamento (SEL-22) y corrige: regresa una selección a borrador, pone o quita una elección previa |
| Nexus (automático) | Comando `staffing:advance-selections` cada minuto; job `InviteSelectionTeachersJob` | Avanza turnos y rondas, manda los avisos, invita a quien no tiene acceso; cada correo, solo con su envío encendido en «Correos y colas › Envíos» (CE-03) |

Los permisos de gestión se preguntan con la modalidad y el departamento de la selección (`SelectionPolicy`); asignar
a mano, con la modalidad, el campus y el departamento del grupo (`GroupTeacherAssignmentPolicy`).

**Cómo llega cada quien.**

- **Admin:** «Administración › Orden de selección» (`/staffing/orden-de-seleccion`), con `staffing.selection.manage`.
  No depende de la etapa de la carga ni del interruptor de la carga académica. Sin una selección cargada, arriba del
  paso 1 sale «Selecciones abiertas» (`OpenSelectionsQuery`): las que maneja con su alcance, en borrador, publicadas, en
  curso o en ronda extra, y las terminadas de un periodo actual o futuro, cada una con su estado y «Abrir», un enlace
  a `?seleccion=<id>`. El botón del paso 1 dice «Abrir selección» si ya hay una no cancelada del periodo, la modalidad y
  el departamento elegidos y quien entra la maneja (y la abre sin crear otra); si no, «Crear borrador» (fuera de su
  alcance, el 403 de siempre).
- **Docente de la cola:** «Mi espacio › Oferta Académica» (`/mi-espacio/oferta`), que se ve siempre (MN-05); todos los
  avisos de turno llevan ahí. Su orden de selección muestra de los compañeros solo nombre, lugar, turno y estado (SEL-26);
  el detalle completo, con el parámetro `staffing.selection_order_shows_peers` encendido o para quien tiene
  `staffing.selection.view`.
- **Jefe, JPD, Subdirección y directivos:** «Mi espacio › Orden de selección», que lleva a la misma ruta. Sale a quien
  tiene `staffing.selection.view` sin `staffing.offer.view` ni `staffing.selection.manage`, y solo mientras hay una
  selección suya a la vista (viva, o la última terminada de su periodo de carga); si no, no sale en el menú (MN-02).
  Como es de Mi espacio, no la ocultan el interruptor de la carga (MN-05), las etapas (MN-06) ni el enfoque del jefe de
  departamento (MN-09): para el jefe enfocado, que no tiene en el menú las pantallas de la carga, es la entrada a
  «Asignar a…» y «Quitar docente». El aviso de pendientes lleva a la selección terminada (`?seleccion=<id>`).

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph ADM["Administrador"]
        A1(["Crea el borrador del departamento"])
        A2["Prepara en siete pasos:<br/>cargas, CSV, espacios, salones, horario"]
        A3["Publica el orden"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Pasa las revisiones<br/>para publicar?"}
        S2[["Abre las cargas a Asignación<br/>y fija los turnos"]]
        S3[["Cada minuto: avisa, abre<br/>y cierra turnos"]]
        S4{"¿Quedaron pendientes<br/>al terminar la primera ronda?"}
        S5[["Arma la ronda extra"]]
        S6{"¿Quedaron pendientes<br/>al terminar la ronda extra?"}
        S8[["Los deja sin resolver"]]
        S7(["Selección terminada"])
    end
    subgraph DOC["Docente de la cola"]
        D1["Recibe su día y hora"]
        D2["En su turno toma grupos con salón"]
        D3["Termina su carga"]
        D4["Sin resolver: confirma su carga"]
    end
    subgraph JEFE["Jefe de departamento o JPD"]
        J1["Asigna o quita a mano,<br/>a cualquier hora"]
        J2["Recibe la lista de pendientes"]
    end

    A1 --> A2
    A2 --> A3
    A3 --> S1
    S1 -->|"no"| A2
    S1 -->|"sí"| S2
    S2 -.->|"avisa"| D1
    S2 --> S3
    S3 -.->|"avisa"| D2
    D2 --> D3
    S3 --> S4
    S4 -->|"no"| S7
    S4 -->|"sí"| S5
    S5 -.->|"avisa"| D2
    S5 --> S6
    S6 -->|"no"| S7
    S6 -->|"sí"| S8
    S8 --> S7
    S8 -.->|"avisa"| J2
    S8 --> D4
    J2 --> J1
    S2 --> J1
```

### Etapa 1: preparar y publicar

```mermaid
flowchart TB
    subgraph ADM["Administrador"]
        P1(["Elige periodo, modalidad y departamento"])
        P2["Paso 1: quita las cargas que no entran"]
        P3["Paso 2: sube el CSV de criterios"]
        P4["Empata o descarta los nombres sin docente"]
        P5["Paso 3: marca el tipo de espacio de las materias"]
        P6["Paso 4: corrige el tipo de los salones"]
        P7["Paso 5: fecha de inicio, ventana diaria, días y duración del turno"]
        P8["Paso 6: revisa la vista previa del orden"]
        P9["Paso 7: publica el orden"]
        P10["Corrige lo que dice el aviso"]
        P11["Invita a cada docente<br/>desde el monitor"]
    end
    subgraph SIS["Nexus (automático)"]
        N1{"¿Ya hay una selección<br/>no cancelada?"}
        N2[["Crea el borrador con su carga<br/>y las de otros departamentos"]]
        N3[["Calcula escalón y orden de la cola"]]
        N4{"¿Algún nombre<br/>sin empatar?"}
        N5[["Calcula la hora de cada turno"]]
        N6{"¿Pasa las revisiones<br/>para publicar?"}
        N7[["Recalcula la cola y abre<br/>las cargas a Asignación"]]
        N8{"¿Nadie de la cola tiene turno?<br/>(elección previa o lo carga el jefe)"}
        N9(["Queda terminada, sin turnos"])
        N10(["Queda publicada"])
        N12{"¿Envío «Invitación al publicar»<br/>encendido? (CE-03)"}
    end
    subgraph DOC["Docentes de la cola"]
        D1["Reciben su día y hora"]
        D2["Reciben la invitación de acceso<br/>si no lo tienen (no quien carga el jefe)"]
        D3["Con elección previa arriba de su banda:<br/>aviso para confirmar sus horas"]
    end
    subgraph OPE["Operador del servidor"]
        O1["Paquete: orden fijo del<br/>departamento (SEL-22)"]
    end
    O1 --> N11[["Reemplaza la cola: cada docente<br/>con su turno, sin CSV ni ventana"]]
    N11 --> P5

    P1 --> N1
    N1 -->|"sí"| P2
    N1 -->|"no"| N2
    N2 --> P2
    P2 --> P3
    P3 --> N3
    N3 --> N4
    N4 -->|"sí"| P4
    P4 --> N3
    N4 -->|"no"| P5
    P5 --> P6
    P6 --> P7
    P7 --> N5
    N5 --> P8
    P8 --> P9
    P9 --> N6
    N6 -->|"no"| P10
    P10 --> P9
    N6 -->|"sí"| N7
    N7 --> N8
    N8 -->|"sí"| N9
    N8 -->|"no"| N10
    N10 -.->|"avisa"| D1
    N10 --> N12
    N12 -.->|"sí: invita"| D2
    N12 -->|"no"| P11
    P11 -.->|"invita"| D2
    N9 -.->|"avisa"| D3
    N10 -.->|"avisa"| D3
```

### Etapa 2: el turno del docente

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        T1[["Avisa 10 minutos antes<br/>y al empezar su turno"]]
        T2{"¿Es su turno y<br/>el grupo está libre?"}
        T3{"¿Choque, no disponible<br/>o pasa un tope duro?"}
        T4{"¿El salón es elegible,<br/>o no hay ninguno elegible?"}
        T5[["Le asigna el grupo<br/>y el salón en sus sesiones"]]
        T6{"¿Sus horas quedan dentro<br/>de su banda de ±2?"}
        T7{"¿Marcó la casilla<br/>de responsabilidad?"}
        T8{"¿Le faltan horas<br/>y es la primera ronda?"}
        T9(["Terminó: se le autorizan sus horas"])
        T10(["Pendiente de la ronda extra"])
        T11[["Su turno de la primera ronda<br/>vence sin terminar"]]
        T0[["Inicio lo lleva a la Oferta<br/>mientras tiene turno (SEL-23)"]]
    end
    subgraph DOC["Docente de la cola"]
        D1(["Abre «Oferta Académica»"])
        D2["Toca una ficha libre del horario"]
        D3["Elige el salón en la lista o el mapa"]
        D4["Toma el grupo"]
        D5["Suelta un grupo que tomó"]
        D6["Usa «Terminar mi carga»"]
    end

    T0 --> D1
    T1 -.->|"avisa"| D1
    D1 --> D2
    D2 --> D3
    D3 --> D4
    D4 --> T2
    T2 -->|"no"| D2
    T2 -->|"sí"| T3
    T3 -->|"sí"| D2
    T3 -->|"no"| T4
    T4 -->|"no"| D3
    T4 -->|"sí"| T5
    T5 --> D2
    T5 --> D5
    D5 --> D2
    T5 --> D6
    D6 --> T6
    T6 -->|"sí"| T9
    T6 -->|"no"| T7
    T7 -->|"no"| D6
    T7 -->|"sí"| T8
    T8 -->|"sí"| T10
    T8 -->|"no"| T9
    T11 --> T10
```

### Etapa 3: el reloj, las rondas y el cierre

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático, cada minuto)"]
        R1(["Selección publicada"])
        R2{"¿Ya empezó<br/>el primer turno?"}
        R3[["Pasa a «En curso»"]]
        R4[["Cada turno vencido sin terminar<br/>queda pendiente de la ronda extra"]]
        R5{"¿Terminó la<br/>primera ronda?"}
        R6{"¿Hay pendientes?"}
        R7(["Terminada"])
        R8[["Arma la ronda extra: mismo orden,<br/>30 min después o más"]]
        R9[["Pasa a «Ronda extra»"]]
        R10{"¿Terminó la<br/>ronda extra?"}
        R11{"¿Siguen pendientes?"}
        R12[["Los pendientes quedan sin resolver"]]
        R13(["Terminada con pendientes"])
        R14[["Avisa 10 minutos antes<br/>y al empezar cada turno"]]
    end
    subgraph DOC["Docentes de la cola"]
        D1["Reciben los avisos de su turno"]
        D2["Reciben su hora de la ronda extra"]
        D3["Confirman su carga en «Oferta Académica»"]
    end
    subgraph JEFE["Jefe de departamento y JPD"]
        J1["Reciben la lista de pendientes"]
        J2["Asignan o quitan a mano<br/>desde el horario de la selección"]
    end
    subgraph ADM["Administrador"]
        A1["En «Turnos del día», antes de la ronda extra:<br/>cambia el turno de quien todavía no elige (SEL-25),<br/>le da más tiempo (SEL-28), intercambia dos (SEL-29)<br/>o pasa a uno a «Lo carga el jefe» (SEL-33);<br/>en el monitor, le devuelve el turno<br/>a quien carga el jefe (SEL-34)"]
    end

    A1 -.->|"avisa su hora nueva"| D1
    A1 --> R14
    R1 --> R2
    R2 -->|"no"| R14
    R2 -->|"sí"| R3
    R3 --> R4
    R4 --> R5
    R5 -->|"no"| R14
    R5 -->|"sí"| R6
    R6 -->|"no"| R7
    R6 -->|"sí"| R8
    R8 --> R9
    R8 -.->|"avisa"| D2
    R9 --> R10
    R10 -->|"no"| R14
    R10 -->|"sí"| R11
    R11 -->|"no"| R7
    R11 -->|"sí"| R12
    R12 --> R13
    R12 -.->|"avisa"| J1
    R14 -.->|"avisa"| D1
    R13 --> D3
    J1 --> J2
```

### Etapa 4: elección previa

```mermaid
flowchart TB
    subgraph OPE["Operador del servidor"]
        E1(["Corre la importación de la<br/>relación de materias"])
        E2(["Aplica un paquete de<br/>«elección previa»"])
    end
    subgraph SIS["Nexus (automático)"]
        E3{"¿Las selecciones del periodo<br/>y la modalidad están en borrador?"}
        E4(["Se rechaza: los grupos<br/>se asignan a mano"])
        E5{"¿Pone la marca?"}
        E6[["Le asigna sus grupos<br/>y marca la elección previa"]]
        E7[["Lo saca de la fila: sin lugar ni turno"]]
        E8[["Lo regresa a la fila;<br/>sus grupos se quedan"]]
        E9[["Al publicar, cierra su renglón<br/>con las horas de sus grupos"]]
        E10{"¿Sus horas quedan<br/>arriba de su banda?"}
        E11[["Le autoriza sus horas"]]
        E12[["Le pide confirmar"]]
    end
    subgraph DOC["Docente con elección previa"]
        D1["Recibe el aviso para confirmar sus horas"]
        D2["Marca la casilla y confirma<br/>en «Oferta Académica»"]
    end

    E1 --> E3
    E2 --> E3
    E3 -->|"no"| E4
    E3 -->|"sí"| E5
    E5 -->|"sí"| E6
    E5 -->|"no"| E8
    E6 --> E7
    E7 --> E9
    E9 --> E10
    E10 -->|"no"| E11
    E10 -->|"sí"| E12
    E12 -.->|"avisa"| D1
    D1 --> D2
    D2 --> E11
```

### Etapa 5: cancelar o regresar a borrador

```mermaid
flowchart TB
    subgraph ADM["Administrador"]
        C1(["Usa «Cancelar la selección»"])
    end
    subgraph OPE["Operador del servidor"]
        C2(["Aplica el paquete<br/>«selección a borrador»"])
    end
    subgraph SIS["Nexus (automático)"]
        C3{"¿Borrador o publicada, y antes<br/>de su hora de inicio?"}
        C4(["Se rechaza"])
        C5[["Queda cancelada; las cargas<br/>se quedan en Asignación"]]
        C6{"¿Estaba publicada?"}
        C7[["Avisa a los que tenían turno"]]
        C8{"¿Está cancelada?"}
        C12{"¿Ya estaba en borrador?"}
        C13(["Sin cambio; si se pidió vaciar la cola,<br/>borra todos sus renglones"])
        C9[["Vuelve a borrador: borra turnos,<br/>cierres y campanas de la selección"]]
        C10[["Quita las horas autorizadas<br/>desde la publicación"]]
        C11(["Borrador; grupos tomados<br/>y cargas sin cambio"])
    end
    subgraph DOC["Docentes de la cola"]
        D1["Reciben «Se canceló la selección»"]
    end

    C1 --> C3
    C3 -->|"no"| C4
    C3 -->|"sí"| C5
    C5 --> C6
    C6 -->|"sí"| C7
    C7 -.->|"avisa"| D1
    C2 --> C8
    C8 -->|"sí"| C4
    C8 -->|"no"| C12
    C12 -->|"sí"| C13
    C12 -->|"no"| C9
    C9 --> C10
    C10 --> C11
```

## Estados

### La selección (`SelectionStatus`)

```mermaid
stateDiagram-v2
    [*] --> draft : El admin crea la selección
    draft --> published : El admin publica con turnos
    draft --> finished : El admin publica y nadie de la cola tiene turno
    draft --> cancelled : El admin cancela antes de la hora de inicio
    published --> cancelled : El admin cancela antes de la hora de inicio
    published --> running : El reloj, al empezar el primer turno
    running --> extra_round : El reloj, al terminar la primera ronda con pendientes
    running --> finished : El reloj, al terminar la primera ronda sin pendientes
    extra_round --> finished : El reloj, al terminar la ronda extra
    published --> draft : Paquete de datos selección a borrador
    running --> draft : Paquete de datos selección a borrador
    extra_round --> draft : Paquete de datos selección a borrador
    finished --> draft : Paquete de datos selección a borrador
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `draft` | Borrador | El admin la prepara; los docentes no la ven |
| `published` | Publicada | Turnos fijos y avisados; las cargas ya están en Asignación; aún no llega el primer turno |
| `running` | En curso | Corre la primera ronda |
| `extra_round` | Ronda extra | Corren los turnos de quienes no terminaron |
| `finished` | Terminada | Ya no hay turnos; sigue a la vista de solo lectura para el docente y con «Asignar a…» para la jefatura |
| `cancelled` | Cancelada | No vuelve; se crea otra |

Publicada, en curso y ronda extra son «viva» (`SelectionStatus::live()`). Solo puede haber una selección no
cancelada por periodo, modalidad y departamento.

### El renglón de cada docente en la cola (`SelectionEntryStatus`)

```mermaid
stateDiagram-v2
    [*] --> waiting : Entra por el CSV o se agrega al final
    waiting --> done : Termina su carga, o trae elección previa
    waiting --> pending_extra : Cierra con menos horas, o su turno vence sin terminar
    pending_extra --> done : Termina su carga en la ronda extra
    pending_extra --> unresolved : Termina la ronda extra sin que cierre
    unresolved --> done : Confirma su carga
    done --> waiting : Se le quita la elección previa, o la selección vuelve a borrador
    pending_extra --> waiting : La selección vuelve a borrador, o el admin le cambia el turno (SEL-25) o lo pasa a «Lo carga el jefe» (SEL-33) antes de la ronda extra
    unresolved --> waiting : La selección vuelve a borrador
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `waiting` | Esperando (o «Lo carga el jefe», si trae `loaded_by_head`) | Aún no cierra; en su turno de la primera ronda puede elegir. Quien carga el jefe (SEL-27) se queda así, sin lugar ni turno: el reloj no lo mueve, hasta que el admin le devuelve el turno (SEL-34) |
| `done` | Terminó (o «Elección previa», si trae `prior_choice_at`) | Cerró su carga; ya no toma ni suelta grupos, solo la jefatura la cambia |
| `pending_extra` | Pendiente de la ronda extra | No cerró a tiempo o cerró con menos horas; vuelve a elegir en la ronda extra |
| `unresolved` | Sin resolver | Terminó la ronda extra sin cerrar; puede confirmar su carga y la jefatura asigna a mano |

El origen del renglón (`SelectionEntrySource`) es `csv` (viene en el CSV, con sus criterios) o `appended` (adscrito
al departamento que el CSV no trae, agregado al final sin criterios).

## Paso a paso

### Preparar y publicar (administrador, «Administración › Orden de selección», `/staffing/orden-de-seleccion`)

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | Paso 1 «Alcance», «Crear borrador» | `CreateSelection` (si ya hay una no cancelada, la abre) | `staffing.selection.manage` en la modalidad y el departamento elegidos | Crea la selección en `draft` (ventana 09:00 a 14:00, lunes a viernes, turnos de la duración del parámetro `staffing.selection_slot_minutes`, 40 min por omisión) con la carga del departamento y, completas y de todos los campus, las de otros departamentos que tienen algún grupo no cancelado de sus carreras (`LoadsOfDepartmentQuery`); bitácora `selection_created` | Nadie |
| 2 | Admin | Paso 1, «Quitar» junto a una carga | `SetSelectionLoads` | Borrador; la pantalla solo quita (la Action acepta cualquier carga del mismo periodo y modalidad). Para avanzar, al menos una carga | Cambia las cargas incluidas; bitácora `selection_loads_set` | Nadie |
| 3 | Admin | Paso 2 «CSV» | `ImportSelectionCsv` | Borrador; archivo `.csv` o `.txt` de hasta 2 MB, separado por `;`, con las columnas de SEL-06. Un renglón inválido va a la lista de errores; si ninguno es válido no toca la cola | Reemplaza la cola: un renglón por renglón válido con su escalón; empata cada nombre con un docente activo adscrito; con 0 o 2 o más coincidencias, o dos renglones con el mismo docente, queda sin docente; agrega al final a los adscritos que no vienen; recalcula orden y turnos; bitácora `selection_csv_imported`. El archivo se borra al leerlo | Nadie |
| 4 | Admin | Paso 2, «Elige al docente…» o «Descartar» en cada fila por resolver | `ResolveSelectionEntry` | Borrador; el docente activo y adscrito; que no tenga ya su renglón del CSV. Para avanzar, ninguna fila sin docente | Empata la fila (y borra su renglón agregado) o la borra; recalcula; bitácora `selection_entry_resolved` o `selection_entry_discarded` | Nadie |
| 5 | Admin | Paso 3 «Tipo de espacio de las materias» | `SetSubjectRequiredSpace` (Academic) | `update` sobre la materia. Para avanzar, ninguna materia de los grupos sin revisar | `subjects.required_space` | Nadie |
| 6 | Admin | Paso 4 «Tipo de los salones» | `UpdateRoom` (Facilities) | `update` sobre el salón; salones del departamento confirmados en su revisión validada. Sin revisión validada, un aviso dice que no se ofrecerá salón | `rooms.type` | Nadie |
| 7 | Admin | Paso 5 «Horario de turnos» (se guarda al cambiar cada campo) | `ScheduleSelection` | Borrador; al menos un día; ventana `HH:MM` que dure al menos un turno; duración del turno de 10 a 120 minutos (SEL-08). Para avanzar, inicio en el futuro, salvo si todos traen elección previa | Inicio, ventana, días y duración del turno; recalcula la hora de cada turno y el fin de la primera ronda; bitácora `selection_scheduled` | Nadie |
| 8 | Admin | Paso 6 «Vista previa del orden» | — (lee la cola) | — | Nada: muestra «Elección previa», «Lo carga el jefe» (SEL-27), «Puesto administrativo», los escalones y «Al final · no cumplen todos los criterios», y la cuadrícula de turnos | — |
| 8 bis | Admin | Pestaña «Turnos del día» con el borrador (vista previa) | — (lee `SelectionDayQuery`) | SEL-30: `staffing.selection.manage`; borrador con horario de turnos (sin horario, la pestaña dice que todavía no lo hay) | Nada en los turnos: muestra día por día los turnos que propone el borrador, cada docente con «Turno propuesto», sin «Ahora», «En su turno» ni acciones de turno (al publicar se recalcula el orden; las Actions de turno rechazan un borrador). Desde aquí sí se mandan credenciales (paso 17 sexies) | Solo las credenciales que se manden |
| 9 | Admin | Paso 7, «Publicar el orden» (modal) | `PublishSelection` → `OpenLoadForSelection` por carga | Borrador; renglones del CSV; ninguno sin docente; al menos una carga; cada carga en Borrador, Propuesta, Ajustes o Asignación; ninguna materia sin tipo de espacio; inicio en el futuro, salvo si nadie tiene turno (elección previa o lo carga el jefe); con el orden fijo, nadie con turno cuya ficha diga «Lo carga el jefe» («… tiene turno en el orden fijo del departamento (SEL-22) y su ficha dice que lo carga el jefe (SEL-27): vuelve a cargar el orden sin él o cambia su ficha a «Elige en su turno» o «Según su plaza».») | Recalcula la cola (entra al final quien se adscribió después; fija quién carga el jefe, SEL-27), pasa cada carga incluida a Asignación con su fila de transición y bitácora, sin las guardas de la transición normal: ni HC-14 ni HC-20, ni el diagrama de estados (de Borrador va directo), ni el veto de Scheduling (choques duros y grupos sin horario), ni, desde Ajustes, el de solicitudes de cambio aprobadas sin aplicar; cierra los renglones de elección previa, deja la selección `published` (o `finished` si nadie tiene turno); bitácora `selection_published` | A cada docente con cuenta y turno: «Ya puedes consultar tu turno de selección». A quien trae elección previa arriba de su banda: «Confirma tus horas de la elección previa». Encola las invitaciones de acceso, salvo a quien carga el jefe (SEL-27); con su envío `staffing.selection_invitation` apagado (CE-03) el trabajo no invita a nadie |

### Durante la selección

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 10 | Nexus | Comando `staffing:advance-selections`, cada minuto | `AdvanceSelections` | Selecciones publicadas, en curso o en ronda extra | Ver «Lo que hace solo el sistema» | Docentes y jefatura, según el momento |
| 10 bis | Docente (perfil activo Docente) | Entrar a Nexus, o abrir Inicio (`/`, ruta `home`: logo, «Volver al inicio», después de aceptar el aviso o cambiar la contraseña) | `HomeDestination` de Core, que implementa `HomeDestinationQuery` de Staffing (con `MySelectionTurnQuery`) | SEL-23: desde que se publica la selección de su departamento y hasta que su renglón se cierra (`done` o `unresolved`) o la selección termina o se cancela, cuenta el renglón con turno (primera ronda esperando, o pendiente de la ronda extra) aunque su turno sea más adelante. No aplica a quien tiene elección previa (SEL-16, sin turno) ni a quien carga el jefe (SEL-27), a quien no tiene renglón en el periodo de carga ni a otro departamento; un jefe, un JPD u otro perfil conserva el mapa. Una página pedida antes de entrar (`intended`) y las pantallas pendientes (cambio de contraseña, aviso de privacidad) no cambian | La persona llega a «Oferta Académica» y no al mapa. El mapa sigue a un paso: el icono de Inicio del menú abre `/?mapa=1`, y `?mapa=1` en Inicio muestra el mapa sin redirigir | Nadie |
| 11 | Docente | «Oferta Académica», `/mi-espacio/oferta` (horario de la selección), ficha del grupo → drawer, «Tomar» | `PickSelectionGroup` | `staffing.selection.pick_own` y renglón propio; es su turno (de las horas guardadas, aunque el reloj no haya corrido); no trae elección previa ni lo carga el jefe («Tu carga la captura tu jefe de departamento o el JPD: no tienes turno (SEL-27).») ni terminó; el grupo es de una carga incluida (cualquiera, también de otro departamento, campus o carrera), no está cancelado y no tiene docente («Este grupo ya fue asignado.»); la carga en Asignación, Ajustes o Re-análisis; sin violación dura de las reglas del docente según su estado (de fábrica HC-01, HC-09 y HC-22; RC-01); salón elegible (SEL-01 a SEL-04: del departamento que imparte el grupo, GD-01, y del campus del grupo) o, solo si no hay ninguno elegible, sin salón | Asigna el grupo con el motivo «Orden de selección, turno N» y pone el salón en todas sus sesiones no virtuales. Las elecciones de una selección se atienden de una en una | Nadie |
| 12 | Docente | Drawer del grupo, pestañas «Lista» y «Mapa» | `chooseRoomByMapKey` (el mapa avisa el salón tocado) | Solo salones elegibles | Nada hasta tomar el grupo. El mapa como tal está en [Mapa del campus](19-mapa-del-campus.md) | — |
| 13 | Docente | Drawer del grupo, «Eliminar selección» | `ReleaseSelectionGroup` → `UnassignTeacher` | Su turno; el grupo es suyo y lo tomó él en su turno | Quita el salón de todas las sesiones del grupo que lo tienen y al docente, con el motivo «Lo soltó en su turno de la orden de selección» | Nadie |
| 14 | Docente | «Terminar mi carga» (modal) | `FinishMyLoad::handle` | Su turno. Suma las horas de sus grupos en las cargas incluidas (las de una materia que no cuenta, 0) y las compara con sus horas frente a grupo ±2; fuera de esa banda exige la casilla; con plaza administrativa no hay banda | Queda `done`; si le faltan horas en la primera ronda, `pending_extra`. Al quedar `done` le autoriza en el periodo todo lo que HC-08 le cuenta (`GrantHourAllowance`); bitácora `selection_load_finished` | Nadie |
| 15 | Jefe, JPD | Horario de la selección (el jefe llega por «Mi espacio › Orden de selección»), drawer «Asignar a…» | `AssignTeacher` y, si también asigna salones, `AssignSessionRoom` | `staffing.teacher.assign` sobre el grupo; a cualquier hora; un docente de la cola (también el que carga el jefe, SEL-27, con su estado «Lo carga el jefe»); el salón, del campus del grupo, del departamento y confirmado, con las reglas de salón de siempre (HC-02 duro); sin violación dura de las reglas del docente según su estado (de fábrica HC-01, HC-09 y HC-22; RC-01) | Asigna sin motivo de HC-16 («Asignación durante la orden de selección») o con el que escriba, y el salón | VC-06: el docente asignado y, si reemplaza a otro, el que pierde el grupo reciben `TeacherAssignmentChanged` (lleva a «Oferta Académica» si tienen renglón en la selección viva); nada al que carga el jefe (SEL-27), salvo que traiga elección previa |
| 16 | Jefe, JPD | Drawer, «Quitar docente» | `UnassignTeacher` | Motivo obligatorio (hasta 500 caracteres) | El grupo queda libre; sus salones no cambian | VC-06: el docente al que se le quita recibe `TeacherAssignmentChanged` con el motivo, salvo que lo cargue el jefe (SEL-27) |
| 17 | Admin | Monitor (se refresca cada 10 s), «Acceso a Nexus»: «Enviar invitación» a quien nunca se invitó, «Reenviar invitación» después; el renglón dice cuándo salió la última | `InviteTeacherAccess` (Faculty) | `inviteAccess` sobre el docente; uno de la cola sin acceso cuya invitación no salió, venció o sigue vigente. Es del envío `core.access_invitation` (CE-03), no del de la publicación | Nueva invitación; la anterior deja de servir | Al docente, la invitación (ver [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| 17 bis | Admin | Monitor, «Avance por docente», o «Turnos del día» (paso 17 ter), «Cambiar turno» en la fila (drawer con el turno actual, la duración y la fecha y hora de inicio nuevas; en «Turnos del día», con el atajo «Al final de hoy», que pone el fin del último turno del día que se ve, y un aviso en texto si la hora se encimaría con otro turno, que no impide guardar) | `MoveSelectionTurn` | SEL-25: `staffing.selection.manage` (lo revisan la pantalla y la Action); selección publicada o en curso (en borrador se usa el paso 5; terminada, cancelada o en ronda extra, no); renglón `waiting`, o `pending_extra` sin cierre propio (quien cerró con menos horas vuelve a elegir en la ronda extra); no el que no tiene turno (elección previa o «Lo carga el jefe (SEL-27): no tiene turno.»), el terminado ni el sin resolver; inicio nuevo desde el minuto en curso (una hora anterior: «Esa hora ya pasó: en Nexus son las H:mm.»); puede ser antes del inicio de la selección (los dos cajones avisan que la selección empezará a esa hora); puede encimarse con el turno de otro renglón, que se queda a su hora (decisión del usuario del 8 de diciembre de 2026). Igual con el orden fijo (SEL-22); también se mueve a quien está eligiendo en ese momento | Inicio y fin nuevos (el fin, inicio más `slot_minutes`); conserva su lugar, su empate (en la ronda extra sigue compartiendo turno con quien empataba) y los grupos que ya había tomado; si estaba eligiendo, su turno en curso termina; con la selección publicada, su inicio (`starts_at`) pasa al primer turno de la cola, antes o después que el anterior (el mismo con el que el reloj la arranca); en curso o después no cambia; a un turno que queda a menos de 10 minutos se le da por avisado el «en 10 minutos»; el renglón queda `waiting` sin marcas de aviso; el fin de la primera ronda pasa al del último turno; bitácora `selection_turn_moved` con el turno anterior y el nuevo (y el inicio anterior y el nuevo de la selección, si cambió) | Al docente: «Ya puedes consultar tu turno de selección» con su hora nueva, por la campana y, con el envío `staffing.selection_turn_changed` encendido, por correo; el reloj le avisa 10 minutos antes y al empezar |
| 17 ter | Admin | Pestaña «Turnos del día» (se refresca cada 10 s; un componente propio, `staffing::components.selection-day`), con el selector de días | — (lee `SelectionDayQuery`) | SEL-30: `staffing.selection.manage` sobre la selección, preguntado a `SelectionPolicy` en cada acción; la pestaña sale con la selección publicada, en curso, en ronda extra o terminada (las dos últimas, de solo lectura: solo credenciales) y, como vista previa, en borrador (paso 8 bis); cada renglón o docente que llega del navegador se busca dentro de la selección. Quien no tiene turno (elección previa, SEL-16, o lo carga el jefe, SEL-27) no sale en la pestaña ni se encuentra. Un día elegido se queda aunque se mueva su último turno («Sin turnos este día») | Nada: la línea de tiempo del día (un bloque por turno con su inicio, su fin, su duración, «Ahora» si alguno de sus docentes está en su turno, atenuado si ya pasó, y «Se encima con el turno de …» si se cruza con el de alguien que todavía puede elegir); por docente, su estado («En su turno» por su propio inicio y fin, aunque haya otro en turno; «Se acabó su turno (pasa a la ronda extra)» mientras el reloj no lo pasa), sus grupos y horas, su acceso, sus acciones y, en una línea, por qué no aplica la que falta (el motivo de `MoveSelectionTurn`, `ExtendSelectionTurn` o `SwapSelectionTurns::refusal`) | — |
| 17 quater | Admin | «Turnos del día», «Dar más tiempo» (drawer con +5, +10, +20 y un campo de minutos) | `ExtendSelectionTurn` | SEL-28: `staffing.selection.manage`; selección publicada o en curso, antes de la ronda extra; renglón `waiting` con turno y su fin en el futuro (uno vencido se cambia con «Cambiar turno», SEL-25); de 1 a 120 minutos. Rechazos como error del campo | Solo el fin de ese turno (inicio, lugar, empate y marcas de aviso, iguales); los demás turnos no se mueven y pueden encimarse; quien comparte el turno no se alarga; el fin de la primera ronda pasa al del último turno; bitácora `selection_turn_extended`. El aviso de la pantalla dice a qué hora termina ahora | Al docente: «Ya puedes consultar tu turno de selección» con su hora de fin nueva, por la campana y, con el envío `staffing.selection_turn_changed` encendido, por correo |
| 17 quinquies | Admin | «Turnos del día», «Intercambiar con…» (drawer con los demás docentes que se pueden mover y no han empezado, de cualquier día, con su turno) | `SwapSelectionTurns` | SEL-29: `staffing.selection.manage`; los dos renglones se pueden mover según SEL-25, son de la misma selección y ninguno de sus turnos ha empezado (a quien se le pasó el turno no se le ofrece: se le da otro con «Cambiar turno»); no el mismo docente ni dos con el mismo inicio y fin. Rechazos como error del campo | Cada uno toma el inicio y el fin del otro; los dos quedan `waiting` sin la marca del aviso de inicio (la de «en 10 minutos» se da por puesta cuando el turno nuevo empieza en menos de 10 minutos); conservan su lugar y su empate; se recalcula el fin de la primera ronda; bitácora `selection_turns_swapped` | A los dos: su hora nueva; después, el reloj les avisa 10 minutos antes (salvo a quien le toca un turno a menos de 10 minutos) y al empezar |
| 17 sexies | Admin | «Turnos del día», «Enviar credenciales» en la fila (modal con el correo de destino; si ya eligió su contraseña, el aviso de que se reemplaza; si ya se le mandaron, cuándo y que la contraseña de ese correo deja de servir) o, arriba, «Enviar credenciales a los de este día» (modal con cuántos son y sus correos, y aparte quienes ya las recibieron, con la fecha; después, cuántas se mandaron a la cola y cuáles no, con su motivo) | `SendTeacherCredentials::byAdmin` (Faculty) → `SendTemporaryCredentials` (Core), una por docente | CF-11: `core.user.invite`; docente activo con usuario y correo institucional; cuenta activa, no de alumno, no la propia; si ya usa su cuenta, el correo institucional es el de su cuenta; el correo sale de verdad (no `log` ni `array`) y hay cuenta de envío conectada. El botón sale deshabilitado con el motivo cuando ya se sabe; si la Action se niega o el correo no se puede encolar, el modal dice por qué y que no cambió nada. «A los de este día»: los docentes del día con usuario que nunca han entrado y nunca las recibieron, o cuyo último envío de credenciales falló sin que saliera otro (`SelectionDayQuery`, con el registro de correos); a quien ya las recibió no se le vuelven a mandar, y a quien no se le pueden mandar por un motivo que ya se sabe se le lista aparte con el motivo, sin contarlo. Sale también con la selección en borrador, terminada o en ronda extra | Por docente, contraseña temporal propia con cambio obligatorio y `credentials_sent_at`; ver la fila 19 ter de [Acceso y cuenta](01-acceso-y-cuenta.md). El aviso de la pantalla dice que el correo quedó en la cola y a qué correo; la línea de acceso pasa a «Credenciales enviadas el …» y, si después ese correo falla en la cola, a «El correo de credenciales no salió: vuelve a enviarlas» (el error, en «Correos y colas») | Al docente: correo con su usuario, la contraseña temporal y el enlace a la pantalla de acceso (en cola, cifrado) |
| 17 septies | Admin | «Turnos del día», «Lo carga el jefe» en la fila (modal con el nombre del docente, el turno que pierde y lo que pasa) | `MarkSelectionEntryLoadedByHead` | SEL-33: `staffing.selection.manage` (lo revisan la pantalla y la Action); selección publicada o en curso, antes de la ronda extra; un renglón al que se le puede cambiar el turno (SEL-25: espera su turno, está en él o se le pasó sin cerrar su carga); no el único docente con turno de la selección. Un rechazo sale en el modal | El renglón queda como los que carga el jefe (SEL-27): `loaded_by_head`, `waiting`, sin lugar ni turno ni marcas de aviso; ya no elige y el reloj lo ignora; conserva sus grupos. Los que iban después recorren un lugar; el inicio de la selección publicada y el fin de la primera ronda se recalculan como en el paso 17 bis. No toca la ficha del docente: si la selección regresa a borrador (paso 24), la cola se arma otra vez sin la marca. Deja de salir en «Turnos del día» (su acceso, desde su ficha o el monitor, paso 17); bitácora `selection_entry_loaded_by_head` | Nadie |
| 17 octies | Admin | Monitor, tarjeta «Lo carga el jefe», «Devolver turno» en la fila (el drawer de «Cambiar turno» del paso 17 bis, con la fecha y la hora vacías) | `ReturnSelectionTurn` | SEL-34: `staffing.selection.manage` (lo revisan la pantalla y la Action); selección publicada o en curso, antes de la ronda extra (si no, el botón no sale); un renglón que está en «Lo carga el jefe», por SEL-33 o desde el borrador (SEL-27), no el de elección previa; inicio desde el minuto en curso, como en el paso 17 bis. Un rechazo sale en el campo | El renglón deja `loaded_by_head` y queda `waiting` con el turno escrito (el fin, inicio más `slot_minutes`), en el último lugar del orden y sin empate; conserva sus grupos; el reloj lo trata como a los demás. El inicio de la selección publicada y el fin de la primera ronda se recalculan como en el paso 17 bis. No toca la ficha del docente: si la selección regresa a borrador (paso 24), por criterios la cola se arma otra vez; con el orden fijo, el turno devuelto queda como parte del orden. Vuelve a salir en «Avance por docente» y en «Turnos del día»; bitácora `selection_turn_returned` | El docente: su turno (el aviso de la publicación, por la campana y, con el envío `staffing.selection_turn_changed` encendido, por correo) |
| 18 | Admin | «Cancelar la selección» (modal, en el paso 7 o en el monitor) | `CancelSelection` | Borrador o publicada, y sin hora de inicio o con la hora de inicio en el futuro | `cancelled`; las cargas se quedan en Asignación; nada se borra; bitácora `selection_cancelled` | Si estaba publicada: «Se canceló la selección de…» a cada docente de la cola con cuenta y turno (no los de elección previa ni los que carga el jefe) |

### Después de terminar

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 19 | Docente sin resolver | «Oferta Académica» con la selección terminada, «Confirmar mi carga» | `FinishMyLoad::confirm` | Su renglón `unresolved`; la misma banda y casilla que el paso 14; no toma ni suelta grupos | `done`, aunque tenga menos horas; le autoriza sus horas como en el paso 14; bitácora `selection_load_confirmed` | Nadie |
| 20 | Docente con elección previa | «Oferta Académica», «Confirmar» | `ConfirmPriorChoiceHours` | Selección publicada o después; al publicar quedó arriba de su banda; marca la casilla; las horas que vio son las de ahora | Guarda que confirmó y le autoriza todo lo que HC-08 le cuenta; bitácora `prior_choice_hours_confirmed` | Nadie |
| 21 | Jefe, JPD | Horario de la selección terminada (`?seleccion=<id>`, el enlace del aviso), «Asignar a…» y «Quitar docente» | `AssignTeacher`, `UnassignTeacher` | Como los pasos 15 y 16 | Como los pasos 15 y 16 | Nadie |

### Elección previa y correcciones (operador del servidor)

| # | Quién | Dónde | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 22 | Operador | `staffing:import-prior-choices <archivo>` (`--term`, `--campus`, `--modality`, `--user`, `--dry-run`) o paquete `staffing.prior_choice` con `estado: presente` | `ImportPriorChoices` → `RecordPriorChoice` | Las selecciones no canceladas del periodo y la modalidad que incluyen esos departamentos, en borrador; cada grupo del periodo y la modalidad, no cancelado, libre o ya suyo; su carga de Borrador a Re-análisis; sin HC-01. Todo o nada por docente | Asigna sus grupos con el motivo «Elección previa a la orden de selección», crea o amplía la marca con sus departamentos y recalcula esas colas: su renglón queda `done` sin lugar ni turno; cada grupo deja su bitácora `teacher_assigned` y la marca, `prior_choice_recorded` solo al crearla (ampliarla no la deja). La importación también llena el tipo de espacio vacío de las materias | Nadie |
| 23 | Operador | Paquete `staffing.prior_choice` con `estado: ausente` | `RemovePriorChoice` | Todas las selecciones no canceladas del periodo y la modalidad en borrador | Borra la marca; al recalcular, el docente vuelve a la fila (`waiting`); sus grupos se quedan; bitácora `prior_choice_removed` | Nadie |
| 24 bis | Operador | Paquete `staffing.selection_fixed_order` (`minutos`, `dias` con `fecha`, `inicio` y RFC en orden; `ventana` y `dias_semana` de la ronda extra) | `SetFixedSelectionOrder` → `RecomputeSelectionOrder` | Selección en borrador; docentes activos, sin repetir, sin elección previa que aplique ni con «Lo carga el jefe» en su ficha («… lo carga el jefe (SEL-27): no lleva turno; quítalo del orden o cambia su ficha a «Elige en su turno» o «Según su plaza».»; «Según su plaza» no choca: el orden manda y conserva su turno); turnos sin encimarse | `order_mode = fixed`; borra la cola y crea un renglón `appended` por docente con su lugar y turno; inicio en el primer turno; agrega sin turno a los del departamento que no vienen en el orden y tienen elección previa o los carga el jefe, por su ficha o por sus plazas (SEL-27; si en el borrador la ficha de alguien con turno pasa a «Lo carga el jefe», conserva su turno en los recálculos y lo que se rechaza, con el motivo, es publicar); con eso, importar el CSV y programar la ventana se rechazan, publicar no pide CSV y el docente listado entra por su renglón aunque esté adscrito a otro departamento; bitácora `selection_fixed_order_set`. Repetirlo con el mismo orden: «sin cambios» | Nadie |
| 24 | Operador | Paquete `staffing.selection_draft` (`vaciar_cola` opcional) | `ResetSelectionToDraft` | La selección no está cancelada | Vuelve a `draft` sin fechas y con la ventana por omisión; los renglones del CSV quedan `waiting` sin turno, cierre, elección previa ni marcas de aviso; los agregados se borran (con `vaciar_cola`, todos); quita las horas autorizadas desde la publicación, salvo a quien está en otra selección del periodo; borra las campanas de la selección. No mueve las cargas ni suelta grupos; bitácora `selection_reset_to_draft` | Nadie |

## Reglas que aplican

- `SEL-01` a `SEL-04` — salones elegibles: activos, del campus del grupo, del departamento que imparte el grupo (GD-01; enmienda de la tarea 1.120: antes «de la selección»), confirmados
  en su revisión validada, sin bloqueo y libres en todas las sesiones; tipo según la materia; en salas y
  laboratorios, primero los de cupo a cupo + 10 y después los más grandes, que se pueden elegir con el aviso
  «Le sobran N lugares» (enmienda de la tarea 1.143); reserva de salas. El servidor lo vuelve a revisar al tomar.
- `SEL-23` — durante su orden de selección, el Inicio del docente es «Oferta Académica» (con su perfil Docente y renglón vivo); `?mapa=1` abre el mapa.
- `GD-01` — un grupo que imparte otro departamento entra a la orden de selección de ese departamento, con sus salones propios y sin préstamo.
- `EXP-06` (supuesto por confirmar) — una materia que está en la experiencia del docente solo por una equivalente no lleva «Fuera de tu experiencia académica» y el drawer dice «En tu experiencia académica por equivalencia con <clave>».
- `LV-01`, `LV-02`, `LV-03` — para la jefatura sin renglón en la cola (y para quien ve como jefatura una selección terminada), el horario, las fichas y el cajón de la selección pintan «asignado» en lila; el docente de la cola ve en cambio cuatro estados, también en el cajón, con «Significado de los colores» arriba del horario (excepción de LV-01, por confirmar: «Tu grupo» en lila fuerte, «Asignada» en azul, «Se empalma con tu …» rayado en gris, «Libre» en gris liso). Docente, salón y materia enlazan solo si quien mira puede abrirlos, y los faltantes van como la ficha punteada `warning`.
- `SEL-05` — banda de ±2 sobre las horas frente a grupo (de sus plazas en Nexus; sin plazas, del CSV); fuera de ella
  se cierra solo con la casilla; con menos horas en la primera ronda se va a la ronda extra. HC-08 en Bloquea (RC-01) también veta al tomar un grupo (supuesto por confirmar).
- `SEL-06` — escalón = plaza del CSV (40 → 0, 30 → 1, 20 → 2, otro → 3) + criterios fallidos; quien falla alguno va
  al final de todo.
- `SEL-07` — primero quien tiene puesto administrativo, luego los demás; dentro, escalón, criterios fallidos y
  antigüedad; los iguales comparten turno.
- `SEL-08` — turnos consecutivos de la duración de la selección (40 minutos por omisión) en la ventana y los días; la ronda extra empieza al menos 30 minutos
  después del fin de la primera ronda (o de ahora, si el reloj corre tarde), alineada a la cuadrícula.
- `SEL-09` — el reloj cada minuto: pendientes, ronda extra, sin resolver, avisos de 10 minutos y de inicio.
- `SEL-10` — quien no viene en el CSV va después de los del CSV que cumplen, por fecha de contratación; la cola se
  recalcula al publicar.
- `SEL-11` — publicar exige las revisiones del paso 9 y abre las cargas a Asignación sin HC-14, HC-20 ni el veto de
  choques; cancelar solo antes de la primera hora y sin regresar las cargas.
- `SEL-12` — terminar autoriza en el periodo todas las horas que HC-08 le cuenta.
- `SEL-13` — invitación de acceso a los docentes de la cola sin acceso, al publicar.
- `SEL-14` — «Confirmar mi carga» de quien quedó sin resolver.
- `SEL-15` — los avisos al docente de la cola caen a su correo personal si no tiene institucional.
- `SEL-16` — elección previa: sin lugar ni turno, cerrada al publicar, «Confirma tus horas de la elección previa» si
  queda arriba de su banda.
- `SEL-20` — `academic-load:open-without-selection` abre las mismas cargas a Asignación sin publicar selección.
- `SEL-22` — orden fijo del departamento: lo carga un paquete, con un turno por docente; no se recalcula (SEL-06, SEL-07 y SEL-10 no aplican), no se agrega a los que no vienen y regresar a borrador lo conserva (vaciar la cola lo regresa a criterios).
- `CE-03` — cada correo de la selección es de su envío (`staffing.selection_invitation`, `staffing.selection_turn_published`, `staffing.selection_turn_changed`, `staffing.selection_turn_starting`, `staffing.selection_extra_round`, `staffing.selection_finished_pending`, `staffing.selection_cancelled`, `staffing.selection_prior_choice_hours` y `staffing.selection_access_held`), apagado por omisión: apagado, su aviso llega solo a la campana y, con la invitación al publicar apagada, el trabajo no invita ni marca a nadie y el admin invita desde el monitor. Reemplazó a SEL-24.
- `SEL-25` — con la selección publicada o en curso y antes de la ronda extra, el admin cambia el turno de quien todavía no elige (no el de elección previa ni el que carga el jefe, sin turno): inicio desde el minuto en curso (con la selección publicada, su inicio sigue al primer turno), misma duración, puede encimarse con otro (el otro se queda a su hora); conserva su lugar y su empate; vuelve a esperar, se le avisa y se recalcula el fin de la primera ronda.
- `SEL-26` — el docente ve de sus compañeros solo nombre, lugar, turno y estado; horas de la elección previa, confirmación, criterios y antigüedad solo la jefatura, el JPD y el admin, salvo con `staffing.selection_order_shows_peers` encendido (apagado por omisión). De sí mismo ve todo. Vale con el orden fijo.
- `SEL-27` — quien carga el jefe (su ficha o, con «Los de honorarios los carga el jefe» encendido, todas sus plazas vigentes al inicio del periodo de honorarios; si además trae elección previa, gana la elección previa) sigue en la cola sin lugar ni turno, con «Lo carga el jefe»; sin avisos de turno ni de cancelación ni el de VC-06, sin la invitación de SEL-13 ni la de AC-09; la jefatura le asigna sus grupos; la marca se fija en el borrador. Con el orden fijo, quien viene en él conserva su turno salvo que su ficha diga «Lo carga el jefe».
- `SEL-28` — antes de la ronda extra, el admin da de 1 a 120 minutos más al turno de quien está esperando o eligiendo; solo se recorre su fin, los demás turnos no se mueven y pueden encimarse; se le avisa.
- `SEL-29` — antes de la ronda extra, el admin intercambia los turnos de dos docentes que todavía no empiezan; conservan su lugar y su empate; se les avisa.
- `SEL-30` — «Turnos del día»: la línea de tiempo de un día con quién está en su turno (cada uno por el suyo), su avance, su acceso y las acciones de SEL-25, SEL-28, SEL-29 y CF-11, y por qué no aplica la que falta; de solo lectura con la selección terminada o en ronda extra, salvo las credenciales; en borrador, la vista previa de los turnos propuestos, también solo con credenciales; solo el admin.
- `SEL-31` — las horas del docente en otra modalidad u otro departamento del periodo (`teacher_external_loads`) se restan de lo que le pide la banda de SEL-05 (nunca abajo de 0); se cargan con el paquete `faculty.external_load` o en su ficha.
- `SEL-32` — con la selección publicada, el paquete `staffing.selection_access_hold` quita el acceso a los docentes con turno en ciertos días y les avisa por la campana y, con el envío `staffing.selection_access_held` encendido, por correo que su acceso llega N minutos antes de su turno; el admin se lo da a mano.
- `SEL-33` — antes de la ronda extra, el admin pasa a «Lo carga el jefe» a un docente con turno por el que ya eligió la jefatura: queda como los de SEL-27, sin lugar ni turno, y ya no elige; conserva sus grupos; no se le avisa; no aplica al único docente con turno.
- `SEL-34` — antes de la ronda extra, el admin le devuelve el turno a quien está en «Lo carga el jefe» (por SEL-33 o desde el borrador): escribe la fecha y la hora, y el docente queda en el último lugar, sin empate, y vuelve a elegir; conserva sus grupos; se le avisa su turno.
- `CF-11` — credenciales temporales por correo: una contraseña temporal propia de cada docente, nunca la por defecto; siempre con el correo de destino a la vista antes de mandarlas (ver [Acceso y cuenta](01-acceso-y-cuenta.md)).
- `HC-01`, `HC-09`, `HC-22` — de fábrica duros al tomar un grupo y al asignar a mano; `HC-08` de fábrica solo avisa. Lo que veta lo decide el estado de cada regla (RC-01): una de las duras en Avisa deja de vetar y `HC-08` en Bloquea sí veta al tomar (supuesto por confirmar).
- `HC-16` — con la selección viva o terminada sobre la carga, asignar a mano no exige motivo.
- `CE-02` — el aviso de pendientes al jefe y al JPD va al buzón de su puesto.

## Lo que hace solo el sistema

**El reloj** (`staffing:advance-selections`, cada minuto, sin encimarse; su candado vence a los 5 minutos). Para cada
selección publicada, en curso o en ronda extra, dentro del candado de la selección:

| Momento | Qué pasa | Quién se entera | Por dónde |
|---|---|---|---|
| Al publicar | Turnos fijos; las cargas pasan a Asignación | Cada docente con cuenta y turno: su día y hora. Quien trae elección previa arriba de su banda: «Confirma tus horas de la elección previa». Los de la cola sin acceso: la invitación (solo si la selección quedó publicada; no a quien carga el jefe, SEL-27) | Campana y correo |
| 10 minutos antes de cada turno | Nada cambia | El docente del turno: «Tu turno empieza en 10 minutos» | Campana y correo |
| Al empezar cada turno | El primero pasa la selección a «En curso» | El docente del turno: «Empieza tu turno de selección» | Campana y correo |
| Al vencer un turno sin terminar | El renglón queda `pending_extra`, con lo que eligió | Nadie en ese momento | — |
| Al terminar la primera ronda, sin pendientes | La selección termina | Nadie | — |
| Al terminar la primera ronda, con pendientes | Ronda extra en el mismo orden, al menos 30 minutos después | Cada pendiente: su nueva hora | Campana y correo |
| 10 minutos antes y al empezar cada turno extra | Nada cambia | El docente del turno | Campana y correo |
| Al terminar la ronda extra | Los pendientes quedan `unresolved`; la selección termina | El jefe y el JPD del departamento (quienes tienen `staffing.teacher.assign` ahí; el admin no): la lista de sin resolver, con enlace al horario | Campana y correo al buzón del puesto |
| Al cancelar una publicada | La selección queda cancelada | Los docentes de la cola con turno | Campana y correo |
| Al cambiar el admin un turno (SEL-25) | El renglón vuelve a esperar con su hora nueva y sin marcas de aviso; el fin de la primera ronda se recalcula | El docente: su hora nueva; después, sus avisos de 10 minutos y de inicio | Campana y correo |
| Al dar el admin más tiempo a un turno (SEL-28) | Solo se recorre el fin de ese turno; el reloj lo vence a su hora nueva; quien sigue empieza a la suya aunque se encime; el fin de la primera ronda se recalcula | El docente: su turno con la hora de fin nueva | Campana y correo |
| Al intercambiar el admin dos turnos (SEL-29) | Los dos renglones vuelven a esperar con su hora nueva y sin marcas de aviso | Los dos: su hora nueva; después, sus avisos de 10 minutos y de inicio | Campana y correo |
| Al devolver el admin el turno a quien carga el jefe (SEL-34) | El renglón deja «Lo carga el jefe» y espera su turno, en el último lugar; el fin de la primera ronda se recalcula | El docente: su turno; después, sus avisos de 10 minutos y de inicio | Campana y correo |

- Dos turnos pueden encimarse (SEL-25, SEL-28). Mientras se enciman, los dos docentes están en turno y eligen a la vez;
  sus elecciones se atienden de una en una con el candado de la selección. El monitor marca «En turno» a todos los que lo
  están (`SelectionTurnQuery::entriesInTurn`) y los nombra en «Ahora»; «Turnos del día» marca «En su turno» a cada uno
  por su propio inicio y fin, y la barra del turno del horario nombra a todos los que están en turno.
- Cada aviso de turno se manda una sola vez (marca por renglón) y no se avisa de un turno que ya pasó. Si el reloj se
  atrasa, pone al día los estados; el turno vigente se calcula de las horas guardadas, así que la pantalla y las
  Actions coinciden aunque el reloj no haya corrido.
- Los avisos salen solo si la transacción que los manda se confirma. La campana se guarda al confirmar; el correo va
  por la cola, a su correo institucional y, para los avisos al docente, a su personal si no tiene institucional
  (SEL-15). Los del reloj y el de cancelación se dirigen al puesto con el que el docente elige.
- Con el envío de un aviso apagado (CE-03), donde la tabla dice «Campana y correo» sale solo la campana (también el
  de pendientes: nada queda en espera del buzón del puesto). Las marcas de aviso se escriben igual, así que al
  encenderlo no se reenvía nada. Se decide al mandar cada correo (`SkipDisabledMailDispatch`).
- La invitación de acceso (`InviteSelectionTeachersJob`) siempre se encola después de publicar; no hace nada si la
  selección ya no está viva ni si su envío `staffing.selection_invitation` está apagado (lo deja dicho en la bitácora
  de la selección, sin marcar a nadie como invitado); una falla no detiene a las demás y la bitácora de la selección
  cuenta el resultado.
- Importar el CSV, resolver una fila, cancelar y regresar a borrador emiten `TeachingHoursChanged`: se recalculan el
  ranking, la carga por docente y los choques (ver [Asignación docente](12-asignacion-docente.md)).
- Cada grupo tomado o soltado cambia el docente del grupo: se recalculan el ranking, la carga por docente y los
  choques, igual que una asignación del jefe.
- «Oferta Académica» se refresca cada 5 s mientras la selección está viva; la cuenta regresiva del turno corre en el
  navegador desde la hora de fin que da el servidor.

**Cómo se liga con el estado de la carga.**

- **Qué cargas abre.** Las incluidas en la selección: por omisión, la del departamento y la de cada otro departamento
  que tenga algún grupo no cancelado de sus carreras en el periodo y la modalidad, completa (todos sus grupos, también
  los de otras carreras) y de todos los campus. El admin puede quitar cargas en el paso 1.
- **Cómo las abre.** Publicar pasa cada una de Borrador, Propuesta o Ajustes a Asignación (`OpenLoadForSelection`, con
  su fila de transición y bitácora; ya en Asignación no cambia; de Cerrada en adelante, publicar se rechaza). No pasa
  por la transición normal: no pide HC-14 ni HC-20, no sigue el diagrama de estados (de Borrador va directo a
  Asignación), no corre el veto de Scheduling (choques duros y grupos sin horario) ni, desde Ajustes, el de solicitudes
  de cambio aprobadas sin aplicar. No avisa a nadie del cambio de estado, tampoco a los jefes de los otros
  departamentos, que no ven la selección (su vista es del departamento de la selección).
- **Qué puede tomar el docente.** En su turno, cualquier grupo sin docente de esas cargas, también de otros
  departamentos, campus o carreras; de fábrica solo lo vetan HC-01, HC-09 y HC-22 del docente (según el estado de cada regla, RC-01) y la regla del salón. Los salones
  que se ofrecen son del departamento de la selección en el campus del grupo; si en un grupo no hay ninguno elegible,
  lo toma sin salón.
- Tomar o soltar un grupo exige su carga en Asignación, Ajustes o Re-análisis. Cancelar o regresar a borrador no
  regresa las cargas.
- **Si la carga se cierra con la selección viva.** Cerrar no revisa si hay una selección viva (sí exige que cada grupo
  activo tenga docente o justificación, HC-15). La selección sigue su curso: el reloj avisa los turnos, arma la ronda
  extra y la termina; el docente ya no puede tomar ni soltar grupos de esa carga (al tomar: «La carga está en Cerrada…») y el
  jefe tampoco asigna, pero el docente sí puede terminar o confirmar su carga. Si la carga se reabre a Ajustes, tomar
  y soltar vuelven a funcionar en los turnos que sigan.

Las transiciones de la carga están en [Estados de la carga](09-estados-de-la-carga.md).

**Qué ve cada quien.** Con una selección viva a la vista, «Oferta Académica» deja de ser la oferta y muestra el
horario de la selección: un renglón por hora de 7:00 a 21:00 con los grupos como fichas, la barra del turno, la cuenta
de horas contra su banda, «Orden de selección» en un drawer, y «Terminar mi carga». El filtro «Mis grupos de
{periodo}», «Grupos libres», «Todos los grupos» (`?grupos=`) abre una vez en «Mis grupos de …» para el docente con algún
grupo suyo en el horario y en «Todos los grupos» para los demás, la jefatura incluida; el refresco y tomar o soltar un
grupo no lo mueven. El docente de la cola ve cada ficha en uno de cuatro estados, explicados en «Significado de los
colores» arriba del horario (plegada tras su botón en celular): «Tu grupo», «Asignada» (o «Elección previa»)
sin el nombre, «Se empalma con tu …» y «Libre», y el cajón del grupo dice lo mismo; la jefatura sin renglón en la cola ve «Asignado» en lila y el nombre. Ya terminada, la última selección del departamento
en su periodo de carga sigue a la vista: de solo lectura para el docente, con «Asignar a…» y «Quitar docente» para la
jefatura. El admin sigue la selección en el monitor: quién está en turno (todos, si los turnos se enciman), avance por docente, ronda extra, sin resolver,
elección previa, «Lo carga el jefe» (aparte y fuera del avance, SEL-27, con «Devolver turno» por docente, SEL-34) y acceso a Nexus de cada docente, también de
quien carga el jefe, para invitarlo a mano. En «Turnos del día» opera un día: los turnos en una línea de tiempo,
quién está en su turno, su avance y su acceso, y las acciones sobre cada turno y las credenciales. El drawer «Orden de
selección» lista solo a quienes tienen turno: ni quien trae elección previa ni quien carga el jefe salen ahí. Este
último, en «Oferta Académica», ve en lugar de la barra del turno el aviso «Tu carga la captura la jefatura de tu
departamento» («No eliges en esta selección: tu jefe de departamento o el JPD te asignan tus grupos.»).

## Dónde está en el código

- Actions: `app/Modules/Staffing/Actions/Selection/` (`CreateSelection`, `SetSelectionLoads`, `ImportSelectionCsv`,
  `ResolveSelectionEntry`, `ScheduleSelection`, `RecomputeSelectionOrder`, `PublishSelection`,
  `InviteSelectionTeachers`, `AdvanceSelections`, `MoveSelectionTurn`, `ExtendSelectionTurn`, `SwapSelectionTurns`, `MarkSelectionEntryLoadedByHead`, `PickSelectionGroup`, `ReleaseSelectionGroup`, `FinishMyLoad`,
  `ConfirmPriorChoiceHours`, `CancelSelection`, `ResetSelectionToDraft`, y `Concerns/GuardsSelectionTurn`,
  `Concerns/LocksDraftSelections`, `Concerns/ReschedulesSelectionTurns`); `app/Modules/Faculty/Actions/SendTeacherCredentials.php` (CF-11); `app/Modules/Staffing/Actions/RecordPriorChoice.php`, `RemovePriorChoice.php`,
  `ImportPriorChoices.php`; `app/Modules/AcademicLoad/Actions/Transitions/OpenLoadForSelection.php`.
- Reglas: `app/Modules/Staffing/Rules/SelectionCsv.php`, `TeacherNameMatcher.php`, `SelectionTier.php`,
  `SelectionOrder.php`, `SelectionSlots.php`, `LoadBand.php`, `RoomEligibility.php`, `SelectionSlotMinutes.php` (SEL-08), `SelectionOrderPeersVisibility.php` (SEL-26).
- Consultas: `app/Modules/Staffing/Queries/SelectionTurnQuery.php`, `SelectionGroupsQuery.php`,
  `SelectionRoomOptionsQuery.php`, `HomeDestinationQuery.php`, `MySelectionTurnQuery.php`, `SelectionTimetableQuery.php`, `SelectionMonitorQuery.php`,
  `SelectionOrderQuery.php`, `SelectionDayQuery.php` (SEL-30), `LoadsOfDepartmentQuery.php`, `TeachingTargetQuery.php`, `PriorChoiceHoursQuery.php`.
- Enums: `app/Modules/Staffing/Enums/SelectionStatus.php`, `SelectionEntryStatus.php`, `SelectionEntrySource.php`.
- Pantallas: `app/Modules/Staffing/Livewire/pages/selection-admin/`, `offer/`; componentes
  `selection-group-drawer/` y `selection-day/` («Turnos del día»); parciales en `app/Modules/Staffing/Views/offer/selection/`.
- Policy: `app/Modules/Staffing/Policies/SelectionPolicy.php`.
- Avisos: `app/Modules/Staffing/Notifications/Selection*.php`, `PriorChoiceHoursPending.php`.
- Reloj y comandos: `routes/console.php`, `app/Modules/Staffing/Console/AdvanceSelectionsCommand.php`,
  `ImportPriorChoicesCommand.php`, `OpenLoadWithoutSelection.php`; job
  `app/Modules/Staffing/Jobs/InviteSelectionTeachersJob.php`.
- Paquetes de datos: `app/Modules/Staffing/DataOperations/SelectionDraft.php`, `PriorChoiceState.php`,
  `GroupTeacher.php`.
- Pruebas: `tests/Feature/Staffing/Selection/` (en especial `PublishSelectionTest.php`, `AdvanceSelectionsTest.php`,
  `PickSelectionGroupTest.php`, `FinishMyLoadTest.php`, `SelectionNoticesTest.php`, `PriorChoiceTest.php`,
  `ResetSelectionToDraftTest.php`, `SelectionFinishedTest.php`, `SelectionAdminPageTest.php`, `SelectionMailSwitchTest.php`, `MoveSelectionTurnTest.php`, `ExtendSelectionTurnTest.php`, `SwapSelectionTurnsTest.php`, `MarkSelectionEntryLoadedByHeadTest.php`, `SelectionDayQueryTest.php`, `SelectionDayTabTest.php`, `SelectionSlotMinutesTest.php`, `LoadedByHeadTest.php`);
  `tests/Browser/Staffing/SelectionFlowTest.php`;
  `tests/Unit/Staffing/Selection/` (`SelectionOrderTest.php`, `SelectionSlotsTest.php`, `SelectionTierTest.php`,
  `SelectionCsvTest.php`, `LoadBandTest.php`, `RoomEligibilityTest.php`).
