# Credencial del alumno: solicitud, fotos y verificación del QR

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

El alumno ve su credencial digital en «Mis datos», pestaña «Credencial»: el frente con su foto y sus datos y el reverso
con un código QR que cambia cada 30 segundos. Desde ahí pide la reposición de su credencial física, la foto o las dos.
El Departamento de Comunicación y Difusión atiende esas solicitudes en su bandeja (cita, sube la foto, marca lista,
entrega o rechaza) y el alumno recibe un aviso en cada paso. Comunicación también sube las fotos de los alumnos y del
personal, una por una o en lote (ZIP). Quien escanea el QR abre una página pública que dice si la credencial está
vigente y, si lo está, muestra la foto y los datos del alumno.

Cómo se crea la cuenta del alumno y cómo entra la primera vez está en [Acceso y cuenta](01-acceso-y-cuenta.md); cómo se
nombra al personal de Comunicación, en [Personas, puestos y permisos](02-personas-puestos-y-permisos.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Alumno (`alumno`) | `students.my_record.view` y `students.credential_request.create` (personales, sobre lo suyo) | Ve su credencial y su QR, pide la reposición o la foto y cancela su solicitud mientras está «Solicitada». |
| Jefa de Comunicación y Difusión (`jefe_departamento` sobre la unidad `COMUNICACION`) | `students.credential_request.manage`, `students.photo.manage`, `core.staff_photo.manage`, `core.unit_staff.appoint` (solo valen sobre esa unidad) | Atiende la bandeja, fija los plazos, sube fotos de alumnos y del personal, y nombra a su personal de área. |
| Personal de área de Comunicación (`personal` sobre `COMUNICACION`) | `students.credential_request.manage`, `students.photo.manage`, `core.staff_photo.manage` | Lo que la jefa le dio por pestaña (CO-14): «Fotos de alumnos», «Fotos del personal», «Solicitudes de credencial» con sus «Plazos»; sin pestañas no ve la pantalla. No nombra personal. |
| Admin | Concesión implícita, salvo `students.my_record.view` y `students.credential_request.create` (no es alumno) | Todo lo de Comunicación. |
| Personal que consulta alumnos (Subdirección, directivo, jefes académicos, coordinadores) | `students.student.view` (con su alcance de modalidad, campus, unidad y carrera) | Ve la pestaña «Credencial» de la ficha del alumno, sin QR, y su historial de solicitudes. |
| Quien escanea el QR | Ninguno, sin sesión | Abre la página de verificación. |
| Nexus (automático) | — | Procesa los lotes de fotos, marca las solicitudes con foto nueva, manda los avisos y arma el código del QR. |

### Qué ve cada uno por omisión

- **Alumno:** «Mis datos» en el área «Mi espacio» del menú y, en su «Resumen», la caja «Tu credencial» con «Ver
  credencial». No tiene otra pantalla de este flujo.
- **Comunicación y Difusión:** el área «Comunicación y Difusión» del menú con «Fotos del personal», «Fotos de alumnos» y
  «Solicitudes de credencial» (y «Personal», solo la jefa); las tres primeras también como atajos de Inicio. El enfoque
  del jefe de departamento (MN-09) no le aplica a la jefa, porque su departamento no es académico; solo pierde las áreas
  de Recursos humanos y Servicios escolares del menú (MN-08), que este flujo no usa.
- **Personal que consulta alumnos:** llega a la ficha por «Alumnos» (área «Servicios escolares»). Ningún jefe de
  departamento ve esa área en el menú (MN-08); abre la ficha por su enlace.
- El interruptor «Mostrar la carga académica» no toca este flujo: sus pantallas y la página de verificación no son de
  la carga académica.

## Diagrama

### Diagrama general: la solicitud

```mermaid
flowchart TB
    subgraph ALU["Alumno"]
        A1(["Abre «Mis datos», pestaña «Credencial»"])
        A2["Ve su credencial, su solicitud abierta y su historial"]
        A3["Abre «Solicitar» y marca reposición, foto o ambas"]
        A4{"¿Marcó la reposición?"}
        A5["Elige el motivo y contesta las dos preguntas del SIISAE"]
        A6["Ve el motivo por el que no puede pedir"]
        A7["Cancela mientras sigue «Solicitada»"]
        A8(["Recibe su credencial o su foto nueva"])
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Vigente, sin abierta del tipo, plazo cumplido y datos correctos?"}
        S2[["Crea la solicitud «Solicitada»"]]
        S3{"¿Pidió foto y no se ha subido?"}
        S4[["Queda «Entregada»"]]
    end
    subgraph COM["Comunicación y Difusión"]
        C1["Ve la solicitud en su bandeja"]
        C2["Cita o reprograma con fecha, hora y lugar"]
        C3["Sube la foto del alumno"]
        C4{"¿Incluye reposición?"}
        C5["Marca lista para recoger"]
        C6["Toca «Entregar»"]
        C7["Rechaza con motivo"]
    end
    A1 --> A2 --> A3 --> A4
    A4 -->|"sí"| A5 --> S1
    A4 -->|"no"| S1
    S1 -->|"no"| A6
    S1 -->|"sí"| S2
    S2 --> A7
    S2 --> C1 --> C2 --> C4
    C4 -->|"sí"| C5 --> C6
    C4 -->|"no"| C6
    C6 --> S3
    S3 -->|"sí"| C3 --> C6
    S3 -->|"no"| S4 --> A8
    C1 --> C7
    C2 -.->|"avisa"| A2
    C5 -.->|"avisa"| A2
    S4 -.->|"avisa"| A2
    C7 -.->|"avisa"| A2
```

### Etapa: fotos de alumnos y del personal

```mermaid
flowchart TB
    subgraph COM["Comunicación y Difusión"]
        F1(["Abre «Fotos de alumnos» o «Fotos del personal»"])
        F2["Busca a la persona y abre su foto"]
        F3["Ve el formato antes de elegir, elige una imagen y compara «Actual» con «Nueva» (recorte 3:4)"]
        F4["Quita la foto de alguien del personal"]
        F5["Sube un ZIP con un archivo por persona"]
        F6["Ve el avance y el reporte por archivo"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿jpg, png o webp, hasta 10 MB y legible?"}
        S2[["Rechaza con el motivo, una sola vez"]]
        S3[["Recorta 3:4, reduce a 600 por 800 y la guarda<br/>(sin año de ingreso: carpeta sin-anio)"]]
        S4[["Conserva la foto anterior sin borrarla"]]
        S5{"¿Es foto de alumno?"}
        S6[["Marca sus solicitudes abiertas que piden foto"]]
        S7[["Deja a la persona sin foto; el archivo se queda"]]
        S8{"¿ZIP legible, hasta 19 MB y 2000 entradas?"}
        S9[["Encola el lote"]]
        S10[["Busca a la persona de cada archivo y aplica su foto"]]
        S11[["Borra el ZIP y guarda el reporte"]]
    end
    F1 --> F2 --> F3 --> S1
    S1 -->|"no"| S2
    S1 -->|"sí"| S3 --> S4 --> S5
    S5 -->|"sí"| S6
    F2 --> F4 --> S7
    F1 --> F5 --> S8
    S8 -->|"no"| S2
    S8 -->|"sí"| S9 --> S10 --> S11 --> F6
```

### Etapa: el QR y su verificación

```mermaid
flowchart TB
    subgraph ALU["Alumno"]
        Q1(["Abre «Mis datos», pestaña «Credencial»"])
        Q2["Ve «Credencial no vigente», sin QR"]
        Q3["Voltea la credencial y muestra el QR"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Es activo o egresado?"}
        S2[["Arma un código cifrado que cambia cada 30 s"]]
        S3{"¿El código es de Nexus?"}
        S4{"¿Sigue en su ventana o la siguiente?"}
        S5{"¿El alumno existe?"}
        S6{"¿Sigue activo o egresado?"}
    end
    subgraph VER["Quien escanea, sin sesión"]
        V1["Escanea el QR y abre la página de verificación"]
        V2(["Ve «Credencial vigente» con foto y datos"])
        V3(["Ve «Este código ya venció»"])
        V4(["Ve «Código no reconocido»"])
        V5(["Ve «Credencial no vigente», sin datos"])
    end
    Q1 --> S1
    S1 -->|"no"| Q2
    S1 -->|"sí"| S2 --> Q3 --> V1 --> S3
    S3 -->|"no"| V4
    S3 -->|"sí"| S4
    S4 -->|"no"| V3
    S4 -->|"sí"| S5
    S5 -->|"no"| V4
    S5 -->|"sí"| S6
    S6 -->|"no"| V5
    S6 -->|"sí"| V2
```

## Estados

### La solicitud de credencial (`CredentialRequestStatus`)

```mermaid
stateDiagram-v2
    [*] --> solicitada : El alumno la pide
    solicitada --> citada : Comunicación cita con fecha, hora y lugar
    citada --> citada : Comunicación reprograma la cita
    citada --> lista : Comunicación la marca lista (solo con reposición)
    lista --> entregada : Comunicación entrega (con la foto subida si la pidió)
    citada --> entregada : Comunicación entrega la de solo foto (con la foto subida)
    solicitada --> rechazada : Comunicación rechaza con motivo
    citada --> rechazada : Comunicación rechaza con motivo
    lista --> rechazada : Comunicación rechaza con motivo
    solicitada --> cancelada : El alumno la cancela
    entregada --> [*]
    rechazada --> [*]
    cancelada --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `solicitada` | «Solicitada» (pestaña de la bandeja y panel «Tu solicitud») | El alumno la pidió; nadie la ha atendido. Es la única que el alumno puede cancelar. |
| `citada` | «Citada», con fecha, hora y lugar | Comunicación dio cita; se puede reprogramar. |
| `lista` | «Lista para recoger» | La credencial física está lista. Solo existe si la solicitud incluye reposición. |
| `entregada` | «Entregada» | Se cerró con éxito. Desde su fecha de entrega cuenta el plazo para pedir otra del mismo tipo. |
| `rechazada` | «Rechazada», con el motivo | Comunicación la rechazó desde cualquier estado abierto. |
| `cancelada` | «Cancelada» (en el historial del alumno; la bandeja no tiene pestaña) | El alumno la canceló mientras estaba solicitada. |

Abiertas son `solicitada`, `citada` y `lista`. Una solicitud lleva uno o los dos tipos: reposición (`wants_reposition`) y
foto (`wants_photo`). Nunca hay dos abiertas del mismo tipo para el mismo alumno: lo impiden dos índices únicos
parciales de `credential_requests`.

### El lote de fotos (`PhotoBatchStatus`)

```mermaid
stateDiagram-v2
    [*] --> en_cola : Comunicación sube el ZIP
    en_cola --> procesando : La cola toma el lote
    en_cola --> fallido : El job muere antes de empezar
    procesando --> terminado : Revisa cada archivo y deja el reporte
    procesando --> fallido : No se pudo abrir el ZIP o el proceso murió
    terminado --> [*]
    fallido --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `en_cola` | «En cola»; la pantalla se actualiza cada 2 s | El ZIP está guardado en el disco `imports` y el lote espera a la cola. |
| `procesando` | «Procesando», con el avance (cada 5 archivos) | La cola aplica los archivos uno por uno. |
| `terminado` | «Terminado», con cuántos se aplicaron y el reporte por archivo | Cada archivo quedó con su resultado: «Aplicada», «Sin persona», «Es alumno» (solo en el lote del personal), «Formato inválido», «Muy pesada», «Repetida» o «No se pudo guardar». El ZIP se borró. |
| `fallido` | «Falló», con el error | El job falló: no pudo abrir el ZIP, se cortó a medias o murió antes de empezar (la cola lo da por fallido sin reintentar, porque tiene un solo intento). El ZIP se borró. |

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Alumno | Su «Resumen» (`/resumen`, `core.summary`), caja «Tu credencial» con «Ver credencial»; o el menú «Mi espacio» › «Mis datos» | Llega a «Mis datos» | Haber entrado a Nexus (ver [01](01-acceso-y-cuenta.md)); `students.my_record.view` | Nada | — |
| 2 | Alumno | «Mis datos», pestaña «Credencial» (`/mi-espacio/mis-datos?tab=credencial`, `students.my-record`) | Lee `StudentCredentialQuery::of`, `CredentialRequestQuery::history` y `CredentialRequestRules::availability` | Solo lo suyo. Sin registro de alumno ligado a su usuario: «Todavía no encontramos tus datos escolares.» | Nada. Ve el frente (foto por `students.my-record.photo` o sus iniciales, nombre, número de control, carrera abreviada y «Estudiante» o «Egresado»), el reverso (QR si es activo o egresado; si no, «Credencial no vigente»), el panel «Tu solicitud» con cada abierta (estado, tipo, motivo, fecha, cita) y el «Historial de solicitudes» | — |
| 3 | Alumno | Panel «Tu solicitud», «Solicitar» → drawer (`x-drawer`) | `RequestCredential` | El botón solo sale con credencial vigente (activo o egresado, CO-S4) y algún tipo disponible. En el drawer, la casilla no disponible va deshabilitada con su motivo («Ya tienes una abierta.» o «Podrás pedirla desde el …»). La reposición exige motivo y las dos respuestas del SIISAE; con datos incorrectos no se puede pedir; si no ve su foto en el SIISAE, la foto se agrega sola si está disponible (CO-12). La Action bloquea al alumno y vuelve a revisar todo | Fila en `credential_requests` en `solicitada` con los tipos, el motivo y las respuestas; bitácora `credential_requested` | Nadie (CO-S3) |
| 4 | Alumno | Panel «Tu solicitud», «Cancelar solicitud» | `CancelCredentialRequest` (`CredentialRequestPolicy::cancel`) | Solo la suya y solo en `solicitada` | `cancelada`, `cancelled_at`; bitácora `credential_request_cancelled` | Nadie |
| 5 | Comunicación | «Solicitudes de credencial» (`/comunicacion/solicitudes`, `communication.credential-requests`), área «Comunicación y Difusión» del menú y atajo de Inicio | Lee `CredentialRequestQuery::tray` y `counts` | `students.credential_request.manage`. Pestañas «Solicitada», «Citada», «Lista para recoger», «Entregada», «Rechazada» con su conteo; búsqueda por número de control o nombre; de la más antigua a la más nueva; cada renglón dice la siguiente acción («Citar», «Marcar lista» o «Entregar») y su menú tiene «Ver solicitud» y «Rechazar» | Nada | — |
| 6 | Comunicación | Drawer de la solicitud, «Citar» o «Reprogramar» | `ScheduleCredentialRequest` | Fecha, hora y lugar (hasta 200 caracteres) obligatorios; la cita no puede ser anterior a este momento (CO-S9); desde `solicitada` o `citada` | `citada`, `scheduled_at`, `place`, `handled_by`; bitácora `credential_request_scheduled` o `..._rescheduled` | Alumno: «Te citaron por tu solicitud de credencial» o «Cambió la cita de tu solicitud de credencial», con fecha, hora y lugar |
| 7 | Comunicación | Drawer de la solicitud, «Subir foto» o «Cambiar foto» | `SetStudentPhoto` | Además `students.photo.manage`; la solicitud abierta; jpg, jpeg, png o webp de hasta 10 MB | Foto nueva del alumno (paso 12); sus solicitudes abiertas con foto quedan con `photo_updated_at` | Nadie |
| 8 | Comunicación | Drawer, «Marcar lista» | `MarkCredentialRequestReady` | Desde `citada` y solo si incluye reposición | `lista`, `ready_at`; bitácora `credential_request_ready` | Alumno: «Tu credencial está lista para recoger» («Pasa a recogerla con tu credencial anterior o una identificación.») |
| 9 | Comunicación | Drawer, «Entregar» | `DeliverCredentialRequest` | Desde `lista`; desde `citada` si es solo de foto. Si pidió foto, debe tener `photo_updated_at` (se subió una foto mientras estaba abierta, CO-S8); si no, «Sube la foto del alumno antes de entregar.» | `entregada`, `delivered_at`; bitácora `credential_request_delivered`; empieza el plazo para pedir otra | Alumno: «Tu solicitud de credencial se entregó» |
| 10 | Comunicación | Drawer, «Rechazar», o «Rechazar» del menú del renglón → modal (`x-modal`) | `RejectCredentialRequest` | Motivo obligatorio (hasta 500 caracteres); desde `solicitada`, `citada` o `lista` | `rechazada`, `rejected_at`, `rejection_reason`; bitácora `credential_request_rejected` | Alumno: «Rechazaron tu solicitud de credencial», con el motivo |
| 11 | Comunicación | Bandeja, «Plazos» → drawer | `UpdateSettings` (Core) | De 0 a 3650 días cada uno; 0 es sin límite | `students.credential_reposition_days` y `students.credential_photo_days` | — |
| 12 | Comunicación | «Fotos de alumnos» (`/comunicacion/fotos-alumnos`, `communication.student-photos`): tabla con foto, búsqueda, filtros «Sin foto / Con foto» y «Vigentes»; «Acciones» → drawer | `SetStudentPhoto` | `students.photo.manage`; la pantalla dice el formato antes de elegir el archivo («JPG, PNG o WebP, hasta 10 MB»; el nombre del archivo no importa), el navegador filtra por tipo y avisa del peso, la vista previa muestra «Actual» y «Nueva» lado a lado en marcos 3:4 y un error del servidor sale una sola vez (CO-06); la imagen pasa `PhotoNormalizer` (tipo real jpg, png o webp, hasta 10 MB, hasta 8000 px por lado y 25 millones de píxeles) | Guarda `<AAAA>/<número de control>.jpg` (600×800, recorte 3:4); un número de control sin año de ingreso legible guarda `sin-anio/<número de control>.jpg` y cuenta en «Con foto» igual (AC-20, supuesto por confirmar) en el disco `student_photos` y mueve la anterior a `_anteriores/`; bitácora sobre el alumno «Cambió la foto de la credencial»; evento `StudentPhotoChanged` | Nadie |
| 13 | Comunicación | «Fotos de alumnos», «Subir ZIP» → drawer | `StorePhotoBatch` (tipo `alumnos`) y luego el job `ProcessPhotoBatch` | ZIP legible de hasta 19 MB (19 000 KB) y hasta 2000 entradas (cuentan también las carpetas y los archivos ocultos). Cada archivo se llama `<número de control>.<ext>` (sin distinguir mayúsculas; carpetas, `__MACOSX` y ocultos se ignoran); un número de control que no existe queda «sin persona», y el de un alumno conocido sin año de ingreso legible se guarda en `sin-anio/` (antes quedaba «sin persona»; supuesto por confirmar) | Lote en `photo_batches` (ver «Estados»); cada archivo válido pasa por `SetStudentPhoto`; reporte por archivo; el ZIP se borra al terminar | Nadie |
| 14 | Comunicación | «Fotos del personal» (`/comunicacion/fotos-personal`, `communication.staff-photos`): foto por persona, «Quitar foto» con confirmación en modal y «Subir ZIP» | `SetStaffPhoto`, `RemoveStaffPhoto`, `StorePhotoBatch` (tipo `personal`) | `core.staff_photo.manage`. Nunca a un usuario de alumno («Es alumno»). En el ZIP, cada archivo se llama `<usuario>.<ext>` y la cuenta debe estar activa | Foto en el disco `staff_photos` (normal, miniatura y original); `users.photo_path` y `photo_updated_at`; quitar solo deja nulas las columnas; bitácora «Cambió la foto» o «Quitó la foto» | Nadie |
| 15 | Personal con `students.student.view` | Ficha del alumno, pestaña «Credencial» (`/alumnos/{student}?tab=credencial`, `students.show`) | Lee `StudentCredentialQuery::forStaff` y el historial; «Subir foto» o «Cambiar foto» con `SetStudentPhoto` | Ver la ficha pide `students.student.view` con su alcance; cambiar la foto pide además `students.photo.manage`. El reverso dice «El código QR solo lo genera el alumno desde su cuenta.» | Foto nueva, como en el paso 12 | Nadie |
| 16 | Alumno | Reverso de su credencial (`students::components.credential-qr`) | `StudentCredentialQuery::qrFor` con `CredentialToken::issue` | Solo el dueño, con `students.my_record.view`, y solo si es activo o egresado; se vuelve a pedir al servidor cada 30 s | Nada (el código no se guarda) | — |
| 17 | Quien escanea | Página de verificación (`/credencial/verificar/{token}`, `credential.verify`), sin sesión ni cookies | `VerifyCredential` con `CredentialVerificationQuery::verify` | Token de 20 a 100 caracteres `[A-Za-z0-9_-]`; con otro formato la ruta no existe (404). 30 peticiones por minuto por IP y código, y 300 por IP; al pasarlas, 429. Con un token del formato correcto siempre responde 200, aunque no sirva, sin caché y sin indexar | Nada. Con código vigente: «Credencial vigente», hora de la verificación, foto, nombre, número de control, carrera y estatus. Si no: «Este código ya venció», «Código no reconocido» o «Credencial no vigente», sin datos | — |

## Reglas que aplican

- `AC-20` — la credencial con la plantilla del ITCJ, el QR que cambia cada 30 s y la página pública de verificación; las
  fotos por año de ingreso en el disco `student_photos`.
- `AC-13` — el correo institucional del alumno sale de su número de control; ahí llegan los avisos si su usuario no
  tiene uno institucional.
- `CO-01` — operan la jefa y el personal de área de Comunicación y Difusión (y el admin); sus permisos solo valen
  sobre la unidad `COMUNICACION`.
- `CO-03` — foto del personal: la suben y la quitan Comunicación y el admin; se normaliza y nunca se borra el archivo.
- `CO-06` — foto del alumno, una por una o en lote; la anterior va a `_anteriores/` y nunca se borra; vista previa «Actual» y «Nueva», formato antes de elegir, un solo error y `sin-anio/` para quien no trae año de ingreso.
- `CO-13`, `CO-14`, `CO-15` — el personal de área se nombra entre el adscrito a la unidad y cada uno tiene solo las pestañas que le dio la jefa (la pantalla de cada pestaña pide su permiso).
- `CO-07` — el alumno pide reposición, foto o ambas; credencial vigente, una abierta por tipo y plazo desde la última
  entregada de ese tipo, por día calendario de Ciudad Juárez.
- `CO-08` — las transiciones de la solicitud; cualquier otra lanza error con «No se puede … una solicitud …».
- `CO-09` — citar, reprogramar, marcar lista, entregar y rechazar avisan al alumno por campana y correo; cancelar no.
- `CO-10` — la pestaña «Credencial» de la ficha del alumno, sin QR vivo.
- `CO-12` — motivo de la reposición y cuestionario del SIISAE.
- `CO-S1` — los plazos nacen en 0 (sin límite). `CO-S2` — el alumno cancela solo en `solicitada`. `CO-S3` — Comunicación
  no recibe aviso de solicitudes nuevas. `CO-S4` — solo pide quien es activo o egresado. `CO-S5` — ZIP de hasta 19 MB y
  su reporte. `CO-S6` — recorte 3:4 centrado y pegado arriba. `CO-S7` — la URL firmada de la foto vence a las 2 o 3
  horas. `CO-S8` — entregar con foto exige una foto subida con la solicitud abierta. `CO-S9` — no se cita en el pasado.
  `CO-S10` — el ZIP se borra al terminar el lote.
- `CE-01` — los avisos al alumno nunca van a su correo personal.

## Lo que hace solo el sistema

- **Foto nueva del alumno:** `SetStudentPhoto` despacha `StudentPhotoChanged`; `TouchPhotoRequestsOnPhotoChange`
  (síncrono) llama a `TouchOpenPhotoRequests`, que pone `photo_updated_at` en las solicitudes abiertas del alumno que
  piden foto. Vale para cualquier pantalla y para el lote.
- **Lotes de fotos:** `StorePhotoBatch` encola `ProcessPhotoBatch` después del commit. El job tiene un intento y 1500 s
  de tope, guarda el avance cada 5 archivos, aplica el primero de cada clave repetida, lee como CP850 los nombres que no
  vienen en UTF-8 y borra el ZIP al terminar, bien o mal. La pantalla sondea cada 2 s mientras el lote está en cola o
  procesando.
- **Avisos al alumno:** `CredentialRequestUpdated`, al usuario del alumno (sin usuario, a nadie). La campana se guarda al
  confirmarse el cambio (conexión `sync`); el correo sale de la cola, a `users.email` si es institucional o, si no, al
  institucional que sale del número de control. Llevan a «Mis datos» › «Credencial».
- **QR:** el componente del reverso cuenta los segundos con Alpine y, al llegar a cero, pide al servidor el código de la
  ventana nueva. El código cifra con AES-256-GCM (llave derivada de `APP_KEY`) el id del alumno y la ventana de 30 s, y
  vale en su ventana y la siguiente. La URL sale de `NEXUS_CREDENTIAL_URL` o `APP_URL`, no del host de la petición.
- **Fotos servidas:** la del alumno a él mismo por `students.my-record.photo` (sin id, sin caché); la de un alumno al
  personal por `students.photo`, firmada y con sesión; la de verificación va incrustada en la página.
- No hay tareas programadas ni vencimientos: una solicitud abierta sigue abierta hasta que Comunicación la atiende o el
  alumno la cancela.

## Dónde está en el código

- Solicitud: `app/Modules/Students/Actions/{RequestCredential,CancelCredentialRequest,ScheduleCredentialRequest,MarkCredentialRequestReady,DeliverCredentialRequest,RejectCredentialRequest,TouchOpenPhotoRequests}.php`,
  `app/Modules/Students/Rules/CredentialRequestRules.php`, `Rules/CredentialRequestSettings.php`, `Enums/CredentialRequestStatus.php`,
  `Enums/RepositionReason.php`, `Models/CredentialRequest.php`, `Queries/CredentialRequestQuery.php`,
  `Policies/CredentialRequestPolicy.php`, `Notifications/CredentialRequestUpdated.php`.
- Pantallas del alumno: `app/Modules/Students/Livewire/pages/my-record/`, `Livewire/components/student-summary/`,
  `Views/components/credential-card.blade.php`, `Views/components/credential-requests-history.blade.php`.
- Ficha del alumno: `app/Modules/Students/Livewire/pages/student/`, `Policies/StudentPolicy.php`.
- Bandeja y fotos: `app/Modules/Communication/Livewire/pages/{credential-requests,student-photos,staff-photos,staff}/`,
  `app/Modules/Communication/Actions/StorePhotoBatch.php`, `Jobs/ProcessPhotoBatch.php`, `Enums/{PhotoBatchKind,PhotoBatchStatus,PhotoOutcome}.php`,
  `Queries/{StudentPhotosQuery,StaffPhotosQuery}.php`, `Routes/web.php`, `CommunicationServiceProvider.php`.
- Fotos: `app/Modules/Students/Actions/SetStudentPhoto.php`, `Support/StudentPhotos.php`, `Support/StudentPhotoUrl.php`,
  `Http/Controllers/{StudentPhoto,MyCredentialPhoto}.php`, `Events/StudentPhotoChanged.php`,
  `Listeners/TouchPhotoRequestsOnPhotoChange.php`, `app/Modules/Core/Actions/{SetStaffPhoto,RemoveStaffPhoto}.php`,
  `app/Modules/Core/Support/{PhotoNormalizer,StaffPhotos}.php`, `app/Modules/Core/Credentials/CredentialPhotos.php`.
- QR y verificación: `app/Modules/Students/Livewire/components/credential-qr/`, `Support/CredentialToken.php`,
  `Queries/StudentCredentialQuery.php`, `Queries/CredentialVerificationQuery.php`, `Http/Controllers/VerifyCredential.php`,
  `Views/credential/verify.blade.php`, `Routes/web.php`, `StudentsServiceProvider.php` (límite `credential-verify`).
- Permisos: `app/Modules/Students/Enums/StudentsPermission.php`, `app/Modules/Core/Enums/CorePermission.php`.
- Decisiones: `docs/decisiones/0031-qr-de-la-credencial.md`, `docs/decisiones/0034-gd-para-normalizar-fotos.md`.
- Pruebas: `tests/Feature/Students/{CredentialRequestActionsTest,CredentialRequestAvailabilityTest,MyCredentialRequestsTest,StudentCredentialTest,StudentCredentialTabTest,StudentPhotoTest}.php`,
  `tests/Feature/Communication/{CredentialRequestsPageTest,PhotoBatchTest,StudentPhotosPageTest,StaffPhotosPageTest}.php`,
  `tests/Unit/Students/CredentialRequestRulesTest.php`.
