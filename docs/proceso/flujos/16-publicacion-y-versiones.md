# Publicar la carga, consultar los horarios y revisar sus versiones

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Publicar congela la carga de un departamento en una modalidad: Nexus guarda una **versión** (1, 2, 3…) con la foto de
sus grupos, y esa foto es lo único que leen la consulta pública de horarios (`/horarios`), los PDF, el Excel y los
archivos para el SII. Publica el jefe del departamento si la modalidad no exige visto bueno, o Subdirección, con la
carga cerrada o aprobada. Al publicar, el historial docente y el historial de grupos por materia quedan como dice esa
versión y, desde la versión 2, Nexus avisa a quien le cambió algo. Lo publicado sigue a la vista aunque la carga se
reabra; la siguiente publicación crea la versión n + 1 y conserva las anteriores.

La transición a «Publicada» dentro de la máquina de estados está en [Estados de la carga](09-estados-de-la-carga.md);
el cierre, el visto bueno y la reapertura, en [Validación, cierre y aprobación](15-validacion-cierre-y-aprobacion.md);
el re-análisis y su republicación, en [Re-análisis](17-reanalisis.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Jefe de departamento (`jefe_departamento`, departamento académico) | `academic_load.load.publish`, `academic_load.load.view`, `academic_load.load.export` (modalidad y departamento) | Publica la carga cerrada de su departamento si la modalidad no exige visto bueno; ve la línea de versiones y la pantalla «Versiones publicadas»; descarga el PDF por departamento y el Excel de la modalidad. |
| Subdirección (`subdireccion`) | `academic_load.load.publish`, `academic_load.load.publish_approved`, `academic_load.load.view`, `academic_load.load.export`, `academic_load.load.export_sii` | Publica cualquier carga: la cerrada si la modalidad no exige visto bueno y la aprobada si lo exige. Ve versiones y descarga todos los exportes, también los archivos para el SII. |
| Jefe de proyecto docente (`jefe_proyecto_docente`) | `academic_load.load.view`, `academic_load.load.export` | No publica ni entra a las pantallas del cierre; ve «Versiones publicadas» y descarga el PDF por departamento y el Excel. |
| Directivo (`directivo`) | `academic_load.load.view`, `academic_load.load.export` | Como el jefe de proyecto docente, en todo el Tec. |
| Jefe del Departamento de Servicios Escolares (`jefe_departamento` sobre esa unidad) | `academic_load.load.export`, `academic_load.load.export_sii` (aplican a su unidad) | Descarga el Excel, el PDF de cualquier departamento que publicó y los archivos para el SII. |
| Coordinador (`coordinador`) | `academic_load.proposal.view` (le da la entrada «Horarios publicados» del menú) | Consulta lo publicado; recibe el aviso de la republicación si le cambió algo a su carrera. |
| Docente | Ninguno (la consulta es pública) | Consulta su semana; recibe el aviso de la republicación si le cambió algo. |
| Público (alumnos y cualquiera) | Ninguno, sin sesión | Consulta por carrera y semestre, por docente y por salón, y descarga los PDF públicos. |
| Admin | Concesión implícita del registro | Todo lo anterior. |
| Nexus (automático) | — | Guarda la foto, sincroniza los historiales, arma los archivos en la cola y manda los avisos. |

### Qué ve cada uno por omisión

Además del permiso, cuatro cosas deciden si una pantalla de este flujo sale en el menú o abre:

- **Carga académica oculta** (MN-05, «Mostrar la carga académica» apagado en Configuración › Parámetros; nace
  encendido). La consulta `/horarios`, sus páginas y sus PDF responden 404, como si no existieran, a invitados y a quien
  tiene sesión; «Versiones publicadas», los exportes del personal, «Cierre de la carga» y «Avance del cierre» salen del
  menú y responden 403 («La carga académica no está disponible por ahora.»). Las siguen viendo el admin
  (`core.academic_load.view_hidden`) y, mientras «Mostrar a jefes y JPD las pantallas de su etapa» siga encendido (lo
  está por omisión), el jefe y el JPD en las pantallas de su etapa. Nada se detiene: se publica igual y la campana guarda
  los avisos, pero los avisos de la carga no salen por correo (`EnsureAcademicLoadIsVisible`, `AcademicLoadVisibility`).
- **Etapa de la carga del jefe y del JPD** (MN-06). Con su perfil activo, solo abren las pantallas de la etapa en que
  está la carga de su departamento: «Cierre de la carga» en las etapas de cierre y de publicación (una carga publicada
  está en publicación y re-análisis); «Versiones publicadas», la consulta, sus PDF y los exportes, en todas. Fuera de su
  etapa, la pantalla con sesión responde 403.
- **Jefe de departamento académico enfocado** (MN-09, «Jefes de departamento enfocados en validar», encendido por
  omisión). Su menú, el buscador, la banda y los atajos de Inicio solo muestran Mi espacio, «Validar catálogos» y la
  validación de la carga de su departamento: **no** muestran «Cierre de la carga», «Versiones publicadas» ni «Horarios
  publicados». Solo se ocultan: las pantallas abren por su dirección o desde un aviso (los avisos de carga reabierta o
  aprobada llevan a «Cierre de la carga»). No aplica al JPD, a Subdirección ni al jefe de un departamento que no es
  académico.
- **Carga en curso** (MN-04). «Cierre de la carga» y «Avance del cierre» salen del menú cuando todas las cargas del
  periodo están publicadas (vuelven si una se reabre); «Versiones publicadas» y «Horarios publicados» se ven siempre.
  El jefe de Servicios Escolares no tiene `academic_load.load.view` ni `academic_load.proposal.view`, así que no ve
  esas dos entradas: descarga sus exportes desde `/horarios` con sesión.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph PUBL["Jefe de departamento o Subdirección"]
        P1(["Carga cerrada o aprobada"])
        P2["Abre la publicación en el cierre de la carga"]
        P3["Revisa lo que se congelaría y confirma"]
        P4["Ve los motivos del veto"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Lo permite el estado de la carga y no hay faltantes?"}
        S2[["Guarda la versión nueva con su foto"]]
        S3[["Pone el historial docente como la versión"]]
        S4[["Lleva los grupos al historial por materia"]]
        S5{"¿Versión 2 o más con cambios?"}
        S6[["Avisa a docentes, coordinaciones y otros jefes"]]
        S7(["Versión vigente en la consulta y los archivos"])
    end
    subgraph PUBLICO["Cualquiera, sin sesión"]
        C1["Consulta por carrera, docente o salón"]
        C2["Descarga el PDF público"]
    end
    subgraph PERS["Personal con sesión"]
        E1["Descarga Excel, PDF del departamento o archivos del SII"]
        V1["Revisa las versiones y lo que cambió"]
    end
    P1 --> P2 --> P3 --> S1
    S1 -->|"no"| P4
    S1 -->|"sí"| S2 --> S3 --> S4 --> S5
    S5 -->|"sí"| S6 --> S7
    S5 -->|"no"| S7
    S7 --> C1 --> C2
    S7 --> E1
    S7 --> V1
```

### Etapa 1: publicar una versión

```mermaid
flowchart TB
    subgraph PUBL["Jefe de departamento o Subdirección"]
        P1(["Abre el cierre de la carga o su detalle en el tablero"])
        P2["Ve la línea de versiones de la carga"]
        P3["Toca un punto: quién, cuándo y qué cambió"]
        P4["Ve «No se puede publicar» con el motivo"]
        P5["Toca «Publicar» o «Publicar versión N»"]
        P6["Lee cifras, cambios y grupos «Por asignar»"]
        P7["Escribe un comentario opcional y confirma"]
        P8["Ve los motivos del veto en la confirmación"]
        P9(["Versión publicada; la pantalla se actualiza"])
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Puede publicar y la carga está lista?"}
        S2{"¿Lo permite el estado y sigue sin faltantes del cierre?"}
        S3[["Pide a Horarios los grupos no cancelados"]]
        S4{"¿La foto cumple su forma?"}
        S5[["No publica ni guarda nada"]]
        S6[["Guarda la versión n + 1 con su diferencia y motivo"]]
        S7[["Anota quién y cuándo publicó, y la bitácora"]]
        S8[["Pone el historial docente como la versión"]]
        S9[["Reemplaza el historial de grupos de la carga"]]
        S10{"¿Versión 2 o más con cambios?"}
        S11[["Encola los avisos de la republicación"]]
    end
    P1 --> P2
    P2 --> P3
    P2 --> S1
    S1 -->|"no"| P4
    S1 -->|"sí"| P5 --> P6 --> P7 --> S2
    S2 -->|"no"| P8
    S2 -->|"sí"| S3 --> S4
    S4 -->|"no"| S5
    S4 -->|"sí"| S6 --> S7 --> S8 --> S9
    S9 --> P9
    S9 --> S10
    S10 -->|"sí"| S11
```

### Etapa 2: consulta pública y PDF

```mermaid
flowchart TB
    subgraph PUB["Cualquiera, sin sesión"]
        C1(["Abre la consulta de horarios"])
        C2["Elige periodo, campus y, si hay varias, modalidad"]
        C3["Elige carrera, retícula y semestre"]
        C4["Busca un docente por nombre"]
        C5["Busca un salón por su clave"]
        C6["Ve fichas o semana con la marca de lo que cambió"]
        C7["Toca «Descargar PDF»"]
        C8["Espera en «Preparando el archivo», que se recarga sola"]
        C9["Toca «Reintentar»"]
        C10(["Descarga el PDF"])
        C11(["Ve «No se pudo preparar el archivo»"])
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Hay algo publicado?"}
        S2[["Dice «Todavía no hay horarios publicados»"]]
        S3{"¿Lo pedido está publicado?"}
        S4[["Responde «no encontrado» sin encolar nada"]]
        S5{"¿El archivo ya está listo?"}
        S6[["La cola arma el PDF con esas versiones"]]
        S7{"¿Falló el armado?"}
        S8{"¿Pasaron más de 2 minutos?"}
    end
    C1 --> S1
    S1 -->|"no"| S2
    S1 -->|"sí"| C2
    C2 --> C3 --> C6
    C2 --> C4 --> C6
    C2 --> C5 --> C6
    C6 --> C7 --> S3
    S3 -->|"no"| S4
    S3 -->|"sí"| S5
    S5 -->|"sí"| C10
    S5 -->|"no"| S6 --> C8 --> S7
    S7 -->|"sí"| C11
    S7 -->|"no"| S8
    S8 -->|"no"| S5
    S8 -->|"sí"| C9 --> S6
```

### Etapa 3: exportes del personal y versiones publicadas

```mermaid
flowchart TB
    subgraph PERS["Personal con sesión"]
        E1(["Abre «Horarios publicados»"])
        E2["Ve qué departamentos faltan por publicar"]
        E3["Pide el Excel, el PDF de un departamento o los archivos del SII"]
        E4(["Descarga el archivo"])
        V1(["Abre «Versiones publicadas»"])
        V2["Elige departamento y un punto de la línea"]
        V3["Ve motivo, cifras, cambios por tipo y a quién se avisó"]
        V4["Abre «Ver por docente o carrera»"]
        V5["Descarga los archivos si es la versión vigente"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Tiene el permiso de ese exporte en algún alcance?"}
        S2[["Responde «prohibido» sin buscar nada"]]
        S3{"¿Lo cubre en la modalidad y esos departamentos?"}
        S4[["Arma el archivo en la cola, como el PDF público"]]
        S5{"¿Ve la carga de ese departamento?"}
        S6[["Responde «prohibido»"]]
    end
    E1 --> E2 --> E3 --> S1
    S1 -->|"no"| S2
    S1 -->|"sí"| S3
    S3 -->|"no"| S2
    S3 -->|"sí"| S4 --> E4
    V1 --> V2 --> S5
    S5 -->|"no"| S6
    S5 -->|"sí"| V3 --> V4
    V3 --> V5 --> S4
```

### Etapa 4: reapertura y republicación

```mermaid
flowchart TB
    subgraph QUIEN["Subdirección o jefe de departamento"]
        R1(["Carga publicada en la versión n"])
        R2["Subdirección la reabre con motivo"]
        R3["El jefe inicia el re-análisis"]
        R4["Corrige, cierra y, si aplica, pasa por visto bueno"]
        R5["Publica la versión n + 1"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["La consulta y los archivos siguen en la versión n"]]
        S2[["Guarda la versión n + 1 y conserva la n"]]
        S3[["La consulta muestra la n + 1 con la marca «Cambió»"]]
        S4{"¿Cambió algo para alguien?"}
        S5[["Avisa por campana y correo a cada afectado"]]
        S6(["Sin avisos"])
    end
    subgraph AFE["Docentes, coordinaciones y jefes de otros departamentos"]
        A1["Abren el aviso: su semana, su semestre o la consulta"]
    end
    R1 --> R2 --> S1
    R1 --> R3 --> S1
    S1 --> R4 --> R5 --> S2 --> S3
    S2 --> S4
    S4 -->|"sí"| S5
    S4 -->|"no"| S6
    S5 -.->|"avisa"| A1
```

## Estados

La carga pasa a `published` por la máquina de estados de la carga (ver [09](09-estados-de-la-carga.md)). Lo propio de
este flujo es el estado de cada **archivo de lo publicado** (`ExportState`): un PDF, el Excel o el zip del SII, que se
arman en la cola y se nombran por una llave que lleva los ids de las versiones que leen.

```mermaid
stateDiagram-v2
    [*] --> missing
    missing --> pending : Alguien abre la descarga y se encola
    pending --> ready : La cola arma el archivo
    pending --> failed : El armado falla
    pending --> stalled : Pasan 2 minutos sin quedar listo
    stalled --> pending : Reintentar lo vuelve a encolar
    stalled --> ready : La cola lo termina tarde
    stalled --> failed : El armado falla tarde
    stalled --> missing : La marca en camino vence a los 35 minutos
    failed --> missing : Pasan 10 minutos
    ready --> missing : La limpieza diaria lo borra a los 30 días
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `missing` | «Sin generar» (no se ve: al pedirlo se encola) | No hay archivo con esa llave ni marca de que esté en camino. Una versión nueva cambia la llave: el archivo de la versión anterior deja de pedirse. |
| `pending` | «Preparando el archivo»: página que se recarga cada 3 s | Está en la cola desde hace menos de 2 minutos (`PublishedExports::WAIT_SECONDS = 120`). No se encola dos veces. |
| `stalled` | «El archivo está tardando más de lo normal», con «Reintentar» y «Volver» | Lleva más de 2 minutos sin quedar listo (la cola caída o atorada). «Reintentar» suelta el candado del job y lo encola otra vez. |
| `ready` | El navegador lo descarga | El archivo está en el disco `exports` (`published/<llave>.<extensión>`). |
| `failed` | «No se pudo preparar el archivo» con «No se pudo generar el archivo. Vuelve a intentarlo en unos minutos.» (respuesta 503) | El armado falló. Dura 10 minutos; después se puede volver a pedir. El error va al registro, no a la pantalla. |

Cada versión guarda también su **motivo** (`load_snapshots.reason`, enum `SnapshotReason`), que el tablero de versiones
muestra con su insignia: `published` («Publicación», la versión 1), `reanalysis` («Re-análisis», si el último cierre
de la carga salió de `reanalysis`) y `correction` («Corrección», si se reabrió a ajustes). Las versiones de antes de la
tarea 8.4 no lo guardaron y el tablero lo deduce.

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Jefe o Subdirección | «Cierre de la carga» (`/staffing/closing`) o el detalle de un departamento en «Avance del cierre» (`/staffing/closing-board`): la sección de publicación (`academic-load::components.publish-load`) | Lee la línea de versiones (`LoadVersionsQuery::versions`): un punto por versión con fecha y grupos, la vigente marcada; tocar un punto dice quién y cuándo publicó, su comentario, grupos, sesiones y lo que cambió contra la anterior (`LoadVersionsQuery::changes`) | Entrar a «Cierre de la carga» pide `academic_load.load.close`; a «Avance del cierre», `academic_load.load.reopen` (Subdirección y admin); la sección pide `academic_load.load.view` sobre la modalidad y el departamento | Nada | Nadie |
| 2 | Jefe o Subdirección | La misma sección: el último punto, «Publicar» o «Publicar versión N» | Abre la confirmación (`x-modal`) con `PublicationPreviewQuery`: grupos, sesiones, docentes y salones (con la diferencia contra la vigente), qué cambia por tipo, cuántos grupos sin docente salen como «Por asignar», que la consulta mostrará la nueva versión y que el historial docente quedará como ella | El punto ofrece publicar solo si: tiene `publish` (en una modalidad con visto bueno, `academic_load.load.publish_approved`; si no, `academic_load.load.publish`); la carga no está publicada; si la modalidad exige visto bueno, ya está aprobada; no está en `reanalysis`; y el diagrama deja pasar a `published`. Si no, dice «No se puede publicar» con el primer motivo que aplique (`publish-load.php`, `blockedReason`): sin el permiso, «Publica Subdirección o el jefe del departamento.», o «En esta modalidad publica Subdirección, después de su visto bueno.» si la modalidad exige visto bueno; publicada, «Ya está publicada. Para cambiarla, Subdirección la reabre.»; cerrada con visto bueno pendiente, «Primero va el visto bueno de Subdirección.»; en re-análisis, «En re-análisis se cierra la carga para republicarla; si no cambió nada, se cancela el re-análisis.»; en cualquier otro estado, «Se publica cuando la carga está cerrada.» | Nada | Nadie |
| 3 | Jefe o Subdirección | Confirmación, «Publicar versión N» | `PublishLoad`, en una transacción | Comentario opcional de hasta 500 caracteres. `TransitionLoad` bloquea la carga y revisa el diagrama: `closed` → `published` sin visto bueno, `approved` → `published` con él; desde `reanalysis` lo rechaza. Los vetos de `LoadTransitioning`: Scheduling vuelve a revisar HC-15 (`BlockClosingWithPendingGroups`). Con veto, la confirmación muestra los motivos y no publica. La foto debe cumplir `SnapshotPayload` | Carga a `published` (transición con el comentario). Fila nueva en `load_snapshots`: versión `current_version + 1`, foto, diferencia contra la anterior (nula en la 1), motivo, quién y cuándo. `academic_loads.current_version`, `published_by`, `published_at`. Historial docente (`SyncPublishedTeaching`). Bitácora `published` con versión, grupos, sesiones, motivo y resumen de cambios | Nadie al momento; los avisos salen en el paso 5 |
| 4 | Nexus | Después del commit | `RecordGroupHistoryOnPublication` → `SyncPublishedGroupHistory` | La transición es a `published` y no viene de `reanalysis` (cancelar un re-análisis no crea versión) | Reemplaza las filas `source = nexus` de la carga en `historical_groups` por los grupos de su última versión: materia, clave, campus, cupo, carrera exclusiva (nula si el grupo es compartido) e inscritos nulos | Nadie |
| 5 | Nexus | Cola | `NotifyAffectedOnRepublication` → `NotifyRepublication` | Versión 2 o posterior, transición que no viene de `reanalysis` y diferencia guardada no vacía | Notificaciones `LoadRepublished` con las líneas de cada quien | Cada docente afectado con ficha activa (con usuario: campana y correo; sin usuario: solo correo a su institucional); los coordinadores de cada carrera afectada (titulares de `academic_load.proposal.submit` en la modalidad, de cualquier campus); los jefes de cada otro departamento afectado por préstamos o grupos compartidos (titulares de `academic_load.agreement.decide`). No a Servicios Escolares ni a Subdirección; el jefe de la carga solo si es docente afectado |
| 6 | Cualquiera | «Horarios» (`/horarios`, `published.index`), sin sesión; la banda tiene los selectores de campus, periodo y, con más de una, modalidad (`academic-load::components.published-band`) | Lee `PublishedScheduleQuery`: de cada carga, su última versión | Solo periodos con algo publicado y modalidades activas; sin parámetros abre la primera modalidad del periodo publicado más reciente. Tope de 240 peticiones por minuto por usuario o IP, también para las actualizaciones de Livewire (`PublishedThrottle`) | Nada | — |
| 7 | Cualquiera | Mismo inicio: «Por carrera» (carrera, retícula y botones de semestre), «Por docente» (buscador sin acentos) y «Por salón» (si la modalidad usa salones) | Navega a las páginas de los pasos 8 y 9 | — | Nada | — |
| 8 | Cualquiera | Semestre: `/horarios/{periodo}/{modalidad}/carrera/{carrera}?reticula=&semestre=&campus=` (`published.semester`) | Una sección por materia con las fichas de sus grupos: docente (o «Por asignar»), mini-semana con horas y salón, y la marca de lo que cambió; los grupos que la última versión canceló salen tachados con «Cancelado» y no cuentan | Una carrera sin nada publicado en la modalidad (o en el campus del filtro) es 404 | Nada | — |
| 9 | Cualquiera | Docente: `/horarios/{periodo}/{modalidad}/docente/{docente}` (`published.teacher`); salón: `.../salon/{salon}` (`published.room`) | La semana del docente (grupos, horas a la semana y, si alguna materia no cuenta en su carga, las que sí, PL-02) o del salón (con el docente de cada bloque); en celular, un día a la vez (`?dia=`) | Un id mal formado o sin grupos publicados es 404; la de salón también en una modalidad sin salones | Nada | — |
| 10 | Cualquiera | «Descargar PDF» de los pasos 8 y 9: `.../carrera/{carrera}/pdf`, `.../docente/{docente}/pdf`, `.../salon/{salon}/pdf` (`published.semester.pdf`, `published.teacher.pdf`, `published.room.pdf`) | `DownloadPublishedPdf` → `PublishedExports::request` → job `GeneratePublishedExport` | Lo que no está publicado es 404 y no encola nada. Encolar uno nuevo tiene tope de 30 por minuto por usuario o IP (429). Ver «Estados» | Archivo en el disco `exports` | — |
| 11 | Personal con `academic_load.load.view` | `/horarios` con sesión | Ve la franja «Sin publicar» con los departamentos cuya carga ya salió de borrador y no tiene ninguna versión, con su estado | Solo las cargas de departamentos que ve; el público no la ve | Nada | — |
| 12 | Personal con `academic_load.load.export` o `academic_load.load.export_sii` | `/horarios` con sesión, «Exportes del personal»: «Excel de la modalidad», PDF de un departamento (selector) y «Archivos para el SII»; descarga por `/horarios/{periodo}/{modalidad}/exportes/{tipo}` (`published.export`, tipos `excel`, `departamento`, `sii`) | `DownloadStaffExport` → `PublishedExports` (mismos estados que el paso 10). `CampusWorkbook`, `DepartmentPdf`, `SiiFilesExport` | Con sesión. Sin el permiso en ningún alcance, 403 antes de buscar nada. Después, `PublishedExportPolicy`: el permiso en la modalidad y en alguno de los departamentos que publicaron o en Servicios Escolares. Lo que no está publicado es 404 | Archivo en el disco `exports` | — |
| 13 | Jefe, jefe de proyecto docente, Subdirección, directivo, admin | «Versiones publicadas» (`/academic-load/versions`, `academic-load.versions`), menú «Cierre y publicación» | Lee `LoadVersionsQuery::board`: la línea de versiones de la carga (cada punto con fecha, «vigente» si lo es, motivo y «+nuevos −cancelados · N con cambios», o sus grupos en la 1). De la elegida (`?version=`, la vigente sin elegir): motivo (deducido en las de antes de la tarea 8.4), quién y cuándo la publicó, su comentario y la reapertura o el inicio del re-análisis que la originó; tres cifras (en la 1, grupos, sesiones y docentes; después, nuevos, cancelados y con cambios); cuántos docentes, carreras y departamentos afectados cuenta la diferencia guardada, bajo «Se avisó a» si ya salió algún aviso de esa versión por campana o correo (`noticeChannels`), «Por avisar a» con «No ha salido ningún aviso por la campana ni por correo.» si todavía no, o «Afectados» en una versión de antes de los avisos; y, a la derecha, «Qué cambió contra la versión N − 1» por tipo (nuevos, cancelados, horario, docente, salón, cupo y cupos por carrera). «Ver por docente o carrera» abre un drawer con las líneas de cada docente y de cada carrera, por dónde les llegó el aviso a los docentes y desde cuándo (y hasta cuándo) la vieron docentes y alumnos | `academic_load.load.view`; el periodo es el de la credencial y la modalidad la de la pantalla (`?modalidad=`); el selector `?departamento=` ofrece las cargas con versiones que ve (otra es 403). El coordinador y el docente reciben 403 | Nada | — |
| 14 | Los mismos | «Versiones publicadas», sección de archivos | Enlaza el PDF del departamento y el Excel de la modalidad (paso 12) | Solo en la versión vigente; en una anterior se muestran sin enlace. Sin permiso, «No tienes permiso para descargarlo.» | Nada | — |
| 15 | Subdirección o jefe | Reapertura (ver [15](15-validacion-cierre-y-aprobacion.md)) o re-análisis (ver [17](17-reanalisis.md)) | `ReopenLoad`, `StartReanalysis` | Las de esos flujos | La carga sale de `published`; lo publicado no cambia (ver abajo) | Los avisos de esos flujos |
| 16 | Jefe o Subdirección | Igual que los pasos 2 y 3, otra vez | `PublishLoad` | La carga volvió a quedar cerrada o aprobada | Versión n + 1 con motivo `correction` o `reanalysis`; la n se conserva y deja de mostrarse | Paso 5 |

### Qué guarda cada versión (la foto o snapshot)

Una fila de `load_snapshots` por carga y versión, que un trigger impide modificar o borrar (HC-18). Su `payload`
lleva, en la forma que fija `SnapshotPayload` (detalle en `docs/dominio/modelo-de-datos.md`, «Contenido del
snapshot»):

- el encabezado: versión, fecha y quién publicó, periodo, modalidad, departamento y el perfil de la modalidad (días,
  horario del día, bloques, si usa salones);
- los grupos **no cancelados** del departamento en la modalidad, de todos sus campus, que da Scheduling al contestar
  `LoadSnapshotRequested`: clave, estado, capacidad, campus, materia con sus nombres de ese momento, docente (con RFC),
  la justificación de HC-15 si le falta docente o salón, dónde cuenta en cada carrera (retícula, semestre y lugares) y
  sus sesiones con día, horas, tipo y salón.

Junto a la foto se guardan la **diferencia contra la versión anterior** (`diff`: grupos nuevos, cancelados y cambiados
en horario, docente, salón, cupo o lugares por carrera, con el resumen) y el **motivo**. La foto 1 no tiene diferencia.

### Qué ve el público y qué no

- Ve, sin sesión, lo publicado de cada modalidad y periodo: grupos, docentes, horarios, salones y campus, con «Actualizado
  el …» (fecha y hora de la publicación más reciente de lo que muestra).
- No ve cupos, lugares por carrera, versiones, estados, justificaciones, RFC ni quién publicó: la consulta los quita
  antes de guardar en caché (`PublishedSchedule::withoutPrivate`). Un grupo sin docente o una sesión presencial sin salón
  dicen «Por asignar»; la sesión virtual, «Virtual».
- La **marca «Cambió»** sale de la diferencia guardada de la versión vigente contra la anterior: «Grupo nuevo»,
  «Cancelado» o «Cambió: horario, salón y docente», con el detalle en palabras. Un grupo al que solo le cambió el cupo no
  lleva marca. En la versión 1 no hay marcas. La llevan la página del semestre, las semanas de docente y de salón, los
  PDF y la última columna del Excel. Los cancelados se ven tachados en el semestre y en los PDF del semestre y del
  departamento; no en las semanas ni en el Excel.
- El PDF del departamento (solo personal) agrega la capacidad y la marca «préstamo» en la sesión con salón de otro
  departamento. El Excel empieza con «Actualizado el …», un renglón vacío y los encabezados; luego un renglón por sesión (o
  uno sin horario si el grupo no tiene sesiones o la modalidad no usa bloques de tiempo) con departamento, campus,
  clave, materia, grupo, créditos, capacidad, docente, carrera dueña, retícula, semestre, día, inicio, fin, tipo, salón,
  edificio, si el salón es prestado y lo que cambió (columna «Cambió»). Los archivos para el SII son
  un zip con `grupos.csv` y `horarios.csv` de la última versión de cada carga de la modalidad.

### Qué pasa con lo publicado cuando la carga se reabre

- La consulta, los PDF, el Excel, los archivos del SII y lo que ve el docente leen **solo** `load_snapshots`: de cada
  carga, su versión más reciente, **sin importar el estado de la carga** (`PublishedScheduleQuery`). Mientras la carga
  está reabierta a ajustes, en re-análisis o cerrada otra vez, todos siguen viendo la última versión publicada.
- La franja «Sin publicar» del personal no la cuenta: ya tiene una versión.
- Hasta que vuelva a cerrarse, el punto de publicar de la carga reabierta a ajustes dice «Se publica cuando la carga
  está cerrada.»; si está en re-análisis, «En re-análisis se cierra la carga para republicarla; si no cambió nada, se
  cancela el re-análisis.».
- Cancelar el re-análisis sin cambios (RA-10) devuelve la carga a `published` sin versión nueva, sin avisos y sin tocar
  los historiales.
- Al republicar, la versión anterior se conserva y deja de mostrarse; los archivos armados con ella dejan de pedirse
  porque su llave cambia.

## Reglas que aplican

- `M1` — la carga y lo publicado son por departamento y modalidad; el campus es un filtro (`?campus=`).
- `HC-15` — publicar vuelve a revisar los faltantes del cierre (Scheduling, `BlockClosingWithPendingGroups`); con
  alguno, se veta con su motivo y hay que reabrir.
- `HC-18` — la foto no se edita ni se borra (trigger de `load_snapshots`); republicar crea otra versión.
- `RA-05` — al republicar se avisa a docentes, coordinaciones de carreras y jefes de otros departamentos afectados,
  cada quien con sus líneas; no a Servicios Escolares.
- `RA-06` — esos avisos van por campana y correo institucional; los de coordinación y de otro departamento, al buzón
  del puesto (CE-02); el del docente, a su institucional (CE-01).
- `RA-10` — cancelar el re-análisis vuelve a `published` sin crear versión: no avisa ni sincroniza historiales.
- `MS13` — las fotos de la forma 1 (campus en la raíz) se leen como presencial con ese campus en cada grupo.
- `MS16` — la banda de la consulta ofrece el selector de modalidad solo si en el periodo publicó más de una.
- `AZ-S17` — los permisos de ver y exportar se leen a nivel de modalidad.
- `PL-02` — la semana del docente dice también las horas que sí cuentan en su carga cuando alguna materia no cuenta.
- `P3`, `P7` (docblocks) — mientras se corrige, el público ve la última versión; solo el personal con permiso ve lo
  que falta por publicar.
- `MN-05` — mientras el admin tiene oculta la carga académica, el correo del aviso de republicación no sale.

## Lo que hace solo el sistema

- **Grupos de la foto:** `PublishLoad` y `PublicationPreviewQuery` despachan `LoadSnapshotRequested`; Scheduling contesta
  con `ProvideLoadSnapshot` (`LoadSnapshotQuery`), dentro de la transacción y solo leyendo.
- **Historial docente:** `SyncPublishedTeaching` (Faculty), dentro de la transacción: por campus, deja una fila
  `source = nexus` por grupo con docente (docente, materia, clave del grupo, periodo) y borra lógicamente las de la
  versión anterior que ya no están; nunca toca las importadas.
- **Historial de grupos por materia:** `RecordGroupHistoryOnPublication` (síncrono, después del commit) →
  `SyncPublishedGroupHistory`.
- **Avisos de la republicación:** `NotifyAffectedOnRepublication` (en cola, después del commit) → `NotifyRepublication`
  → `LoadRepublished`. Cuando la cola corre el listener, la campana se guarda de inmediato y el correo se encola
  aparte. La primera publicación no avisa.
- **Avisos del cierre:** `NotifyOnLoadClosingTransition` no avisa al publicar; sí al reabrir una carga publicada
  (ver [15](15-validacion-cierre-y-aprobacion.md)).
- **Caché de lo publicado:** `PublishedScheduleQuery` guarda 7 días lo publicado de cada modalidad y periodo con una
  llave hecha de los ids de las versiones; una versión nueva cambia la llave.
- **Armado de archivos:** `GeneratePublishedExport` (cola), único por llave, un intento, 600 s de tope; sube la memoria
  a 512 MB mientras arma y la regresa. Los PDF públicos llevan en su llave los ids de las versiones vigentes de toda la
  modalidad, así que cualquier republicación de la modalidad pide archivos nuevos; el PDF del departamento solo lleva la
  versión de su departamento.
- **Limpieza:** `academic-load:prune-exports` corre a diario a las 03:30 y borra los archivos de más de 30 días y los
  temporales `.part` de más de una hora; un archivo borrado se vuelve a armar si alguien lo pide.
- **Límites:** `published-schedule`, 240 por minuto por usuario o IP; encolar exportes, 30 por minuto por usuario o IP.

## Dónde está en el código

- Publicar: `app/Modules/AcademicLoad/Actions/Transitions/PublishLoad.php`, `TransitionLoad.php`,
  `app/Modules/AcademicLoad/Livewire/components/publish-load/`, `app/Modules/Staffing/Views/closing/publication.blade.php`,
  `app/Modules/AcademicLoad/Policies/AcademicLoadPolicy.php` (`publish`), `app/Modules/AcademicLoad/Queries/PublicationPreviewQuery.php`.
- Foto y diferencia: `app/Modules/AcademicLoad/Models/LoadSnapshot.php`, `Rules/SnapshotPayload.php`, `Rules/SnapshotDiff.php`,
  `Rules/SnapshotDiffText.php`, `Enums/SnapshotReason.php`, `app/Modules/Scheduling/Listeners/ProvideLoadSnapshot.php`,
  `app/Modules/Scheduling/Queries/LoadSnapshotQuery.php`, `app/Modules/Scheduling/Listeners/BlockClosingWithPendingGroups.php`.
- Historiales: `app/Modules/Faculty/Actions/SyncPublishedTeaching.php`, `app/Modules/AcademicLoad/Actions/History/SyncPublishedGroupHistory.php`,
  `app/Modules/AcademicLoad/Listeners/RecordGroupHistoryOnPublication.php`.
- Avisos: `app/Modules/AcademicLoad/Listeners/NotifyAffectedOnRepublication.php`, `Actions/Transitions/NotifyRepublication.php`,
  `Notifications/LoadRepublished.php`, `Enums/RepublicationAudience.php`.
- Consulta: `app/Modules/AcademicLoad/Routes/web.php`, `Livewire/pages/published/{index,semester,teacher,room}/`,
  `Livewire/components/published-band/`, `resources/views/layouts/public.blade.php`, `Queries/PublishedScheduleQuery.php`,
  `Queries/PublishedSchedule.php`, `Queries/PublishedContextQuery.php`, `Queries/PublishedChange.php`, `Rules/PublishedThrottle.php`.
- Exportes: `app/Modules/AcademicLoad/Exports/` (`PublishedExports`, `PublishedPdf`, `SemesterPdf`, `TeacherPdf`, `RoomPdf`,
  `DepartmentPdf`, `CampusWorkbook`, `Sii/SiiFilesExport`), `Jobs/GeneratePublishedExport.php`, `Enums/ExportState.php`,
  `Http/Controllers/DownloadPublishedPdf.php`, `DownloadStaffExport.php`, `Http/Controllers/Concerns/DeliversPublishedExports.php`,
  `Policies/PublishedExportPolicy.php`, `Views/published/preparing.blade.php`, `Views/pdf/`, `Console/PruneExports.php`.
- Versiones: `app/Modules/AcademicLoad/Livewire/pages/versions/`, `Queries/LoadVersionsQuery.php`, `Rules/VersionChanges.php`.
- Pruebas: `tests/Feature/AcademicLoad/PublishLoadTest.php`, `RepublishLoadTest.php`, `PublishLoadComponentTest.php`,
  `PublishLoadPolicyTest.php`, `NotifyRepublicationTest.php`, `RecordGroupHistoryOnPublicationTest.php`,
  `PublishedPagesTest.php`, `PublishedChangesTest.php`, `PublishedExportsTest.php`, `StaffExportsTest.php`,
  `PublishedPdfTest.php`, `SiiFilesExportTest.php`, `PruneExportsTest.php`, `VersionsPageTest.php`, `LoadSnapshotTest.php`.
