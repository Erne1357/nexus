# Personas, puestos y permisos

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Lo que una persona puede hacer en Nexus sale de sus **nombramientos**: una persona en un **puesto** (Administración,
Subdirección Académica, Directivo, Jefe de departamento, Jefe de proyecto docente, Coordinador de carrera, Personal de
área, Docente, Alumno) con su alcance (unidad del organigrama, carrera, modalidad, campus) y sus fechas. El admin da
de alta al personal y lo nombra o le termina el nombramiento en «Personas y puestos» o en el **Organigrama**, que
también mantiene; la jefa de Comunicación y Difusión nombra a su personal de área (solo a quien está adscrito a su unidad) y le da permisos por pestaña; el puesto de docente lo da Faculty
y el de alumno la migración del SII. Qué permite cada puesto lo decide el admin en «Puestos y permisos» con **roles**
(paquetes de permisos) y **permisos sueltos**, a partir de lo que el código concede de fábrica. Lo que queda listo es
quién actúa con qué perfil y sobre qué alcance, que leen todos los demás procesos. Cómo entra la persona está en
[Acceso y cuenta](01-acceso-y-cuenta.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Admin | puesto `admin`, con ese perfil activo; `core.assignment.view`, `.appoint`, `.end`; `core.user.create`, `core.user.update`; `core.org_unit.view`, `.create`, `.update`, `.move`, `.deactivate`; `core.authz.view`, `.manage`; `core.staff_photo.manage` (todos candados de CF-03 salvo la foto) | Da de alta al personal, nombra y termina, mantiene el organigrama, arma roles y permisos por puesto, sube fotos |
| Directivo | `core.assignment.view`, `core.org_unit.view` y `core.activity.view` (excepción de fábrica de CF-03) | Consulta «Personas y puestos», la ficha de cada persona y el Organigrama (en el menú, Administración › Institución), sin acciones; también la Bitácora |
| Jefa de Comunicación y Difusión | `jefe_departamento` sobre la unidad `COMUNICACION`; `core.unit_staff.appoint` y `core.staff_photo.manage` | Nombra y termina al personal de área de su unidad (solo el adscrito a ella, CO-13) y le da o quita permisos por pestaña (CO-14); sube y quita fotos del personal. Lo ve en el área «Comunicación y Difusión» del menú («Personal», «Fotos del personal», «Avisos y atajos»): el enfoque del jefe en validar (MN-09) no le aplica porque su unidad no es un departamento académico; como todo jefe de departamento, no ve Recursos humanos ni Servicios escolares (MN-08) |
| Personal de área de Comunicación y Difusión | `personal` sobre `COMUNICACION`; `core.staff_photo.manage` | Sube y quita fotos del personal |
| Faculty (jefes y admin en Docentes) | permisos `faculty.*`; las jefaturas en la ficha del docente piden `core.assignment.appoint` y `.end` | El puesto `docente` sigue al registro del docente; el admin nombra jefaturas desde la ficha del docente |
| Operador del servidor | comando `core:provision-staff` | Corrige nombres y pone fotos desde un CSV |
| Nexus (automático) | migración del SII, colas, triggers de la base | Crea al personal, nombra titulares del organigrama, da el puesto de alumno, procesa lotes de fotos, recalcula permisos |

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A1(["Da de alta a la persona o ya existe su cuenta"])
        A2["Elige «Nombrar» en su ficha o en el Organigrama"]
        A3["Elige puesto, alcance y fechas"]
        A4["Elige «Terminar…» con el último día"]
        A5["Da roles y permisos sueltos a cada puesto"]
        A6["Mantiene las unidades del Organigrama"]
        A7["Corrige la unidad de adscripción del personal"]
    end
    subgraph COM["Jefa de Comunicación y Difusión"]
        C1["Nombra o termina al personal de área, o le cambia las pestañas"]
        C2["Sube o quita fotos del personal"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["La migración del SII crea al personal y nombra titulares"]]
        S2[["Faculty da el puesto docente al docente activo"]]
        S3{"¿Alcance y fechas cumplen las reglas del puesto?"}
        S4(["Error junto al campo, sin escribir"])
        S5[["Guarda el nombramiento y deja bitácora"]]
        S6{"¿Lo permiten las reglas de terminar?"}
        S7[["Termina o quita el nombramiento y deja bitácora"]]
        S8[["Calcula los permisos del perfil activo en cada petición"]]
        S9[["Normaliza la foto y la deja como vigente"]]
        S10{"¿Está adscrita a la unidad y las pestañas las puede dar quien reparte?"}
        S11[["Guarda la adscripción o el límite de pestañas y deja bitácora"]]
        S12[["imports:fill-staff-units agrega adscripciones desde el SII"]]
    end
    subgraph PER["Persona nombrada"]
        P1(["Actúa con su puesto desde su siguiente petición"])
    end
    A1 --> A2
    A2 --> A3
    A3 --> S3
    C1 --> S10
    S10 -->|"no"| S4
    S10 -->|"sí"| S3
    A7 --> S11
    S12 --> S11
    S1 --> S3
    S3 -->|"no"| S4
    S3 -->|"sí"| S5
    S2 --> S5
    A4 --> S6
    C1 --> S6
    S6 -->|"no"| S4
    S6 -->|"sí"| S7
    S5 --> S8
    S7 --> S8
    S11 --> S8
    A5 --> S8
    A6 --> S8
    S8 --> P1
    C2 --> S9
```

### Nombrar a una persona

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A1(["«Nombrar» en la ficha de la persona"])
        A2["Elige el puesto"]
        A3["Elige modalidad, una o varias carreras y campus opcional"]
        A4["Elige unidad, o modalidad y departamento, según el puesto"]
        A5["Elige desde y, si quiere, hasta"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Es coordinador de carrera?"}
        S2{"¿La persona está activa?"}
        S3{"¿Modalidad, campus, unidad, carrera y fechas sirven al puesto?"}
        S4{"¿Ya tiene ese nombramiento en fechas que se cruzan?"}
        S5{"¿Es un puesto exclusivo ya ocupado en esas fechas?"}
        S6(["Error junto al campo, sin escribir"])
        S7(["Dice quién ocupa el puesto y desde cuándo"])
        S8[["Guarda el nombramiento, uno por carrera si es coordinador"]]
        S9(["Vigente o programado según su fecha de inicio"])
    end
    A1 --> A2
    A2 --> S1
    S1 -->|"sí"| A3
    S1 -->|"no"| A4
    A3 --> A5
    A4 --> A5
    A5 --> S2
    S2 -->|"no"| S6
    S2 -->|"sí"| S3
    S3 -->|"no"| S6
    S3 -->|"sí"| S4
    S4 -->|"sí"| S6
    S4 -->|"no"| S5
    S5 -->|"sí"| S7
    S5 -->|"no"| S8
    S8 --> S9
```

### Terminar un nombramiento

```mermaid
flowchart TB
    subgraph ADM["Admin, o la jefa de Comunicación para su personal de área"]
        A1(["«Terminar…» en la tarjeta del nombramiento"])
        A2["Confirma o cambia el último día propuesto"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Es de docente o de alumno?"}
        S2(["Solo lectura, se maneja en Docentes o con el SII"])
        S3{"¿Ya termina ese día o antes?"}
        S4(["Sin cambios"])
        S5{"¿Empezó antes de hoy y el último día es anterior al inicio?"}
        S6(["Error, el fin no puede ser anterior al inicio"])
        S7{"¿Deja algún día sin admin vigente?"}
        S8(["Error, nombra antes a otra persona"])
        S9{"¿Empieza después del último día?"}
        S10[["Lo quita y deja bitácora"]]
        S11[["Pone el último día y deja bitácora"]]
    end
    A1 --> S1
    S1 -->|"sí"| S2
    S1 -->|"no"| A2
    A2 --> S3
    S3 -->|"sí"| S4
    S3 -->|"no"| S5
    S5 -->|"sí"| S6
    S5 -->|"no"| S7
    S7 -->|"sí"| S8
    S7 -->|"no"| S9
    S9 -->|"sí"| S10
    S9 -->|"no"| S11
```

### Organigrama

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A1(["Elige una unidad en el Organigrama"])
        A2["«Nueva unidad» o «Agregar hija»"]
        A3["«Renombrar» su nombre, clave o tipo"]
        A4["«Mover» a otra madre"]
        A5["«Desactivar»"]
        A6["«Activar»"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Tipo permitido, madre activa no académica y clave libre?"}
        S2{"¿Es departamento académico, clave fija o tipo que deja sin lugar nombramientos?"}
        S3{"¿Es la Dirección, la Subdirección Académica o un departamento académico?"}
        S4{"¿La madre nueva está activa, no es académica y no forma un ciclo?"}
        S5{"¿Raíz, Subdirección Académica, departamento académico, hijas activas o nombramientos?"}
        S6{"¿Su madre está activa?"}
        S7(["Error con el motivo, sin escribir"])
        S8[["Guarda el cambio, deja bitácora y redibuja el diagrama"]]
    end
    A1 --> A2
    A1 --> A3
    A1 --> A4
    A1 --> A5
    A1 --> A6
    A2 --> S1
    S1 -->|"no"| S7
    S1 -->|"sí"| S8
    A3 --> S2
    S2 -->|"sí"| S7
    S2 -->|"no"| S8
    A4 --> S3
    S3 -->|"sí"| S7
    S3 -->|"no"| S4
    S4 -->|"no"| S7
    S4 -->|"sí"| S8
    A5 --> S5
    S5 -->|"sí"| S7
    S5 -->|"no"| S8
    A6 --> S6
    S6 -->|"no"| S7
    S6 -->|"sí"| S8
```

### Puestos y permisos

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A1(["Abre «Puestos y permisos»"])
        A2["Elige un puesto en la pestaña Puestos"]
        A3["Agrega un rol o permisos sueltos"]
        A4["Quita un rol o un permiso suelto"]
        A5["«Restablecer puesto»"]
        A6["Crea o edita un rol en la pestaña Roles"]
        A7["«Restablecer» o «Aplicar» lo nuevo de fábrica"]
        A8["Desactiva un rol"]
        A9["Borra un rol"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Es el puesto Administración?"}
        S2(["Solo lectura, tiene todo menos sus excepciones"])
        S3{"¿Algún permiso es candado o amplía el alcance del puesto?"}
        S4(["Deshabilitado o rechazado con el motivo"])
        S10{"¿Algún permiso es candado o no se puede dar a sus puestos?"}
        S5{"¿Cambia los permisos de un rol de fábrica que sigue al código?"}
        S6[["Deja de seguir al código y guarda su línea base"]]
        S11{"¿Lo que trae se puede dar a los puestos que tienen el rol?"}
        S7{"¿Es un rol de fábrica?"}
        S12{"¿Es de fábrica o algún puesto lo tiene?"}
        S8[["Guarda el cambio y deja bitácora"]]
        S9[["Cada usuario lo tiene desde su siguiente petición"]]
    end
    A1 --> A2
    A2 --> S1
    S1 -->|"sí"| S2
    S1 -->|"no"| A3
    S1 -->|"no"| A4
    S1 -->|"no"| A5
    A3 --> S3
    S3 -->|"sí"| S4
    S3 -->|"no"| S8
    A4 --> S8
    A5 --> S8
    A1 --> A6
    A6 --> S10
    S10 -->|"sí"| S4
    S10 -->|"no"| S5
    S5 -->|"sí"| S6
    S5 -->|"no"| S8
    S6 --> S8
    A1 --> A7
    A7 --> S11
    S11 -->|"no"| S4
    S11 -->|"sí"| S8
    A1 --> A8
    A8 --> S7
    S7 -->|"sí"| S4
    S7 -->|"no"| S8
    A1 --> A9
    A9 --> S12
    S12 -->|"sí"| S4
    S12 -->|"no"| S8
    S8 --> S9
```

## Estados

Un nombramiento no guarda su estado: `Core\Enums\AssignmentStatus` lo calcula con sus fechas (`valid_from` y
`valid_to`, los dos días completos) contra el día de hoy.

```mermaid
stateDiagram-v2
    [*] --> programado : Se nombra con inicio posterior a hoy
    [*] --> vigente : Se nombra con inicio hoy o antes
    programado --> vigente : Llega su fecha de inicio (se calcula con la fecha)
    programado --> [*] : Se termina con un último día anterior a su inicio y se quita
    vigente --> [*] : Empezaba hoy y se termina con un último día anterior, así que se quita
    vigente --> terminado : Pasa su último día, puesto al nombrarlo o con «Terminar…»
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `programado` | «Programado» | Empieza después de hoy. Ya cuenta para los puestos exclusivos, para AZ-S12 y para la baja de la cuenta («por empezar»). |
| `vigente` | «Vigente» | Hoy está entre su inicio y su fin (o no tiene fin). Da el puesto a la persona. Terminado con hoy como último día, sigue vigente hasta la medianoche. |
| `terminado` | «Terminado» | Su último día ya pasó. Queda en el historial de la ficha y en la bitácora. |

Un nombramiento que se **quita** (porque todavía no empezaba o empezaba hoy) se borra de `role_assignments`; queda
solo en la bitácora, con lo que tenía.

## Paso a paso

**Alta del personal**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | «Personas y puestos» › «Dar de alta» (`/personas`, `core.people`) | `CreateStaffUser` | `core.user.create`. Usuario único, nombre de hasta 160 caracteres, correo institucional opcional y libre | Cuenta activa y sin acceso; lleva a su ficha para nombrarla. Detalle en [Acceso y cuenta](01-acceso-y-cuenta.md) | Con correo, la invitación de acceso |
| 2 | Nexus (migración del SII) | Paso `staff` | `SyncStaffMember` | Cada RFC de la plantilla del SII y cada docente activo | Crea la cuenta si falta (sin acceso ni puesto) y le pone el tipo de personal: `D` docente, `A` administrativo; otro valor la deja sin tipo. Un tipo nulo no borra el que ya tiene | — |
| 3 | Admin | Ficha de la persona › «Acciones» › «Editar datos» | `UpdateUserProfile` | `core.user.update`; no la cuenta de un alumno. El usuario no se edita | Nombre y correo; bitácora con lo de antes y lo de después | El correo anterior, si cambió el correo |
| 4 | Admin o directivo | «Personas y puestos», pestañas «Personas» y «Nombramientos» | — (`PeopleQuery`, `AppointmentsQuery`) | `core.assignment.view`; el directivo solo lee | «Personas»: búsqueda por usuario o nombre y filtros por puesto, estado de la cuenta, acceso y tipo de personal; sin búsqueda ni puesto elegido no salen quienes solo son alumnos. «Nombramientos»: un renglón por nombramiento (sin los de docente ni alumno), con filtros por persona, puesto, modalidad, campus y vigencia | — |

**Nombrar**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 5 | Admin | Ficha de la persona › «Nombrar» (`/personas/{user}`, `core.people.show`) | `AppointRole` | `core.assignment.appoint`. Se ofrecen todos los puestos menos `docente` y `alumno`. Persona activa. Lo que pide cada puesto: Subdirección, sobre la unidad Subdirección Académica; Directivo, sobre la Dirección o una subdirección no académica; Jefe de departamento, sobre un departamento (académico o no), una división o una oficina; Personal de área, igual sin el departamento académico; Jefe de proyecto docente, modalidad y departamento académico. Modalidad activa; campus opcional, activo y solo si la modalidad usa salones; unidad activa; fin no anterior al inicio. La misma persona no repite puesto y alcance en fechas que se cruzan. Jefe de departamento, Subdirección y Directivo tienen un solo titular por unidad en cada fecha | Nombramiento nuevo; bitácora sobre la persona («Nombró a … como …»); `users.authz_version` sube y la persona actúa con el puesto en su siguiente petición | Nadie (el evento `RoleAppointed` no tiene quien lo escuche) |
| 6 | Admin | Ficha › «Nombrar» con «Coordinador de carrera» | `AppointCareerCoordinator` (un `AppointRole` por carrera) | Modalidad y al menos una carrera (casillas, «Todas las de la modalidad en el campus», «Todas las de la modalidad», por departamento); campus opcional. Con campus, cada carrera se ofrece en él; sin campus, en algún campus activo. Si una carrera no sirve, no se nombra ninguna | Un nombramiento por carrera, en una sola transacción; terminar uno no toca los otros | Nadie |
| 7 | Admin | Organigrama › panel de la unidad › «Nombrar» (`/organigrama`, `core.org-chart`) | `AppointRole` | Las de la fila 5, con la unidad fija y la persona por buscar; solo los puestos que van sobre esa unidad | Igual que la fila 5 | Nadie |
| 8 | Admin | Ficha del docente › «Nombrar jefatura» | `SyncTeacherAccess` (si no tiene usuario) y `AppointRole` | `core.assignment.appoint`; docente activo; jefe de departamento o jefe de proyecto docente. Ver [Captura docente](07-captura-docente.md) | Igual que la fila 5 | Nadie |
| 9 | Jefa de Comunicación y Difusión | «Personal» (`/comunicacion/personal`, `communication.staff`) › «Nombrar» | `AppointRole` (con `permission_limit` = las pestañas elegidas) | `core.unit_staff.appoint` sobre su unidad. Siempre el puesto `personal` sobre `COMUNICACION`; la persona se busca entre el personal **adscrito a su unidad** o a una de sus oficinas, sin alumnos (CO-02, CO-13); el id de alguien no adscrito no existe (404). Pide al menos una pestaña, y solo las que el puesto «Personal de área» concede hoy y ella tiene sobre la unidad (CO-14, `UnitTabRules`) | Igual que la fila 5, con `role_assignments.permission_limit` = las claves de permiso de las pestañas | Nadie |
| 9 bis | Jefa de Comunicación y Difusión; admin en la ficha de la persona | «Personal» › «Editar pestañas» (cajón con casillas); en la ficha, el nombramiento | `SetAssignmentPermissions` | `core.unit_staff.appoint` sobre la unidad (la jefa) o `core.assignment.appoint` (admin). Solo pestañas de `unitTabs()` que el puesto concede y quien reparte tiene; nunca «Personal» (`core.unit_staff.appoint`) ni un candado del admin (CF-03); si no puede, sale deshabilitado con su motivo y una petición armada a mano se rechaza (CO-14) | `permission_limit` del nombramiento; el permiso efectivo es lo que concede el puesto ∩ la unidad ∩ el límite, que solo resta (CO-15, supuesto por confirmar); `authz_version` sube y vale desde la siguiente petición; bitácora sobre la persona con las pestañas | Nadie |
| 9 ter | Admin; Nexus (consola) | Ficha de la persona › «Unidad de adscripción» (agregar a una unidad activa, quitar); `php artisan imports:fill-staff-units [--dry-run]` | `AddStaffUnitMembership`, `RemoveStaffUnitMembership`; `FillStaffUnitMemberships` | `core.assignment.appoint` (el directivo la ve de solo lectura; la jefa no la cambia); un alumno no se adscribe. La consola lee `sii_archivo.docentes.clave_area` y el organigrama curado (`unidad_nexus`; las áreas 120300 a 120303 van a `COMUNICACION`) y solo agrega las que faltan, sin reactivar ni tocar las existentes (CO-13) | `staff_unit_memberships` (origen `sii` o `manual`); quitar la desactiva y no termina los nombramientos que ya tenga; bitácora sobre la persona | Nadie |
| 10 | Nexus (migración del SII) | Paso `nombramientos`, archivo `titulares.csv` (`unidad`, `nombre`, `desde`) | `AppointRole` (y `SyncStaffMember`, `SyncTeacherAccess`) | El nombre debe dar exactamente una persona del personal del SII; unidad conocida y activa. Si el puesto ya lo ocupa otra persona, avisa y no nombra | Dirección y subdirecciones no académicas: `directivo`; `SUB-ACADEMICA`: `subdireccion`; cualquier otra unidad: `jefe_departamento` | — |
| 11 | Nexus (Faculty) | Alta, reactivación o adscripción de un docente | `SyncTeacherAccess` | Docente activo | Nombramiento `docente` sin alcance. Ver [Captura docente](07-captura-docente.md) | — |
| 12 | Nexus (migración del SII) | Cuentas de alumnos | `SyncStudentAccounts` | Alumno migrado | Nombramiento `alumno` sin alcance, si no lo tiene | — |

**Terminar**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 13 | Admin | Ficha de la persona › tarjeta del nombramiento › «Terminar…» | `EndRoleAssignment` | `core.assignment.end`. El de docente y el de alumno no se terminan aquí. Propone el primer último día posible (hoy, salvo un puesto de Administración cuyo relevo empieza después). Nunca alarga. Uno que empezó antes de hoy no termina antes de su inicio. Uno de Administración no se termina si algún día, desde el siguiente, quedaría sin admin vigente (AZ-S12) | Ya empezado: `valid_to` = último día. Empieza hoy o después y el último día es anterior a su inicio: se quita (se borra). Bitácora sobre la persona con el nombramiento. Si el admin termina su propio puesto de Administración y con eso ya no puede ver la pantalla, vuelve a Inicio | Nadie (el evento `RoleAssignmentEnded` no tiene quien lo escuche) |
| 14 | Admin | Organigrama › panel de la unidad › «Terminar…» | `EndRoleAssignment` | Las de la fila 13 | Igual que la fila 13 | Nadie |
| 15 | Admin | Ficha del docente › «Terminar» una jefatura | `EndRoleAssignment` | Las de la fila 13 | Igual que la fila 13 | Nadie |
| 16 | Jefa de Comunicación y Difusión | «Personal» › «Terminar…» | `EndRoleAssignment` | `core.unit_staff.appoint`; solo nombramientos de personal de área de su unidad | Igual que la fila 13 | Nadie |
| 17 | Admin | Ficha › «Dar de baja» la cuenta | `DeactivateUser` | Ver [Acceso y cuenta](01-acceso-y-cuenta.md). La vista previa dice qué puestos exclusivos quedan «sin titular desde mañana» y si es docente | Termina hoy todos sus nombramientos menos `docente` y `alumno` | Nadie |
| 18 | Nexus (Faculty) | Baja de un docente | `SyncTeacherAccess` | — | Termina ayer sus jefaturas de departamento académico y de proyecto docente; no toca otras | — |

**Organigrama** (`/organigrama`, `core.org-chart`; el directivo lo ve sin acciones)

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 19 | Admin | «Nueva unidad» o panel › «Agregar hija» | `CreateOrgUnit` | `core.org_unit.create`. No una Dirección ni un departamento académico (esos se dan de alta en Administración › Departamentos); madre activa que no sea departamento académico; clave libre | Unidad nueva al final de sus hermanas; bitácora | — |
| 20 | Admin | Panel › «Renombrar» | `UpdateOrgUnit` | `core.org_unit.update`. No un departamento académico; las claves `DIRECCION` y `SUB-ACADEMICA` no cambian; la Dirección y la Subdirección Académica no cambian de tipo; un tipo nuevo no puede dejar sin lugar a sus nombramientos; clave libre | Nombre, clave o tipo; bitácora con lo de antes y lo de después | — |
| 21 | Admin | Panel › «Mover» | `MoveOrgUnit` | `core.org_unit.move`. No la Dirección, no un departamento académico, no la Subdirección Académica; madre activa, no departamento académico, ni la unidad ni una de sus descendientes | Cuelga la unidad (con sus hijas) de la madre nueva, al final; bitácora con las claves de la madre vieja y la nueva | — |
| 22 | Admin | Panel › «Desactivar» | `SetOrgUnitActive` | `core.org_unit.deactivate`. No la Dirección, no la Subdirección Académica, no un departamento académico; sin hijas activas y sin nombramientos vigentes o por empezar sobre ella; todos los motivos salen juntos | `is_active` falso; bitácora | — |
| 23 | Admin | Panel › «Activar» | `SetOrgUnitActive` | `core.org_unit.deactivate`; su madre activa | `is_active` verdadero; bitácora | — |
| 24 | Quien administra los departamentos (Academic) | Administración › Departamentos | `CreateDepartment`, `UpdateDepartment` | Las de Academic | Triggers de la base crean su unidad `departamento_academico` con la misma llave, bajo la Subdirección Académica activa (si no la hay, bajo la raíz), y le copian cada cambio de clave, nombre, estado o borrado; la unidad no se edita ni se borra por su lado | — |

**Puestos y permisos** (`/configuracion/puestos-y-permisos`, `core.permissions`; pestañas Puestos, Roles y «¿Quién puede…?»)

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 25 | Admin | Puestos › «Agregar rol» | `AssignPermissionSet` | `core.authz.manage`. Administración no se edita. Cada permiso del rol: no candado (salvo la excepción de fábrica del puesto) y sin ampliar el alcance del puesto (CF-04); lo de fábrica del puesto siempre vale. Un rol desactivado se puede dar, pero no aporta | El puesto tiene el rol; bitácora sobre el rol con los roles y sueltos del puesto antes y después. Vale desde la siguiente acción de cada usuario | — |
| 26 | Admin | Puestos › «Quitar» un rol (con confirmación) | `UnassignPermissionSet` | `core.authz.manage`; también el rol de fábrica | El puesto deja de recibir lo de ese rol | — |
| 27 | Admin | Puestos › «Agregar permisos sueltos» | `GrantPositionPermissions` | Las reglas de la fila 25, para cada permiso; si uno no se puede, no se da ninguno | Permisos sueltos del puesto; una entrada de bitácora por permiso | — |
| 28 | Admin | «¿Quién puede…?» › dar el permiso a un puesto | `GrantPositionPermission` | Las de la fila 25 | Un permiso suelto | — |
| 29 | Admin | Puestos › «Quitar» un permiso suelto | `RevokePositionPermission` | `core.authz.manage`; también uno cuya clave ya no declara ningún módulo | Lo que dan sus roles no cambia | — |
| 30 | Admin | Puestos › «Restablecer puesto» | `RestoreFactoryPosition` | `core.authz.manage`; si el puesto ya no tenía su rol de fábrica, se revisa como al darlo | El puesto queda solo con su rol de fábrica y sin permisos sueltos | — |
| 31 | Admin | Roles › «Nuevo rol» | `CreatePermissionSet` | `core.authz.manage`. Nombre recortado, de hasta 80 caracteres, único sin importar mayúsculas; descripción de hasta 240; al menos un permiso; ninguno candado | Rol propio, activo, sin dárselo a ningún puesto | — |
| 32 | Admin | Roles › «Editar» | `UpdatePermissionSet` | Lo que agrega debe poderse dar a cada puesto que ya lo tiene. Una clave que ya ningún módulo declara se descarta | Si cambia los permisos de un rol de fábrica que sigue al código, deja de seguirlo y guarda como línea base lo que el código concede hoy. Cambiar solo el nombre o la descripción no lo deja de seguir | — |
| 33 | Admin | Roles › «Restablecer» (rol de fábrica) | `RestoreFactoryPermissionSet` | Solo roles de fábrica; lo que vuelve a traer debe poderse dar a los otros puestos que lo tienen | Vuelve a seguir al código; nombre y descripción no cambian | — |
| 34 | Admin | Roles › «Aplicar» (rol de fábrica editado) | `ApplyFactoryUpdates` | Lo nuevo debe poderse dar a los otros puestos que lo tienen | Agrega lo que el código concede y no estaba en su línea base ni en su lista; nueva línea base | — |
| 35 | Admin | Roles › «Activar» o «Desactivar» | `SetPermissionSetActive` | Un rol de fábrica no se desactiva | Desactivado deja de aportar en todos sus puestos, pero sigue asignado (se ve tachado) | — |
| 36 | Admin | Roles › «Borrar» | `DeletePermissionSet` | No de fábrica; ningún puesto lo tiene | Borrado lógico; su nombre se puede volver a usar | — |

**Fotos del personal**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 37 | Admin o Comunicación y Difusión | «Fotos del personal» (`/comunicacion/fotos-personal`, `communication.staff-photos`) › «Acciones» › subir | `SetStaffPhoto` | `core.staff_photo.manage`. No a la cuenta de un alumno. jpg, jpeg, png o webp de hasta 10 MB | Recorte 3:4 de 600×800, miniatura de 150×200 y el original, en el disco privado; las anteriores no se borran; `photo_path` y `photo_updated_at`; bitácora «Cambió la foto» | — |
| 38 | Admin o Comunicación y Difusión | «Fotos del personal» › «Quitar foto» | `RemoveStaffPhoto` | Con foto | `photo_path` y `photo_updated_at` nulos; los archivos se quedan; bitácora «Quitó la foto» | — |
| 39 | Admin o Comunicación y Difusión | «Fotos del personal» › «Subir ZIP» | `StorePhotoBatch`, y en la cola `ProcessPhotoBatch` | ZIP de hasta 19 MB con archivos `<usuario>.<ext>`; la cuenta debe estar activa | Aplica cada archivo con `SetStaffPhoto` y deja un reporte por archivo; la pantalla se actualiza cada 2 segundos; el ZIP se borra al terminar | — |
| 40 | Operador del servidor | `core:provision-staff` | `UpdateUserProfile`, `SetStaffPhoto` | CSV del servidor; ver [Acceso y cuenta](01-acceso-y-cuenta.md) | Nombre y foto, si cambiaron | — |

La foto se ve solo con una URL firmada de 2 horas (`/personal/{user}/foto/{version}`, `core.staff-photo`) que arma
una pantalla que ya decidió que quien mira puede verla. La foto del alumno es de otro flujo:
[Credencial del alumno](18-credencial-del-alumno.md).

## Reglas que aplican

- `AZ-S7` — un solo jefe de departamento, una sola Subdirección y un solo directivo por unidad en cada fecha; lo garantiza también la base.
- `AZ-S10`, `AZ-03`, `AZ-S15`, `CO-01` — sobre qué unidades se nombra cada puesto.
- `AZ-S11` — «Personas y puestos» nombra y termina todos los puestos menos docente y alumno; las jefaturas también desde la ficha del docente y el Organigrama.
- `AZ-S12` — ningún día sin admin vigente: el último nombramiento de Administración no se termina.
- `AZ-S13` — reglas del Organigrama y de terminar (nunca alarga; el que no ha empezado se quita).
- `AZ-S16`, `AZ-02` — cada permiso declara a qué unidades aplica; una unidad aporta a su subárbol.
- `AZ-S17`, `MS19` — coordinador y jefe de proyecto docente por modalidad con campus opcional; un nombramiento por carrera.
- `AZ-S18` — titulares del organigrama desde `titulares.csv` en la migración del SII.
- `AZ-S19` — la baja del docente termina sus jefaturas académicas.
- `CF-01`, `CF-02`, `CF-03`, `CF-04`, `CF-S1`, `CF-S2` — roles y permisos sueltos por puesto, valores de fábrica y su restauración, candados, alcance y reglas del rol.
- `CF-05`, `CF-S3`, `CF-S4` — alta y baja de cuentas del personal; la cuenta de un alumno es de solo lectura.
- `CO-02`, `CO-03`, `CO-04`, `CO-S5` — personal de área de Comunicación y fotos del personal.
- `CO-13`, `CO-14`, `CO-15` — adscripción del personal a unidades (`staff_unit_memberships`), pestañas por nombramiento (`role_assignments.permission_limit`) y cómo se aplican (el límite solo resta; supuesto por confirmar).
- `MN-08`, `MN-09` — el menú del jefe de departamento: sin Recursos humanos ni Servicios escolares y, si es jefe de un departamento académico y está enfocado, solo Mi espacio y lo que valida; la jefa de Comunicación y Difusión conserva su área.

## Lo que hace solo el sistema

- **Permisos en cada petición:** `Actor` arma el perfil activo con los nombramientos vigentes (el trigger `role_assignments_touch_user` sube `users.authz_version` en cada alta, cambio o baja de un nombramiento) y `GrantTable` lee lo concedido a cada puesto; triggers sobre las tablas de roles suben una versión, así que un cambio vale en la siguiente petición sin volver a entrar. Una pestaña pintada con otro perfil recibe 419 y ofrece recargar.
- **Base de datos:** exclusiones que impiden dos titulares del mismo puesto exclusivo en la misma fecha; trigger `org_units_no_cycle` contra ciclos en el árbol; triggers que mantienen la unidad de cada departamento académico igual a su departamento.
- **Colas:** `ProcessPhotoBatch` (un intento) para los lotes de fotos; `ProvisionTeacherUsersJob` y los pasos de la migración del SII para cuentas y nombramientos.
- **Eventos sin escucha hoy:** `RoleAppointed`, `RoleAssignmentEnded`, `OrgUnitCreated`, `OrgUnitUpdated`, `OrgUnitMoved` y `OrgUnitDeactivating` (este último permite vetar una desactivación) salen, pero ningún módulo los atiende.

## Dónde está en el código

- Actions: `app/Modules/Core/Actions/` — `CreateStaffUser`, `SyncStaffMember`, `UpdateUserProfile`, `AppointRole`, `AppointCareerCoordinator`, `EndRoleAssignment`, `SetAssignmentPermissions`, `AddStaffUnitMembership`, `RemoveStaffUnitMembership`, `CreateOrgUnit`, `UpdateOrgUnit`, `MoveOrgUnit`, `SetOrgUnitActive`, `CreatePermissionSet`, `UpdatePermissionSet`, `DeletePermissionSet`, `SetPermissionSetActive`, `AssignPermissionSet`, `UnassignPermissionSet`, `GrantPositionPermission`, `GrantPositionPermissions`, `RevokePositionPermission`, `RestoreFactoryPosition`, `RestoreFactoryPermissionSet`, `ApplyFactoryUpdates`, `SetStaffPhoto`, `RemoveStaffPhoto`.
- Reglas: `app/Modules/Core/Rules/RoleAssignmentRules.php`, `OrgUnitRules.php`, `PermissionSetRules.php`; `UnitTabRules.php`; `app/Modules/Core/Authorization/` (`Actor`, `GrantTable`, `PermissionGrantRules`, `OrgTree`, `UnitTab`, `UnitTabs`); `FillStaffUnitMemberships` en `app/Modules/Imports/Actions/` y su comando `imports:fill-staff-units`.
- Enums: `app/Modules/Core/Enums/Role.php`, `AssignmentStatus.php`, `AssignmentEnding.php`, `OrgUnitKind.php`, `StaffType.php`, `CorePermission.php`.
- Pantallas: `app/Modules/Core/Livewire/pages/people`, `person`, `org-chart`, `permissions`; `components/org-unit-panel`; `Livewire/Concerns/AppointsRoles.php`; `app/Modules/Communication/Livewire/pages/staff`, `staff-photos`; `app/Modules/Faculty/Livewire/pages/teacher` (jefaturas).
- Policies: `app/Modules/Core/Policies/RoleAssignmentPolicy.php`, `OrgUnitPolicy.php`, `PermissionSetPolicy.php`, `UserPolicy.php` (`managePhotos`).
- Concesiones de fábrica: `grants()`, `adminOnly()` y `factoryLockExceptions()` de cada `*ServiceProvider` (de Core: `app/Modules/Core/CoreServiceProvider.php`); roles de fábrica sembrados en `app/Modules/Core/Database/Migrations/2026_11_15_000102_seed_factory_permission_sets.php`.
- Migración del SII: `app/Modules/Imports/Sii/Steps/StaffStep.php`, `AppointmentsStep.php`.
- Fotos: `app/Modules/Core/Support/StaffPhotos.php`, `PhotoNormalizer.php`, `StaffPhotoUrl.php`; `app/Modules/Core/Http/Controllers/StaffPhoto.php`; `app/Modules/Communication/Jobs/ProcessPhotoBatch.php`.
- Pruebas: `tests/Feature/Core/` — `AppointRoleTest`, `AppointCareerCoordinatorTest`, `EndRoleAssignmentTest`, `RoleAssignmentRulesTest`, `PersonPageTest`, `PeoplePageTest`, `CreateOrgUnitTest`, `UpdateOrgUnitTest`, `MoveOrgUnitTest`, `SetOrgUnitActiveTest`, `OrgChartPageTest`, `PermissionSetActionsTest`, `PositionPermissionActionsTest`, `GrantPositionPermissionsTest`, `PermissionsPageTest`, `PermissionGrantRulesTest`, `PersonalRoleTest`, `AssignmentPermissionLimitTest`, `StaffPhotoTest`, `SyncStaffMemberTest`.
