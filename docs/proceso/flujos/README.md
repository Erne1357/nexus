# Flujos de proceso de Nexus, como están en el código

Esta carpeta dice **cómo funciona hoy** cada proceso de Nexus: quién hace qué, en qué pantalla, con qué condiciones,
qué cambia y a quién se avisa. Es para leerse sin abrir el código, y la usan por igual las personas del proyecto y sus
agentes de IA.

- **Son descriptivos.** Cada archivo se reconstruyó leyendo el código de `develop` (commit `c69e88a5`, 7 de diciembre
  de 2026) y después lo comprobó, dato por dato, una segunda lectura independiente. Dicen lo que el sistema hace, no lo
  que debería hacer; no llevan opiniones ni pendientes.
- **El código manda.** Si un archivo de aquí y el código no coinciden, el archivo está atrasado: corrígelo.
- **Se mantienen con el código.** Quien cambie un proceso (una Action, una transición, un permiso, una condición, un
  aviso) actualiza su archivo en el mismo PR, igual que `docs/dominio/modelo-de-datos.md` con el modelo de datos.

Qué hay en los documentos vecinos:

| Documento | Qué dice |
|---|---|
| [`../proceso-actual.md`](../proceso-actual.md) | Cómo se hacía con el SII y Excel, y sus deficiencias |
| [`../proceso-propuesto.md`](../proceso-propuesto.md) | El proceso como se diseñó, por etapas y entregas |
| Esta carpeta | El proceso como quedó implementado, flujo por flujo |
| [`../../dominio/reglas-de-negocio.md`](../../dominio/reglas-de-negocio.md) | Las reglas con su id (`HC-15`, `SEL-11`, `RA-02`…), que estos archivos citan |
| [`../../dominio/glosario.md`](../../dominio/glosario.md) | Los términos del dominio |

## Mapa general

Cada caja es un archivo de esta carpeta. Las flechas dicen qué deja listo un proceso para el siguiente.

```mermaid
flowchart TB
    subgraph BASE["Base: quién entra y con qué puesto"]
        F02["02 Personas, puestos y permisos"]
        F01["01 Acceso y cuenta"]
        F04["04 Correo y avisos"]
    end
    subgraph PREP["Preparar el periodo"]
        F05["05 Importación de catálogos"]
        F03["03 Periodo y calendario"]
        F06["06 Validación de catálogos"]
        F07["07 Captura docente"]
    end
    subgraph CARGA["Construir la carga"]
        F08["08 Propuesta de carrera y demanda"]
        F10["10 Horarios y motor"]
        F11["11 Cupos, acuerdos y salones"]
        F12["12 Asignación docente"]
        F13["13 Orden de selección"]
        F14["14 Solicitudes de cambio"]
    end
    subgraph CIERRE["Cerrar y publicar"]
        F15["15 Validar, cerrar y aprobar"]
        F16["16 Publicación y versiones"]
        F17["17 Re-análisis"]
    end
    subgraph APARTE["Procesos aparte"]
        F18["18 Credencial del alumno"]
        F19["19 Mapa del campus"]
    end
    F09[["09 Estados de la carga<br/>la columna vertebral"]]

    F02 --> F01
    F05 --> F06
    F05 --> F03
    F03 --> F08
    F06 --> F08
    F07 --> F12
    F08 --> F10
    F10 --> F11
    F10 --> F12
    F10 --> F13
    F11 --> F12
    F12 --> F15
    F13 --> F15
    F12 --> F14
    F14 --> F12
    F15 --> F16
    F16 --> F17
    F17 --> F16
    F19 --> F13
    F05 --> F18
    F01 --> F18
```

El flujo **09** no es una etapa: es la máquina de estados de la carga académica de un departamento en una modalidad.
Casi todos los flujos del bloque «Construir la carga» y «Cerrar y publicar» mueven la carga de un estado a otro, y
cada uno enlaza al 09 para decir cuál. El **04** tampoco es una etapa: es por donde salen los avisos y correos de
todos los demás.

## Índice

| # | Flujo | Qué cubre |
|---|---|---|
| 01 | [Acceso y cuenta](01-acceso-y-cuenta.md) | Cómo nace una cuenta, invitación de acceso, primer ingreso, aviso de privacidad, contraseñas, perfil activo, baja y reactivación |
| 02 | [Personas, puestos y permisos](02-personas-puestos-y-permisos.md) | Alta de personal, nombramientos, coordinadores, organigrama, conjuntos de permisos y permisos por puesto |
| 03 | [Periodo y calendario](03-periodo-y-calendario.md) | Crear el periodo, su calendario de etapas, abrirlo por modalidad y lo que nace al abrir; qué decide el menú |
| 04 | [Correo y avisos](04-correo-y-notificaciones.md) | Cuenta de envío, buzón del puesto, correos en espera, colas y la campana |
| 05 | [Importación de catálogos](05-importacion-de-catalogos.md) | Asistente de importación del SII, lotes y sus estados, migración por consola, paquetes de datos |
| 06 | [Validación de catálogos](06-validacion-de-catalogos.md) | Revisión por registro, observaciones, altas y bajas de docentes, salones, validar, reabrir y avance |
| 07 | [Captura docente](07-captura-docente.md) | La ficha del docente: plazas, adscripciones, disponibilidad, experiencia académica y horas fuera del ITCJ |
| 08 | [Propuesta de carrera y demanda](08-propuesta-de-carrera-y-demanda.md) | Proyección de demanda, propuesta por carrera, paquetes de primer semestre y bandeja del departamento |
| 09 | [Estados de la carga](09-estados-de-la-carga.md) | Cada transición de la carga: de qué estado a cuál, quién la hace, con qué condiciones y a quién avisa |
| 10 | [Horarios y motor](10-horarios-y-motor.md) | Grupos, editor de horarios, validador de choques y corridas del motor |
| 11 | [Cupos, acuerdos y salones](11-cupos-acuerdos-y-salones.md) | Cupos por carrera, grupos compartidos, paralelos, préstamo y asignación de salones |
| 12 | [Asignación docente](12-asignacion-docente.md) | Ranking, asignar y quitar, horas extra, carga por docente, oferta y «Mi carga» |
| 13 | [Orden de selección](13-orden-de-seleccion.md) | Los docentes eligen su carga por turnos: preparar, publicar, turnos, rondas y elección previa |
| 14 | [Solicitudes de cambio](14-solicitudes-de-cambio.md) | Pedir un cambio de horario o salón, impacto, alternativas, aprobar y aplicar |
| 15 | [Validar, cerrar y aprobar](15-validacion-cierre-y-aprobacion.md) | Validación por carrera y por departamento, observaciones, cierre, visto bueno y reapertura |
| 16 | [Publicación y versiones](16-publicacion-y-versiones.md) | Publicar, la foto versionada, consulta pública de horarios, PDF, exportes y versiones |
| 17 | [Re-análisis](17-reanalisis.md) | Re-análisis con las calificaciones del semestre, sugerencias y republicación |
| 18 | [Credencial del alumno](18-credencial-del-alumno.md) | Solicitud, fotos y lotes, entrega y verificación del QR |
| 19 | [Mapa del campus](19-mapa-del-campus.md) | Cargar, editar y publicar el mapa, y su uso en Inicio y al elegir salón |

El mantenimiento simple de catálogos (campus, modalidades, carreras, planes, materias, edificios, salones) no tiene
archivo propio: son altas y ediciones sin proceso. Aparece donde un flujo lo toca.

## Cómo leer un archivo

Todos tienen las mismas secciones, en este orden: **Resumen**, **Actores** (con el permiso real de cada uno),
**Diagrama**, **Estados** (si el proceso tiene un enum de estado), **Paso a paso** (un renglón por acción, con su
Action), **Reglas que aplican**, **Lo que hace solo el sistema** y **Dónde está en el código**.

### Simbología de los diagramas

Los diagramas son Mermaid: se ven dibujados en GitHub y se leen como texto en cualquier editor.

```mermaid
flowchart TB
    subgraph PERSONA["Un actor (un carril por actor)"]
        A(["Inicio o fin"])
        B["Paso que hace una persona en una pantalla"]
        C{"¿Pregunta o condición<br/>que el sistema revisa?"}
    end
    subgraph SIS["Nexus (automático)"]
        D[["Paso que hace el sistema solo"]]
    end
    A --> B
    B --> C
    C -->|"sí"| D
    C -->|"no"| B
    D -.->|"avisa"| B
```

- Cada **recuadro grande** es el carril de un actor. Lo que el sistema hace sin que nadie lo pida (trabajos en cola,
  tareas programadas, avisos) va en el carril «Nexus (automático)».
- La flecha continua es «sigue»; las que salen de una pregunta dicen «sí» o «no»; la **punteada** es un aviso o un
  correo.
- En los diagramas de **estados**, cada caja lleva el valor del estado en el código (`draft`, `staffing`…) y cada
  flecha, quién la provoca y con qué condición. La tabla que sigue al diagrama dice cómo ve el usuario cada estado.
- Los diagramas de flujo no llevan nombres de clases: están en la tabla «Paso a paso».

### Convenciones al editar

- Un archivo por flujo, con el número y el nombre del índice. Un flujo nuevo toma el número siguiente y entra al
  índice y al mapa general.
- Solo `flowchart TB`, `stateDiagram-v2` y, si hace falta, `sequenceDiagram`. Texto de nodos y flechas entre comillas
  dobles, sin colores ni estilos, y máximo unos 25 nodos por diagrama: si no cabe, un diagrama general y uno por etapa.
- Cada flecha existe en el código. Si una transición no tiene una Action que la haga, no se dibuja.
- Los permisos, las rutas y los ids de regla se escriben como están en el código y en
  `docs/dominio/reglas-de-negocio.md`.
