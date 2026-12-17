# Cupos por carrera, acuerdos entre departamentos y salones

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Una vez que existen los grupos (al aceptarse la parte de una carrera, cada grupo nace con un solo cupo, el de su carrera
dueña, por toda su capacidad; ver [Horarios y motor](10-horarios-y-motor.md)), el departamento que imparte decide **cuántos lugares tiene cada carrera** en
cada grupo y **en qué salón va cada sesión**. Lo que es de su propio departamento lo escribe directo; lo que toca a otro
departamento se vuelve un **acuerdo**: un **grupo compartido** (lugares para una carrera de otro departamento) o un
**préstamo de salón** (un salón cuyo dueño es otro departamento que el que imparte el grupo, GD-01). El otro jefe lo acepta o lo rechaza en la pantalla
**Acuerdos**. Al armar **paralelos** el jefe junta las peticiones de varias carreras en menos grupos sin pedir acuerdo,
y Nexus avisa a las carreras. El proceso deja grupos con cupos y sesiones con salón; lo que quede pendiente (un préstamo
sin aceptar, un acuerdo sin respuesta) detiene el paso a asignación docente o el cierre de la carga.

Los **préstamos de salón están apagados por omisión** (parámetro `academic_load.room_loans_enabled`, «Permitir
préstamos de salón»). Apagados, el editor no ofrece salones de otro departamento que pedirían un préstamo nuevo, pedir
uno se rechaza con «Los préstamos de salón no están disponibles por ahora.», y los préstamos que ya existen se siguen
aceptando, rechazando y cancelando. Lo que este archivo dice de pedir un préstamo aplica con el parámetro encendido.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Jefe del departamento que imparte | `jefe_departamento`: `scheduling.quota.manage`, `scheduling.room.assign`, `scheduling.session.edit`, `scheduling.parallels.arrange`, `academic_load.agreement.view`, `academic_load.agreement.request` y `academic_load.agreement.decide` | Reparte cupos, propone grupos compartidos y los retira, arma paralelos, asigna salones (lo que pide préstamos) y cancela sus solicitudes de préstamo |
| Jefe del otro departamento (el de la carrera o el dueño del salón) | `jefe_departamento` con `academic_load.agreement.decide` sobre su departamento, en la modalidad y sin campus (M12) | Acepta o rechaza, con motivo, lo que va dirigido a su departamento; puede aceptar varios a la vez |
| Jefe de proyecto docente (JPD) | `jefe_proyecto_docente`: `scheduling.quota.manage`, `scheduling.room.assign`, `scheduling.session.edit` y `academic_load.agreement.view` | Reparte y propone cupos y asigna salones desde el editor; en Acuerdos y en Paralelos solo consulta |
| Coordinador | `coordinador`: `scheduling.schedule.view`, `scheduling.group.manage`, `scheduling.session.edit` (sin `scheduling.quota.manage` ni `scheduling.room.assign`) | Ve los cupos de solo lectura; al mover o quitar sesiones de su carrera, Nexus pide o cancela préstamos a su nombre; recibe el aviso de paralelos |
| Subdirección | `subdireccion`: `academic_load.agreement.view`, `facilities.room.update` | Consulta los acuerdos; bloquea salones y les cambia el dueño en Salones |
| Directivo | `directivo`: `academic_load.agreement.view` | Consulta los acuerdos |
| Admin | Concesión implícita de todos los permisos | Todo lo anterior |
| Quien cambia parámetros | `core.setting.update` | Enciende o apaga los préstamos de salón |
| Nexus | — | Mantiene los préstamos al tamaño de las sesiones, quita salones cuando un préstamo se cae y manda los avisos |

**Cómo llega cada quien.** «Horarios» y «Acuerdos» están en el menú en Carga académica › Horarios y «Paralelos» es una
pestaña de «Bandeja del departamento» (Carga académica › Propuesta), para quien tiene el permiso de cada una y mientras
haya una carga en curso en el periodo. Con el perfil de jefe de departamento o de JPD, esas pantallas solo se ven y se
abren en las etapas en que está la carga de su departamento (MN-06): «Horarios» y «Acuerdos» con la carga en borrador,
propuesta, asignación, ajustes o re-análisis; «Bandeja del departamento» y «Paralelos» solo con la carga en borrador o
propuesta. Además, por omisión el jefe de un departamento académico está «enfocado» (MN-09, parámetro
`core.department_heads_focused`): su menú solo trae Mi espacio, «Validar catálogos» y «Validar la carga»; las demás
pantallas las abre, pero no las tiene en el menú. Así, ese jefe llega a «Acuerdos» por un aviso de la campana (los
avisos de acuerdos abren la pantalla con ese acuerdo) o por el enlace «Acuerdos» de «Cierre de la carga»; y llega a «Paralelos» desde el enlace a la Bandeja que le pone «Validar catálogos» mientras la carga está en
borrador o propuesta (CV18), o desde el aviso de una propuesta enviada, y ahí cambia a la pestaña. El salón de una sesión
también lo asigna desde el cajón del grupo en «Validar la carga» o en «Carga actual», que traen la misma sección de
salón que el editor. El coordinador, la Subdirección y el Directivo ven las entradas que su permiso les da, sin etapas ni
enfoque.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph IMP["Jefe del departamento que imparte"]
        I0(["Partes aceptadas y grupos con su carrera dueña"])
        I1["Reparte cupos entre carreras de su departamento"]
        I2["Propone lugares a una carrera de otro departamento"]
        I3["Arma los paralelos de una materia"]
        I4["Asigna salón a una sesión"]
    end
    subgraph OTRO["Jefe del otro departamento"]
        O1{"¿Acepta el grupo compartido?"}
        O2{"¿Acepta el préstamo del salón?"}
        O3(["Recibe el cambio de lugares de su carrera"])
    end
    subgraph COO["Coordinadores de las carreras"]
        K1(["Reciben el cambio de lugares de su carrera"])
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Crea el cupo de la carrera"]]
        S2[["Libera los lugares apartados"]]
        S3[["Escribe los cupos directo, sin acuerdo"]]
        C1{"¿Es de otro departamento sin préstamo aceptado que lo cubra?"}
        C2{"¿Préstamos de salón encendidos?"}
        S4[["Asigna el salón y pide el préstamo"]]
        S5[["Quita el salón de la sesión"]]
        F1(["Sesión con salón"])
        F2(["El salón no se asigna"])
    end
    I0 --> I1
    I0 --> I2
    I0 --> I3
    I0 --> I4
    I2 -.->|"avisa"| O1
    O1 -->|"sí"| S1
    O1 -->|"no"| S2
    I3 --> S3
    S3 -.->|"avisa"| K1
    S3 -.->|"avisa"| O3
    I4 --> C1
    C1 -->|"no"| F1
    C1 -->|"sí"| C2
    C2 -->|"no"| F2
    C2 -->|"sí"| S4
    S4 -.->|"avisa"| O2
    O2 -->|"sí"| F1
    O2 -->|"no"| S5
```

### Etapa 1. Cupos por carrera y grupo compartido

```mermaid
flowchart TB
    subgraph IMP["Jefe o JPD del departamento que imparte"]
        A1(["Grupo con el cupo de su carrera dueña"])
        A2["Abre «Cupos por carrera» en el cajón del grupo"]
        A3{"¿La carrera es de su departamento?"}
        A4["Cambia lugares y guarda cupos"]
        A5["Propone lugares al otro departamento"]
        A6["Retira la propuesta"]
        A7["Cambia o quita el cupo aceptado"]
        A8(["Recibe la respuesta en la campana"])
    end
    subgraph OTRO["Jefe del departamento de la carrera"]
        B1["Abre el acuerdo en Acuerdos"]
        B2{"¿Acepta?"}
        B3["Escribe el motivo y rechaza"]
    end
    subgraph SIS["Nexus (automático)"]
        C1{"¿Los cupos caben en la capacidad del grupo?"}
        C2{"¿Cabe junto a los cupos y las propuestas vivas?"}
        S1[["Guarda los cupos"]]
        S2[["Acuerdo propuesto; aparta sus lugares"]]
        S3[["Acuerdo aceptado; crea el cupo de la carrera"]]
        S4[["Acuerdo rechazado; libera los lugares"]]
        S5[["Acuerdo cancelado; libera los lugares"]]
        S6[["El acuerdo toma los lugares nuevos o se cancela"]]
    end
    A1 --> A2 --> A3
    A3 -->|"sí"| A4 --> C1
    C1 -->|"sí"| S1
    C1 -->|"no"| A4
    A3 -->|"no"| A5 --> C2
    C2 -->|"no"| A4
    C2 -->|"sí"| S2
    S2 -.->|"avisa"| B1
    B1 --> B2
    B2 -->|"sí"| S3
    B2 -->|"no"| B3 --> S4
    S3 -.->|"avisa"| A8
    S4 -.->|"avisa"| A8
    S2 --> A6 --> S5
    S3 --> A7 --> S6
```

### Etapa 2. Paralelos

```mermaid
flowchart TB
    subgraph JEFE["Jefe del departamento que imparte"]
        P1(["Partes de las carreras aceptadas"])
        P2["Abre la materia en la pestaña Paralelos"]
        P3["Ajusta completos y mixtos, o usa lo de Nexus"]
        P4["Arma los grupos"]
    end
    subgraph SIS["Nexus (automático)"]
        Q1[["Recalcula la vista previa sin guardar"]]
        Q2{"¿Carga editable, campus activo y partes aceptadas?"}
        Q3{"¿Sobra un grupo con docente o solicitud abierta?"}
        Q4{"¿Los cupos de cada grupo caben en su capacidad?"}
        Q5[["Cancela los grupos que sobran"]]
        Q6[["Reescribe cupos sin acuerdo y cancela propuestas"]]
        Q7[["Crea los grupos que faltan, sin horario"]]
    end
    subgraph AVI["Coordinadores y jefes afectados"]
        R1(["Reciben el cambio de lugares de su carrera"])
        R2(["El dueño del salón recibe el préstamo cancelado"])
    end
    P1 --> P2 --> P3 --> Q1 --> P4 --> Q2
    Q2 -->|"no"| P3
    Q2 -->|"sí"| Q3
    Q3 -->|"sí"| P3
    Q3 -->|"no"| Q4
    Q4 -->|"no"| P3
    Q4 -->|"sí"| Q5 --> Q6 --> Q7
    Q7 -.->|"avisa"| R1
    Q5 -.->|"avisa"| R2
```

### Etapa 3. Salón de una sesión y préstamo de salón

```mermaid
flowchart TB
    subgraph JEFE["Jefe o JPD del departamento del grupo"]
        R1(["Sesión colocada sin salón"])
        R2["Abre el salón en el cajón de la sesión"]
        R3["Elige un salón y lo asigna"]
        R4["Cancela la solicitud en Acuerdos"]
        R5(["Sesión con salón"])
        R6(["Recibe la respuesta en la campana"])
    end
    subgraph DUE["Jefe del departamento dueño del salón"]
        D1["Abre la solicitud en Acuerdos (una tarjeta, un chip por día)"]
        D2{"¿Acepta ese día?"}
        D3["Escribe el motivo y rechaza ese día"]
        D4(["Recibe la cancelación en la campana"])
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Sugiere salones con puntaje y estado"]]
        C1{"¿Otro grupo lo ocupa o lo tiene apartado?"}
        C2{"¿Es de otro departamento sin préstamo aceptado que lo cubra?"}
        C3{"¿Préstamos de salón encendidos?"}
        S2[["Asigna el salón y pide una solicitud con un renglón por día"]]
        C4{"¿El bloque choca con otra sesión o un bloqueo?"}
        S3[["Préstamo aceptado; la sesión ya no espera préstamo"]]
        S4[["Rechaza y quita el salón de lo cubierto"]]
        S5[["Cancela y quita el salón de lo cubierto"]]
    end
    R1 --> R2 --> S1 --> R3 --> C1
    C1 -->|"sí"| R3
    C1 -->|"no"| C2
    C2 -->|"no"| R5
    C2 -->|"sí"| C3
    C3 -->|"no"| R3
    C3 -->|"sí"| S2
    S2 -.->|"avisa"| D1
    D1 --> C4
    C4 -->|"sí"| D3
    C4 -->|"no"| D2
    D2 -->|"sí"| S3
    D2 -->|"no"| D3
    D3 --> S4
    S3 --> R5
    S3 -.->|"avisa"| R6
    S4 -.->|"avisa"| R6
    S2 --> R4 --> S5
    S5 -.->|"avisa"| D4
```

**Una solicitud, decisión por día (D9).** Al asignar un salón de otro departamento a un grupo, Nexus pide una sola solicitud
(`request_id`) con un renglón por día; el dueño recibe un aviso y ve en Acuerdos una tarjeta por grupo y salón con un chip por
día. Acepta o rechaza cada día, o usa «Aceptar todos los días»; un día bloqueado por otra sesión (HC-02) o por un bloqueo del
salón (HC-11) queda por decidir con su motivo y no detiene los demás. Cancelar la solicitud cancela sus días por decidir y
avisa por cada renglón cancelado.

## Estados

Un acuerdo entre departamentos (`interdepartmental_agreements`) es de uno de dos tipos (`AgreementKind`):
`shared_group` («Grupo compartido»: lugares de una carrera de otro departamento en un grupo) o `room_loan` («Préstamo de
salón»: un salón, un día y unas horas para un grupo). `from` es el departamento que lo pide (el que imparte o el que
necesita el salón) y `to` el que lo decide (el de la carrera o el dueño del salón). Los dos tipos comparten los estados
de `AgreementStatus`. Ningún acuerdo se borra.

```mermaid
stateDiagram-v2
    [*] --> proposed : Quien imparte propone un cupo, o Nexus pide un préstamo al asignar un salón ajeno
    proposed --> accepted : El jefe del departamento que decide lo acepta
    proposed --> rejected : El jefe del departamento que decide lo rechaza con motivo
    proposed --> cancelled : Quien pidió lo retira o cancela, o Nexus lo suelta
    accepted --> cancelled : Quien imparte quita el cupo, o Nexus suelta el préstamo o cancela el grupo
    rejected --> [*]
    cancelled --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `proposed` | «Pendiente». En Acuerdos, «Por decidir» para quien lo decide y «Enviado» para los demás; en el cajón del grupo, «Propuesto · aparta N lugares» | Vivo. Un grupo compartido propuesto aparta sus lugares del grupo (HC-07). Un préstamo propuesto aparta el salón a esa hora para ese grupo (nadie más lo puede pedir ni asignar) y la sesión tiene el choque duro HC-10 «préstamo pendiente». |
| `accepted` | «Aceptado» | Vivo. En un grupo compartido ya existe el cupo de la carrera; si quien imparte cambia sus lugares, el acuerdo toma la cifra nueva sin cambiar quién ni cuándo lo decidió. En un préstamo, las sesiones que cubre ya no tienen HC-10. |
| `rejected` | «Rechazado», con el motivo | Final. No aparta nada. En un préstamo, el salón se quitó de las sesiones que cubría. |
| `cancelled` | «Cancelado» | Final. No aparta nada. Guarda quién y cuándo lo canceló; la decisión anterior, si la hubo, se conserva. |

Quién mueve cada transición, por tipo:

- **Grupo compartido.** Nace con «Proponer a <departamento>» en el cajón del grupo. Lo aceptan o rechazan en Acuerdos.
  Pasa de `proposed` a `cancelled` al retirarlo (cajón del grupo o «Cancelar solicitud» en Acuerdos), al armar paralelos
  sobre su grupo o al cancelarse el grupo. Pasa de `accepted` a `cancelled` cuando quien imparte quita el cupo de esa
  carrera al guardar cupos, cuando la carrera sale del grupo al armar paralelos o cuando se cancela el grupo.
- **Préstamo de salón.** Nace solo, cuando una sesión queda en un salón de otro departamento sin un préstamo aceptado que
  la cubra. Lo aceptan o rechazan en Acuerdos. Pasa de `proposed` a `cancelled` con «Cancelar solicitud» o cuando Nexus
  lo suelta porque la sesión cambió. Un aceptado solo se cancela solo: cuando ya ninguna sesión del grupo lo usa, cuando
  el salón dejó de necesitar préstamo o cuando se cancela el grupo.

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Jefe o JPD del departamento que imparte | Horarios (`/scheduling/editor`) › cajón del grupo › «Cupos por carrera» | Cambia los lugares de la dueña y de carreras de su departamento, agrega o quita una de su departamento y pulsa «Guardar cupos» (`SetGroupQuotas`) | `GroupPolicy::manageQuotas` (`scheduling.quota.manage` en la modalidad, el campus y el departamento del grupo). Grupo sin cancelar y carga del departamento en `draft`, `proposed`, `staffing`, `adjusting` o `reanalysis`. La dueña no se quita. Cada cupo de 1 a 999. Una carrera nueva debe ser del mismo departamento, activa y ofrecida en el campus; una de otro departamento sin cupo da «Propón primero el cupo a <departamento>.». HC-07 solo si el total sube: cupos más lo que apartan las propuestas vivas. Las propuestas no se tocan | Crea, cambia o borra `group_quotas`. Si quita a una carrera de otro departamento con acuerdo aceptado, cancela ese acuerdo; si le cambia los lugares, el acuerdo toma la cifra nueva (`ChangeAgreementSeats`, bitácora `seats_changed`). Bitácora `quotas_updated` en el grupo; sin cambios no escribe | A nadie |
| 2 | Jefe o JPD del departamento que imparte | Mismo cajón › «Agregar carrera» con una carrera de otro departamento › «Proponer a <departamento>» | `ProposeGroupQuota`, que llama a `ProposeSharedGroup` | `scheduling.quota.manage`. Grupo editable (como en 1). Carrera activa y ofrecida en el campus del grupo y de otro departamento. Sin otro acuerdo vivo de esa carrera en el grupo. HC-07: los cupos **guardados** más lo apartado por las demás propuestas más los lugares nuevos caben en la capacidad (si no: «el grupo ya tiene X de Y lugares repartidos o apartados; caben Z»). Como la dueña nace con toda la capacidad, antes hay que bajar su cupo y guardarlo (paso 1) | Acuerdo `shared_group` en `proposed`, de la modalidad del grupo y sin campus, dirigido al departamento de la carrera; aparta sus lugares. Bitácora `proposed` | Campana a los titulares de `academic_load.agreement.decide` del departamento de la carrera, en la modalidad: «<Departamento> propone un grupo compartido» |
| 3 | Jefe o JPD del departamento que imparte | Mismo cajón › quitar el renglón «Propuesto» (pide confirmar) o «Cambiar lugares (se propone de nuevo)» | `WithdrawGroupQuotaProposal` (cancela con `CancelAgreement`); «Cambiar lugares» retira y vuelve a proponer en una transacción | `scheduling.quota.manage`. Grupo editable. El acuerdo sigue `proposed` (si ya se decidió: «ya no se puede retirar la propuesta») | Acuerdo `cancelled` con quién y cuándo; libera los lugares. Al cambiar lugares nace otro acuerdo `proposed` | Retirar: a nadie. Cambiar: campana al jefe que decide, por la propuesta nueva |
| 4 | Jefe del departamento que imparte | Acuerdos (`/scheduling/agreements`) › acuerdo enviado › «Cancelar solicitud» | Un grupo compartido: `WithdrawGroupQuotaProposal`. Un préstamo: `CancelRoomLoan` (paso 13) | `InterdepartmentalAgreementPolicy::cancel`: `academic_load.agreement.request` sobre la modalidad, el departamento que pidió y el campus del lugar (el del grupo o el del salón). Solo un acuerdo `proposed` | Como en 3 (grupo compartido) o en 13 (préstamo) | Como en 3 o en 13 |
| 5 | Quien ve acuerdos | Carga académica › Horarios › «Acuerdos» (`/scheduling/agreements`) | Consulta la bandeja (`AgreementsInboxQuery`) | `academic_load.agreement.view` sobre el departamento que pide o el que decide, en la modalidad de la página (`?modalidad=`). Campus como filtro (`?campus=`). `?acuerdo=` abre uno; `?tipo=` y `?buscar=` filtran | Nada. Lista «Por decidir» (propuestos que el usuario decide), «Enviados» (los demás propuestos) y «Decididos». En un préstamo muestra la semana del salón y, si el bloque choca con otra sesión o un bloqueo, por qué no se puede aceptar | — |
| 6 | Jefe del departamento de la carrera | Acuerdos › grupo compartido «Por decidir» › «Aceptar» (o varios elegidos, hasta 50) | `AcceptSharedGroup`, que llama a `AcceptAgreement` | `InterdepartmentalAgreementPolicy::decide` (`academic_load.agreement.decide` sobre la modalidad y el departamento de la carrera). Grupo editable. Acuerdo `proposed`. El departamento de la carrera sigue siendo el suyo. La carrera no tiene cupo en el grupo. HC-07 como red de seguridad. Varios: cada uno por separado, en orden de antigüedad; uno que falla no deshace los demás y se dice por qué | Acuerdo `accepted` con quién y cuándo; crea el cupo de la carrera (no dueña) con los lugares acordados. Bitácora `accepted` en el acuerdo y `quotas_updated` en el grupo. Si falla, el acuerdo queda `proposed` | Campana a los titulares de `academic_load.agreement.request` del departamento que propuso, en la modalidad y el campus del grupo: «<Departamento> aceptó tu grupo compartido» |
| 7 | Jefe del departamento de la carrera | Acuerdos › grupo compartido › «Rechazar…» › motivo › «Confirmar rechazo» | `RejectSharedGroup`, que llama a `RejectAgreement` | `decide`. Motivo obligatorio, hasta 1000 caracteres. Acuerdo `proposed` | Acuerdo `rejected` con motivo, quién y cuándo; libera los lugares. La carrera vuelve a poder proponerse | Campana a quien propuso: «<Departamento> rechazó tu grupo compartido», con el motivo |
| 8 | Jefe del departamento que imparte | Bandeja del departamento › pestaña «Paralelos» (`/scheduling/parallels`) › materia › matriz de completos y mixtos; «Usar lo de Nexus» vuelve a la sugerencia | Vista previa (`ParallelDraft`), sin escribir | Ven la pestaña quienes tienen `academic_load.proposal_review.view` (jefe, JPD, Subdirección y Directivo); solo arma quien tiene `scheduling.parallels.arrange` | Nada | — |
| 9 | Jefe del departamento que imparte | Mismo cajón › «Armar grupos» (pide confirmar) | `ArmParallelGroups` | `ParallelsPolicy::arrange` (modalidad y departamento, sin campus) y `GroupPolicy::cancel` sobre cada grupo que sobra. La materia es del departamento. Carga del departamento en `proposed`, `staffing`, `adjusting` o `reanalysis`. Campus activo. Cada carrera con su parte aceptada con la materia en ese campus, activa y ofrecida (HC-13). De 1 a 60 grupos, cada uno con al menos una carrera y cupos de 1 a 999. No sobra un grupo con docente ni con solicitud de cambio abierta. HC-07 por grupo | Se queda en cada grupo del arreglo el suelto de más avance (con docente, luego con más horario). Cancela los grupos que sobran (`CancelGroup`: pierden sesiones y acuerdos vivos). Reescribe los cupos de los que se quedan, directo y **sin acuerdo**, también de carreras de otros departamentos; cancela sus propuestas vivas y los aceptados de carreras que salen, y el aceptado de una carrera que sigue toma sus lugares nuevos. Crea los grupos que faltan, sueltos y sin horario. Bitácora `parallels_arranged` en cada grupo y en la materia, `created` y `cancelled` | Campana «<Departamento> armó los paralelos de <materia> en <campus>», por cada carrera cuyos lugares cambiaron, a sus coordinadores en la modalidad y, si la carrera es de otro departamento, a su jefe; campana al dueño del salón por cada préstamo que se canceló |
| 10 | Jefe o JPD del departamento del grupo | Horarios › cajón de la sesión › sección del salón | Consulta las sugerencias (`RoomSuggestionQuery`) | Ve quien ve el grupo; asigna quien tiene `GroupPolicy::assignRoom` (`scheduling.room.assign`) con el grupo editable; si no, solo lectura con el motivo | Nada. Ofrece los salones activos del campus del grupo, ordenados por puntaje (SC-03), con motivo y estado: ocupado (no se elige), apartado por el préstamo de otro grupo (no se elige), bloqueado, no cabe, tipo equivocado, pide préstamo o cubierto. Con los préstamos apagados no ofrece los de otro departamento que pedirían uno nuevo. Trae los 8 mejores (el cajón muestra 3 y los demás con «Ver N más»); el resto se encuentra buscando por clave o nombre | — |
| 11 | Jefe o JPD del departamento del grupo | Mismo cajón › elige un salón › «Asignar salón» o «Asignar y pedir préstamo» | `AssignSessionRoom`, que llama a `SyncSessionLoans` | `scheduling.room.assign`. Grupo sin cancelar y carga en `draft`, `proposed`, `staffing`, `adjusting` o `reanalysis`. Salón activo del campus del grupo. Ningún préstamo vivo de otro grupo aparta el salón a esa hora (tampoco para el departamento dueño). Otro grupo en el salón a esa hora (HC-02) detiene con el mensaje del validador. HC-05, HC-06 y HC-11 se guardan y quedan marcados. Salón de otro departamento (distinto del que imparte el grupo, GD-01: un salón de Sistemas es propio de un grupo que imparte Sistemas aunque la materia sea de otro departamento y no pide préstamo) sin préstamo aceptado que lo cubra: pide préstamo; con el parámetro apagado se rechaza | La sesión toma el salón. Deja los préstamos del salón anterior y del nuevo al tamaño de las sesiones del grupo: cancela los que sobran y pide uno `room_loan` `proposed` por cada hueco que no cubren los aceptados, dirigido al dueño. Bitácora `session_room_assigned` en el grupo; recalcula choques | Campana al jefe del departamento dueño por cada préstamo pedido («<Departamento> te pide <salón>») y por cada préstamo cancelado («canceló el préstamo…»), salvo uno propuesto que se reemplaza por otro pegado o encimado en la misma corrida |
| 12 | Jefe o JPD del departamento del grupo | Mismo cajón › «Quitar salón» | `AssignSessionRoom` con salón vacío | Como en 11 | La sesión queda sin salón; cancela los préstamos de ese salón que ya no toca ninguna sesión del grupo | Campana al dueño por cada préstamo cancelado |
| 13 | Jefe del departamento que pidió el préstamo | Acuerdos › préstamo enviado › «Cancelar solicitud» (pide confirmar) | `CancelRoomLoan` (cancela con `CancelAgreement` y quita el salón con `ClearLoanRoom`) | `InterdepartmentalAgreementPolicy::cancel` (`academic_load.agreement.request` sobre la modalidad, el campus del salón y el departamento que pidió). Solo `proposed`: un aceptado no se cancela aquí | Acuerdo `cancelled`. Quita el salón de las sesiones del grupo en ese salón que se cruzan con el día y las horas del préstamo y cancela los demás préstamos vivos del grupo en ese salón y día que ya no toca ninguna sesión. Bitácora `room_removed_by_cancelled_loan` en el grupo | Campana al jefe del departamento dueño: «<Departamento> canceló el préstamo de <salón> del <día y horas>» |
| 14 | Jefe del departamento dueño del salón | Acuerdos › préstamo «Por decidir» › «Aceptar» (o varios, hasta 50) | `AcceptRoomLoan`, que llama a `AcceptAgreement` | `decide` (`academic_load.agreement.decide` sobre la modalidad y el departamento dueño). Acuerdo `proposed`. El salón sigue siendo de su departamento (si cambió de dueño: «El salón ya no es de tu departamento.»; ver abajo). El bloque pedido no choca con la sesión activa de otro grupo en ese salón (HC-02) ni con un bloqueo del salón del periodo o de todos (HC-11); la pantalla deshabilita «Aceptar» y dice qué lo ocupa | Acuerdo `accepted` con quién y cuándo. Bitácora `accepted`. Recalcula los choques del grupo (HC-10) | Campana a los titulares de `academic_load.agreement.request` del departamento que pidió, en la modalidad y el campus del salón: «<Departamento> aceptó tu préstamo» |
| 15 | Jefe del departamento dueño del salón | Acuerdos › préstamo › «Rechazar…» › motivo › «Confirmar rechazo» | `RejectRoomLoan`, que llama a `RejectAgreement` y a `ClearLoanRoom` | `decide`. Motivo obligatorio, hasta 1000 caracteres. Acuerdo `proposed`. El salón sigue siendo de su departamento (si cambió de dueño: «El salón ya no es de tu departamento.»; ver abajo) | Acuerdo `rejected` con motivo. Quita el salón de las sesiones que cubría y cancela los demás préstamos del grupo en ese salón y día que ya no toca ninguna sesión. Bitácora `room_removed_by_rejected_loan` en el grupo | Campana a quien pidió: «<Departamento> rechazó tu préstamo», con el motivo y, si quitó el salón de alguna sesión, «La sesión se quedó sin salón.» |
| 16 | Admin o Subdirección | Administración › Catálogos › «Salones» (`/facilities/rooms`) › «Bloqueos» | `AddRoomBlock` y `RemoveRoomBlock` | `RoomPolicy::update` (`facilities.room.update` en el campus del salón). Motivo obligatorio. Día y horas dentro de la jornada de los salones; fin después del inicio. Periodo existente, o ninguno para todos los periodos | Crea o quita (borrado lógico) un bloqueo. Las sesiones en ese salón y horas quedan con HC-11; un préstamo que se empalma ya no se puede aceptar. Bitácora; recalcula choques | A nadie |
| 17 | Admin o Subdirección | Salones › elegir varios › asignar dueño o «Sin dueño» | `AssignRoomOwner` (cada salón con `UpdateRoom`) | `RoomPolicy::update` en el campus de cada salón; todo o nada | Cambia `department_id` del salón. Los acuerdos de préstamo que ya existen no cambian (ver «Préstamo propuesto de un salón que cambió de dueño», abajo). Bitácora por salón; recalcula choques | A nadie |
| 18 | Jefe de departamento | Validación de catálogos › reclamar o soltar un salón sin dueño | `ClaimRoomForDepartment` y `ReleaseRoomFromDepartment` (CV16) | Sigue en [Validación de catálogos](06-validacion-de-catalogos.md) | El salón queda del departamento, o sin dueño | — |
| 19 | Quien cambia parámetros | Administración › Configuración › «Parámetros» (`/configuracion/parametros`) › «Acuerdos entre departamentos» | Guarda `academic_load.room_loans_enabled` | `core.setting.update` | Enciende o apaga los préstamos de salón (apagado por omisión) | A nadie |

Otros caminos llegan a la misma asignación de salón (`AssignSessionRoom`) con sus propias pantallas: «Cambiar salón» del
[Re-análisis](17-reanalisis.md); tomar o soltar un grupo y «Asignar a…» en la
[Orden de selección](13-orden-de-seleccion.md) (solo con salones del departamento); el cajón del grupo en «Carga actual»
y en «Validar la carga», que traen la misma sección de salón; la carga de la proyección (`ImportLoadProjection`), y la
operación `scheduling.group_room` de los paquetes de datos. Aplicar una
[solicitud de cambio](14-solicitudes-de-cambio.md) no pasa por ahí: reescribe las sesiones con `ReplaceGroupSessions`,
que también deja los préstamos al tamaño de las sesiones.

**Préstamo propuesto de un salón que cambió de dueño.** Cambiar el dueño de un salón (paso 17, reclamarlo o soltarlo
en la validación de catálogos, o el editor del mapa) no toca sus préstamos ni avisa. Un préstamo que seguía `proposed` queda
dirigido al dueño anterior: él lo sigue viendo en «Por decidir» con «Aceptar» y «Rechazar…» activos, pero los dos fallan
con «El salón ya no es de tu departamento.»; el dueño nuevo no lo ve. Para el cierre, al dueño anterior le cuenta como un
acuerdo que espera su respuesta y le veta cerrar su carga; a quien lo pidió, su sesión sigue con el choque duro HC-10
«préstamo pendiente» (veta pasar a asignación docente y cerrar) mientras el salón sea de otro departamento, y desaparece
si el salón quedó sin dueño o es ahora del suyo. Quien lo pidió siempre puede cancelarlo con «Cancelar solicitud»
(paso 13), también con los préstamos apagados. Nexus lo suelta solo si se cancela el grupo o si la sesión de ese salón y día cambia: lo
cancela si el salón ya no necesita préstamo, o lo cancela y pide otro al dueño actual si cambian las horas que hay que
pedir. Los
préstamos vienen apagados de fábrica, así que esto solo pasa con préstamos pedidos con el parámetro encendido.

## Reglas que aplican

- `HC-02` — un salón no tiene dos sesiones empalmadas: asignar un salón ocupado no se guarda; aceptar un préstamo cuyo bloque choca con la sesión de otro grupo no se permite.
- `HC-05` — el grupo cabe en el salón: si no, el salón se asigna y la sesión queda marcada; la sugerencia lo resta.
- `HC-06` — la práctica de una materia con laboratorio va en laboratorio, taller o sala de cómputo: se asigna y queda marcada.
- `HC-07` — cupos más lugares apartados por propuestas vivas no pasan la capacidad: lo revisan proponer, guardar cupos (solo si el total sube), aceptar (red de seguridad) y armar paralelos, con el grupo bloqueado. Armar paralelos respeta el estado de HC-07 y el sobrecupo permitido, como guardar cupos (RC-01); con la suma sin subir, la base no rechaza.
- `HC-10` — un salón con dueño solo lo usa otro departamento con un préstamo aceptado que cubra el día y las horas; varios aceptados contiguos cubren juntos; uno propuesto da «préstamo pendiente». «Otro departamento» es cualquiera distinto del que imparte el grupo (GD-01, enmienda de la tarea 1.120); la misma regla (`RoomOwnership`) la usan el validador, los préstamos, las sugerencias de salón, el motor y los salones de la selección (SEL-01).
- `GD-01` — el departamento que imparte el grupo lo fija la coordinación (ver [Horarios y motor](10-horarios-y-motor.md)); cambiarlo exige que el grupo no tenga sesiones con salón ni acuerdo de grupo compartido vivo, y los paralelos los arma el departamento de la materia solo con los grupos que él imparte (supuesto por confirmar).
- `HC-11` — un salón no se usa en un bloqueo vigente: se asigna y queda marcado; un préstamo que choca con un bloqueo no se acepta.
- `HC-13` — al armar paralelos cada carrera debe estar activa y ofrecida en el campus.
- `HC-15` — los choques duros que dejan estos pasos (HC-10 pendiente, HC-05, HC-06, HC-07, HC-11) cuentan para cerrar; sigue en [Validación, cierre y aprobación](15-validacion-cierre-y-aprobacion.md).
- `SC-03` — la sugerencia de salón suma el salón por defecto de la materia en el campus.
- `M12` — el jefe decide los acuerdos de toda la modalidad de su departamento, de cualquier campus; los avisos de decidir van sin campus.
- `MS25` — un grupo con un grupo compartido propuesto o aceptado no cambia de campus.
- `M15` — un grupo no cambia a un campus que no ofrece alguna de las carreras con cupo en él.

## Lo que hace solo el sistema

- **Los préstamos siguen a las sesiones** (`SyncSessionLoans`). Después de asignar, cambiar o quitar el salón de una
  sesión, moverla o cambiarle las horas (`UpdateGroupSession`), quitarla (`RemoveGroupSession`) o reemplazar las
  sesiones de un grupo (`ReplaceGroupSessions`), Nexus revisa los préstamos vivos del grupo en ese salón y día, a nombre
  de quien hizo el cambio. Un aceptado se conserva mientras alguna sesión siga dentro de sus horas. La parte de cada
  sesión que no cubren los aceptados se pide aparte; un propuesto que coincide exacto se queda y los demás se cancelan
  antes de pedir. Si el salón no tiene dueño o es del mismo departamento, cancela todo lo vivo. Si el préstamo de otro
  grupo ya aparta el salón a esa hora, al asignar se detiene y al mover la sesión se queda con su salón y HC-10 «sin
  préstamo».
- **Con los préstamos apagados**, mover o alargar una sesión cuyo hueco nuevo pediría un préstamo le quita el salón
  (bitácora `room_dropped_no_loans`) y el cajón de la sesión lo dice: «Quitamos el salón <salón>: Los préstamos de salón
  no están disponibles por ahora.». Los aceptados que siguen cubriendo se conservan.
- **Al rechazar o cancelar un préstamo** (`ClearLoanRoom`), el salón se quita de las sesiones del grupo que cubría y se
  cancelan los demás préstamos vivos del grupo en ese salón y día que ya no toca ninguna sesión. No se pide nada a nombre
  de quien rechaza.
- **Cancelar un grupo** (`CancelGroup`, también al armar paralelos) cancela sus acuerdos vivos de los dos tipos.
- **Cambiar de campus un grupo** (`MoveGroupToCampus`) se rechaza si tiene un grupo compartido vivo (MS25) o un cupo de
  una carrera que el campus nuevo no ofrece (M15).
- **Avisos.** Salen en cola, después del commit, y solo van a la campana (canal `database`, sin correo):
  «Acuerdo por decidir» al pedir o proponer (`NotifyDeciderOnAgreementRequested`), la respuesta al aceptar o rechazar
  (`NotifyRequesterOnAgreementDecided`), la cancelación de un préstamo al dueño (`NotifyOwnerOnLoanCancelled`, no si se
  canceló para pedir en ese momento otro que lo reemplaza) y el cambio de lugares al armar paralelos
  (`NotifyCareersOnParallelGroupsArranged`). Retirar o cancelar un grupo compartido no avisa. Los eventos de cupos
  (`GroupQuotasChanged`) y de lugares de un acuerdo aceptado (`AgreementSeatsChanged`) no tienen quien los escuche.
- **Recálculo de choques.** Asignar salón, aceptar un préstamo, quitar un salón por un préstamo caído, cancelar o crear
  grupos, cambiar un salón y poner o quitar un bloqueo encolan el recálculo del tablero de choques
  (`QueueConflictRecompute`).
- **Guardas de la carga.** Pasar a asignación docente se veta con choques duros, entre ellos HC-10 «préstamo pendiente»
  (ver [Estados de la carga](09-estados-de-la-carga.md)). Cerrar la carga se veta mientras el departamento tenga grupos
  compartidos que propuso sin respuesta o acuerdos que esperan su respuesta (`AgreementsAnswered`; ver
  [Validación, cierre y aprobación](15-validacion-cierre-y-aprobacion.md)).

## Dónde está en el código

- Acuerdos (sin grupos): `app/Modules/AcademicLoad/Actions/Agreements/` (`ProposeSharedGroup`, `RequestRoomLoan`,
  `AcceptAgreement`, `RejectAgreement`, `CancelAgreement`, `ChangeAgreementSeats`), `Models/InterdepartmentalAgreement.php`,
  `Enums/AgreementKind.php`, `Enums/AgreementStatus.php`, `Rules/AgreementRules.php`, `Rules/AgreementSettings.php`,
  `Queries/RoomLoansQuery.php`, `Policies/InterdepartmentalAgreementPolicy.php`,
  `Rules/Constraints/AgreementsAnswered.php`.
- Cómo se reparten las Actions: AcademicLoad no ve grupos, así que sus Actions solo escriben el acuerdo. Scheduling, que
  sí ve grupos, cupos y sesiones, las envuelve y hace en la misma transacción lo que toca al grupo:
  `app/Modules/Scheduling/Actions/Quotas/` (`ProposeGroupQuota`, `SetGroupQuotas`, `AcceptSharedGroup`,
  `WithdrawGroupQuotaProposal`), `Actions/Agreements/` (`AcceptRoomLoan`, `RejectRoomLoan`, `CancelRoomLoan`,
  `ClearLoanRoom`, `RejectSharedGroup` y los `Notify…`), `Actions/Sessions/AssignSessionRoom.php`,
  `Actions/Sessions/SyncSessionLoans.php`, `Actions/Parallels/` (`ArmParallelGroups`, `NotifyParallelGroupsArranged`).
- Reglas: `app/Modules/Scheduling/Rules/QuotaRules.php`, `Rules/LoadEditability.php`, `Rules/RoomLoanFree.php`,
  `Rules/RoomOwnership.php` (GD-01/HC-10), `Rules/Constraints/` (`RoomOverlap`, `RoomCapacity`, `LabRoom`, `QuotasWithinCapacity`, `RoomLoan`, `RoomBlocked`).
- Pantallas: `app/Modules/Scheduling/Livewire/pages/agreements/`, `Views/agreements/`,
  `Livewire/components/group-quotas/`, `Livewire/components/session-room/`, `Livewire/pages/parallels/`,
  `Views/parallels/`; `app/Modules/Facilities/Livewire/pages/rooms/` (bloqueos y dueño).
- Lecturas: `app/Modules/Scheduling/Queries/AgreementsInboxQuery.php`, `GroupQuotasQuery.php`,
  `RoomSuggestionQuery.php`, `ParallelsQuery.php`.
- Permisos y avisos: `app/Modules/Scheduling/Policies/GroupPolicy.php`, `Policies/ParallelsPolicy.php`,
  `SchedulingServiceProvider.php` (concesiones y oyentes), `Listeners/Notify…`, `Notifications/`;
  `app/Modules/AcademicLoad/AcademicLoadServiceProvider.php`.
- Salones: `app/Modules/Facilities/Actions/` (`AddRoomBlock`, `RemoveRoomBlock`, `AssignRoomOwner`,
  `ClaimRoomForDepartment`, `ReleaseRoomFromDepartment`), `Policies/RoomPolicy.php`.
- Pruebas: `tests/Feature/Scheduling/` (`ProposeGroupQuotaTest`, `SetGroupQuotasTest`, `AcceptSharedGroupTest`,
  `AcceptRoomLoanTest`, `RejectRoomLoanTest`, `CancelRoomLoanTest`, `SessionLoanSyncTest`, `AssignSessionRoomTest`,
  `AgreementsPageTest`, `AgreementNotificationsTest`, `GroupQuotasComponentTest`, `ArmParallelGroupsTest`,
  `ParallelsArrangedNotificationsTest`), `tests/Feature/AcademicLoad/` (`ProposeSharedGroupTest`,
  `RequestRoomLoanTest`, `AcceptAgreementTest`, `RejectAgreementTest`, `CancelAgreementTest`,
  `InterdepartmentalAgreementPolicyTest`), `tests/Feature/Facilities/RoomBlockActionsTest.php`.
