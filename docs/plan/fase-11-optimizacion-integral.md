# Fase 11 — Optimización integral

**Entrega:** Transversal · **Ventana:** dic 2026 en adelante, intercalada con las funciones de R2 y R3 · **Modo:** rieles intercalados · **Estado:** 🟨 en curso (abierta el 10 de diciembre de 2026; la 11.1 detallada, la 11.2 en filas con dependencias, la 11.3 y la 11.4 vagas 🟦) · **Milestone:** `Fase 11 — Optimización integral`

## Objetivo

Que Nexus aguante años de crecimiento sin otro refactor masivo.

- Que los respaldos de producción sobrevivan a la pérdida del servidor.
- Que toda regla verificable del proyecto tenga un candado automático y la deuda nueva ya no entre.
- Que la deuda medida baje módulo por módulo sin detener las funciones.
- Que existan normas cortas de backend, frontend, modelos, base de datos, seguridad y pruebas, cada una con un solo dueño.
- Que la base de datos viva en un esquema por módulo, con roles separados.
- Que los puestos con más poder tengan segundo factor y que el flujo de release a `main` no pida sincronizar de vuelta.

No son metas: Clean Architecture completa, repositorios o entidades separadas de Eloquent, reorganizar las carpetas de los módulos, reescribir pantallas, diseñar multi-institución ni purgar datos importados (queda pendiente).
Sería un fracaso congelar las funciones para hacerlo, que los candados se vuelvan listas de excepciones que crecen, o que un movimiento de tablas o de infraestructura tire producción durante una selección en vivo.

## De dónde sale

- **Auditoría del 10 de diciembre de 2026:** 346 hallazgos verificados sobre `develop`, y un diseño de optimización en 10 frentes que el dueño aprobó. Los frentes son: operación, repositorio y release, candados y capas, estándares de documentación, patrones, backend por módulo, frontend, base de datos, seguridad y continuidad de la migración del SII.
- **Dónde viven los documentos de detalle:** fuera del repositorio, por decisión del dueño. Aquí solo hay lo que el equipo necesita para ejecutar: tareas, criterios y orden. Los hallazgos se citan por id y nunca se describen.
- **Veredicto de arquitectura:** las capas actuales ya se cumplen (0 violaciones entre módulos, 0 ciclos, escrituras en Actions). Lo que falta es que algo las haga cumplir, partir lo grande y dejar de copiar. Por eso se eligió la opción A: capas lógicas con candados sobre las carpetas de hoy.

## Decisiones del dueño

| # | Decisión |
|---|---|
| D1 | Arquitectura A: capas lógicas con candados (Larastan, Deptrac y pruebas de arquitectura con excepciones que solo bajan) sobre las carpetas actuales; sin Clean Architecture completa (confirmado) |
| D2 | Trabajo intercalado por rieles, sin congelar funciones; lo urgente de operación primero (confirmado) |
| D3 | Segundo factor obligatorio para Administrador y Subdirección y opcional para jefes; a `main` solo por PR desde `develop` y sin sincronización de vuelta; la política de alta de cuentas no cambia en esta fase (confirmado) |
| D4 | El detalle explotable de seguridad vive fuera del repositorio público (confirmado) |
| D5 | La copia externa de respaldos es un mecanismo configurable y su destino lo define el ITCJ (confirmado) |
| D6 | Solo ITCJ; los valores institucionales pasan a configuración donde sea barato (confirmado) |
| D7 | Retención de `import_rows` y del crudo del SII: pendiente, sin purga (confirmado) |
| D8 | Planes sin bloques de código; decisiones de interfaz con maqueta HTML antes de construir; ramas por riel (`riel/<x>` sale de `develop`, PR de tarea con squash al riel, el riel entra a `develop` con merge commit); la suite completa solo corre en CI; TDD con Pest; Pint antes de cada commit; un PR por tarea de menos de 400 líneas netas (confirmado) |
| D9 | La aprobación obligatoria en `main` se enciende cuando el dueño nombre a la segunda persona que revisa. Lo demás del flujo de release se aplica ya: solo PR desde `develop`, merge commit, sin exigir rama al día, guardas y CI verde. REL-T8 se aplica con cero aprobaciones requeridas y la tarea de seguimiento REL-T8c la sube a una (confirmado, 10 de diciembre de 2026) |
| D10 | Alcance de este plan: la fase 11.1 detallada y lista para ejecutar, la 11.2 en filas con dependencias, la 11.3 y la 11.4 vagas, a planear al entrar (confirmado, 10 de diciembre de 2026) |

## Restricciones globales

Valen para toda tarea de esta fase, además de [CLAUDE.md](../../CLAUDE.md) y [CONTRIBUTING.md](../../CONTRIBUTING.md).

- **TDD con Pest** y Pint antes de cada commit. La suite completa corre solo en CI; en local, pruebas filtradas.
- **Un PR por tarea**, de menos de 400 líneas netas (los PR mecánicos de movimiento llevan etiqueta y se revisan por diferencia de archivos), con `Closes #<issue>`, revisión cruzada y CI verde.
- **Ramas:** `feature/<issue>-<slug>` sale de `riel/<riel>`; el PR de tarea va con squash al riel; el riel entra a `develop` con merge commit, uno a la vez y avisando. Nada de push directo a `develop` ni a `main`.
- **Commits** convencionales en inglés con el módulo como alcance y la referencia al final: `feat(core): ... (11.2.20, SEG-T11)`. En cambios de infraestructura o de documentación fuera de `app/Modules`, el alcance es el área (`deploy`, `ops`, `github`, `release`, `deps`, `design`); en los demás casos, el módulo.
- **Dependencias nuevas** solo con una nota en `docs/decisiones/` (regla dura 6); los rangos de ADR están reservados abajo.
- **Modelo de datos:** quien lo cambia actualiza `docs/dominio/modelo-de-datos.md` en el mismo PR. Las migraciones siguen expand/contract y no llevan datos literales.
- **Interfaz:** toda decisión visual pasa por una maqueta HTML en todos los tamaños antes de construir; DESIGN.md es la norma. Nunca diálogos nativos del navegador.
- **Seguridad en un repositorio público:** nada explotable, ninguna ruta local, nombre de persona, correo, secreto ni dato del servidor en commits, issues, PR ni documentos. El detalle de las tareas privadas vive en la carpeta privada del dueño.
- **Producción:** ningún release que reinicie infraestructura, mueva tablas o cambie las Actions de selección mientras haya turnos activos de una selección o un cierre de carga.
- **Documentos de fase:** al cerrar una tarea se marca su fila con el número de PR; la fase solo se cierra cuando todas sus tareas tienen PR mezclado en `develop` (regla dura 10).

## Cómo leer este archivo

- **Numeración `11.<fase>.<n>`:** 11.1.3 es la tercera tarea de la fase 11.1. La numeración sigue el orden de la tabla de rieles de cada fase. Las fases 11.3 y 11.4 no llevan número hasta que se planeen.
- **Columna Ref.:** el id de diseño de la tarea (OPR-T3, SEG-T11, BD-T1…). Es el id que cruza entre frentes y se cita en commits e issues. Los prefijos son OPR operación, REL repositorio y release, CAN candados, DOC documentación, PLA patrones, MOD backend por módulo, FRO frontend, BD base de datos, SEG seguridad y CON continuidad.
- **Tamaños:** S (menos de un día), M (de uno a tres días), L (más de tres; se parte en varios PR).
- **Estados** del proyecto: ⬜ pendiente, 🟨 en curso, ✅ terminada y en `develop`, 🟦 vaga, ⛔ bloqueada. Cada tarea nace ⬜ con su espacio para el número de PR.
- **Tareas privadas:** aparecen con título neutro y la frase «Detalle en la carpeta privada del dueño», sin pasos. Lo hace el dueño o quien él nombre; el seguimiento real vive fuera del repositorio.
- **Tareas de seguridad públicas:** se describen por el control que construyen, no por el hueco que cierran.
- **Ids retirados o duplicados:** manda la hoja de ruta del diseño. Valen CAN-T14, T15, T16, T17 y T19 en lugar de MOD-T01 a T04 y del modo estricto de BD-T21; SEG-T10 en lugar de CAN-T6 y T7; CAN-T18 en lugar de PLA-T6; SEG-T08a y SEG-T08b en lugar de SEG-T08; OPR-T14a y T14b, OPR-T17a y T17b en lugar de OPR-T14 y T17.

## Reglas de coordinación entre rieles

### Cola del desplegador

Solo `riel/operacion` modifica `docker/deployer/*`, `compose.prod.yaml`, `release.sh`, `switch.sh`, `stack.sh`, `prod-smoke.sh` y `ProductionStackTest`. Los PR de los demás frentes sobre esos archivos se arman en su riel y esperan turno, uno a la vez, trayendo `develop` antes de abrirse. Orden fijo:

1. OPR ola 0.
2. SEG-T01 parte C (11.1.22), que edita `stack.sh`, `switch.sh` y `ProductionStackTest`; si no hay turno al cierre de la fase 11.1, pasa al inicio de la 11.2.
3. OPR ola 1.
4. CON-T4, CON-T5 y CON-T21.
5. REL-T11 y REL-T13.
6. BD-T6, BD-T14, BD-T15 y BD-T16.

El escenario nuevo de `prod-smoke` de cada tarea va en un archivo nuevo de `.github/scripts/smoke/`.

### Archivos compartidos

- **`composer.json` y `composer.lock`:** REL-T4 primero; después Larastan y Deptrac (CAN-T1, CAN-T8). Dependabot excluye esas herramientas (REL-T3). Quien llega segundo trae `develop`.
- **`CLAUDE.md`:** orden de ediciones DOC-T1, CAN-T2, BD-T1, REL-T9, PLA-T1, DOC-T19; cada PR trae `develop` antes de abrirse.
- **`config/nexus.php`:** FRO-D12 (bandera del catálogo) y PLA-T3 (textos institucionales); un PR corto cada uno.
- **`config/database.php` y `database/schemas.php`:** solo `riel/esquemas`.
- **`.github/workflows/ci.yml`:** solo REL-T15 lo edita; todo flujo nuevo va en su archivo propio. Excepción: `riel/operacion` agrega rutas a la lista de `shellcheck` en 11.1.1 (OPR-T1) y 11.1.8 (OPR-T3), acordado en el issue; ningún otro cambio.
- **`CODEOWNERS` y reglas de rama:** REL-T6 y REL-T8; CAN-T29 solo agrega rutas del mecanismo.
- **Plantilla del PR de release:** la escribe REL-T9; las demás tareas agregan una casilla, no una plantilla.

### Ramas

Se sigue el modelo vigente. La vía a `main` es el PR `develop` a `main` con merge commit y sin sincronización de vuelta. Dependabot y las correcciones urgentes entran con PR directo a `develop` (excepción que documenta REL-T9 en `CLAUDE.md` §7). Un riel de las fases 11.3 y 11.4 entra a `develop` al cerrar cada ola, no una sola vez.
`riel/tutoriales` y `riel/os-sistemas` siguen abiertos: las tareas globales hacen cambios mínimos y traen su rama con merge.

### Rangos de ADR

0041 queda reservado para `riel/observabilidad` y 0042 ya existe (paquetes de datos). Rangos propuestos por frente: 0043 a 0049 operación, 0050 a 0054 gobierno y release, 0055 a 0059 candados y capas, 0060 a 0064 base de datos, 0065 a 0069 seguridad, 0070 a 0074 patrones, estándares y frontend, 0075 a 0079 continuidad. Se renumera al mezclar si hace falta;
el índice de ADR acepta huecos declarados.

### Calendario de ventanas

Un solo calendario en `docs/operacion/calendario-de-ventanas.md` (lo crea REL-T9) con cuatro tipos de ventana: liberación, reinicio de infraestructura autorizado, pausa de despliegues en selección y fechas prohibidas para movimientos de esquemas. La plantilla del PR de release lleva la lista de casillas y quien aprueba el PR a `main` las verifica.
Ningún frente crea un mecanismo propio de ventanas.

---

## Fase 11.1 — Operación y seguridad urgentes

**Estado:** 🟨 detallada, lista para ejecutar · **Ventana:** 10 de diciembre de 2026 a 5 de febrero de 2027 (8 semanas, con el receso de diciembre y enero); es la única fase de la optimización con prioridad sobre las funciones.

### Objetivo

- Que los respaldos de producción sobrevivan a la pérdida del servidor.
- Que `main` solo reciba PR desde `develop` y no pida sincronización de vuelta (D3 y D9).
- Aplicar las mejoras de seguridad de bajo costo.
- Dejar los primeros documentos al día para que los demás rieles trabajen sobre una base honesta.

Hoy hay una selección de Sistemas en curso (9 a 11 de diciembre): nada de esta fase libera ni reinicia infraestructura mientras haya turnos activos.

### Rieles y tareas en orden

Entre paréntesis, las tareas privadas. Cada riel sale de `develop`.

| Riel | Tareas en orden | Toca |
|---|---|---|
| `riel/operacion` | OPR-T1 (11.1.1), OPR-T9 (11.1.2), OPR-T24 (11.1.3), OPR-T23 (11.1.4), (OPR-T7, 11.1.5, privada), (OPR-T2, 11.1.6, privada), OPR-T6 (11.1.7), OPR-T3 (11.1.8), OPR-T17a (11.1.9) | `compose.prod.yaml`, `docker/deployer/*`, `release.sh`, `prod-smoke.sh`, `ProductionStackTest`, `docs/operacion/*` |
| `riel/gobierno-repo` | REL-T0 (11.1.10), REL-T1 (11.1.11), REL-T3 (11.1.12), REL-T4 (11.1.13), REL-T6 (11.1.14), REL-T7 (11.1.15), REL-T7b (11.1.16), REL-T2 (11.1.17), REL-T8 (11.1.18), REL-T8b (11.1.19), REL-T9 (11.1.20). REL-T8c es seguimiento permanente fuera del conteo (ver «Seguimiento permanente de D9») | `.github/*`, `CODEOWNERS`, `composer.*` (solo REL-T4), `CONTRIBUTING.md`, `CLAUDE.md` §7, `despliegue.md` (solo REL-T9) |
| `riel/seguridad` | SEG-T00 (11.1.21), SEG-T01 (11.1.22), SEG-T03a (11.1.23), SEG-T08a (11.1.24), SEG-T27 (11.1.25), SEG-T29 (11.1.26), SEG-T37 (11.1.27), SEG-T30 (11.1.28), SEG-T31 (11.1.29) | Core (eventos, acceso), vistas de avisos, exportes, `docs/operacion/seguridad` y `privacidad` |
| `riel/estandares` | DOC-T1 (11.1.30), DOC-T2 (11.1.31), DOC-T3 (11.1.32), DOC-T26 (11.1.33), (DOC-T5, 11.1.34, privada) | `CLAUDE.md`, `AGENTS.md`, `docs/*`, rama de estado de la documentación |
| `riel/candados` | CAN-T2 (11.1.35), CAN-T1 (11.1.36) | solo documentos en `docs/arquitectura`; la prueba de concepto no toca el repositorio |
| `riel/esquemas` | BD-T1 (11.1.37), BD-T20 (11.1.38) | `docs/arquitectura`, una migración de índice en Students |
| `riel/continuidad-sii` | CON-T2 (11.1.39) | `app/Modules/Imports` (comando `imports:migrate-sii`) |
| `riel/observabilidad` | OBS-C15 (11.1.40) | registros, identificador de petición |

Total: 40 tareas, más el seguimiento permanente REL-T8c, que queda fuera del conteo de cierre.

### Resumen de tareas

| N.º | Ref. | Tarea | Riel | Tamaño | Estado | PR |
|---|---|---|---|---|---|---|
| 11.1.1 | OPR-T1 | Comando `nexus diag` para medir el servidor | riel/operacion | S | ⬜ | — |
| 11.1.2 | OPR-T9 | Restaurar a una base temporal antes de intercambiar nombres en el runbook | riel/operacion | S | ⬜ | — |
| 11.1.3 | OPR-T24 | Plantilla de variables opcionales y candado de `.env.production.example` | riel/operacion | S | ⬜ | — |
| 11.1.4 | OPR-T23 | Guardia de reinicio de infraestructura y `nexus infra autorizar` | riel/operacion | M | ⬜ | — |
| 11.1.5 | OPR-T7 | Tarea operativa privada | riel/operacion | S | ⬜ | — |
| 11.1.6 | OPR-T2 | Medición operativa del servidor de producción | riel/operacion | S | ⬜ | — |
| 11.1.7 | OPR-T6 | Guardia de espacio, varias horas de volcado con carpeta intradía y recreación de `backup` | riel/operacion | M | ⬜ | — |
| 11.1.8 | OPR-T3 | Servicio `ops`: paquetes diario y semanal cifrados con age, manifiesto y verificación | riel/operacion | L | ⬜ | — |
| 11.1.9 | OPR-T17a | Certificado del ITCJ: montaje, fragmento importable, `nexus cert instalar` y `estado` | riel/operacion | M | ⬜ | — |
| 11.1.10 | REL-T0 | Sondear en un repositorio desechable las opciones de GitHub de que depende el flujo | riel/gobierno-repo | S | ⬜ | — |
| 11.1.11 | REL-T1 | Configurar las funciones de seguridad de GitHub gratuitas del repositorio público | riel/gobierno-repo | S | ⬜ | — |
| 11.1.12 | REL-T3 | Agregar Dependabot semanal para los seis ecosistemas con prueba de cobertura | riel/gobierno-repo | S | ⬜ | — |
| 11.1.13 | REL-T4 | Actualizar dependencias de PHP, medir los avisos restantes y tratarlos | riel/gobierno-repo | M | ⬜ | — |
| 11.1.14 | REL-T6 | Crear CODEOWNERS con las rutas sensibles y su prueba de cobertura | riel/gobierno-repo | S | ⬜ | — |
| 11.1.15 | REL-T7 | Crear `release-guard` y la guarda de forma como scripts con prueba | riel/gobierno-repo | M | ⬜ | — |
| 11.1.16 | REL-T7b | Crear el job `ventana-liberacion` y exigirlo en `develop` | riel/gobierno-repo | S | ⬜ | — |
| 11.1.17 | REL-T2 | Publicar `SECURITY.md`, el documento de gobierno y el script de verificación | riel/gobierno-repo | S | ⬜ | — |
| 11.1.18 | REL-T8 | Aplicar el ruleset de `main` sin bypass, retirar la protección clásica y quitar el rebase | riel/gobierno-repo | S | ⬜ | — |
| 11.1.19 | REL-T8b | Ensayar la reparación de `main` en un repositorio desechable | riel/gobierno-repo | S | ⬜ | — |
| 11.1.20 | REL-T9 | Reescribir la documentación del flujo y crear la plantilla del PR de release y el calendario de ventanas | riel/gobierno-repo | S | ⬜ | — |
| 11.1.21 | SEG-T00 | Maquetas de la interfaz de seguridad con elección del dueño | riel/seguridad | M | ⬜ | — |
| 11.1.22 | SEG-T01 | Validador de secretos de producción en modo aviso | riel/seguridad | M | ⬜ | — |
| 11.1.23 | SEG-T03a | Tabla, enum y registrador de eventos de seguridad | riel/seguridad | M | ⬜ | — |
| 11.1.24 | SEG-T08a | Normalización del texto de los avisos | riel/seguridad | M | ⬜ | — |
| 11.1.25 | SEG-T27 | Helper común de neutralización de fórmulas | riel/seguridad | S | ⬜ | — |
| 11.1.26 | SEG-T29 | El servidor ignora «Recordarme» sin quitar la casilla | riel/seguridad | S | ⬜ | — |
| 11.1.27 | SEG-T37 | Huella del texto de cada versión del aviso de privacidad | riel/seguridad | S | ⬜ | — |
| 11.1.28 | SEG-T30 | Inventario de datos personales y su candado | riel/seguridad | M | ⬜ | — |
| 11.1.29 | SEG-T31 | Procedimientos de derechos ARCO, vulneraciones, conservación y encargados | riel/seguridad | M | ⬜ | — |
| 11.1.30 | DOC-T1 | Llevar a develop las guías de agentes y la configuración de Boost | riel/estandares | S | ⬜ | — |
| 11.1.31 | DOC-T2 | Terminar y mezclar la rama de estado de la documentación | riel/estandares | S | ⬜ | — |
| 11.1.32 | DOC-T3 | Corregir contradicciones, rutas públicas y «suite local» | riel/estandares | M | ⬜ | — |
| 11.1.33 | DOC-T26 | Empaquetar localmente las fuentes y crear el aviso de terceros | riel/estandares | S | ⬜ | — |
| 11.1.34 | DOC-T5 | Tarea privada del dueño | riel/estandares | M | ⬜ | — |
| 11.1.35 | CAN-T2 | Documento de capas y API pública, y nota ADR de dependencias de desarrollo | riel/candados | S | ⬜ | — |
| 11.1.36 | CAN-T1 | Prueba de concepto de Larastan y Deptrac en rama desechable | riel/candados | M | ⬜ | — |
| 11.1.37 | BD-T1 | Estándar de base de datos y enmienda de ADR-0022 | riel/esquemas | M | ⬜ | — |
| 11.1.38 | BD-T20 | Índice del kárdex por periodo | riel/esquemas | S | ⬜ | — |
| 11.1.39 | CON-T2 | Candado de etapa en `imports:migrate-sii`: pasos permitidos y autorización por entorno | riel/continuidad-sii | M | ⬜ | — |
| 11.1.40 | OBS-C15 | Cerrar `riel/observabilidad` a `develop` (o descartarla con nota escrita) | riel/observabilidad | S | ✅ | [#976](https://github.com/Erne1357/nexus/pull/976) |

### Orden obligatorio entre rieles

- 11.1.30 (DOC-T1) antes de cualquier edición de `CLAUDE.md`.
- `riel/observabilidad` (cierre o descarte) y 11.1.22 (SEG-T01, partes A y B) antes de 11.1.23 (SEG-T03a).
- 11.1.13 (REL-T4) antes de cualquier PR que toque `composer.*`.
- 11.1.30 (DOC-T1), 11.1.35 (CAN-T2) y 11.1.37 (BD-T1) en `develop` antes de 11.1.20 (REL-T9), que edita `CLAUDE.md` después de ellas.
- 11.1.5 (OPR-T7, clave de cifrado) antes de activar 11.1.8 (OPR-T3) en producción.
- 11.1.1 (OPR-T1) antes de 11.1.6 (OPR-T2).
- 11.1.8 (OPR-T3, imagen del desplegador con las herramientas de cifrado) antes de 11.1.9 (OPR-T17a), que usa una de ellas.
- Orden de entrada a `develop` sugerido: `riel/estandares` primero y rápido (DOC-T1 el primer día), luego `riel/observabilidad`, `riel/candados` y `riel/esquemas` (por el orden de `CLAUDE.md`), y `riel/continuidad-sii` cuando esté lista. Cada riel trae `develop` antes de abrir su PR.
- D9: REL-T8 y REL-T9 ya no esperan a la segunda persona que revisa; solo REL-T8c espera, y es seguimiento permanente fuera del conteo de cierre de la fase.

### Qué puede ir en paralelo sin chocar

`riel/operacion`, `riel/gobierno-repo` (hasta REL-T9), `riel/seguridad`, `riel/continuidad-sii` y `riel/esquemas` tocan carpetas distintas. `riel/estandares` toca `CLAUDE.md` y documentos, así que se mezcla primero y rápido y los demás traen `develop` después.

### Ventanas cortas sin trabajo paralelo

- **REL-T4** (framework, Symfony, Fortify): dos días en que ningún otro riel cambie `composer.lock`.
- **OPR-T23 y OPR-T6 y los releases que cambien la definición de PostgreSQL, Valkey o Caddy:** reinicio de una hora fuera de turnos, con el despliegue en pausa y tras `nexus infra autorizar`. OPR-T17a (montaje de certificados) recrea Caddy una vez y el cambio del Dockerfile del desplegador en OPR-T3 lo recrea a él mismo: ambos van en liberaciones anunciadas.
- **REL-T8** (ruleset de `main`): un día sin PR de release abierto y sin sincronización pendiente. Antes, una liberación con el flujo viejo lleva a `main` el `CODEOWNERS` y las guardas. Se elimina la rama de sincronización.

### Criterios de salida

1. Producción genera un paquete diario y uno semanal cifrados; el manifiesto trae el listado del archivo e incluye la configuración cifrada, las fotos y el mapa, y la prueba lo confirma. Existe un volcado extra intradía y la guardia de espacio impide llenar el disco.
2. Las recetas manuales del runbook restauran primero a una base temporal (verificable con la prueba del runbook).
3. Un release que cambia postgres, valkey o caddy queda esperando `nexus infra autorizar` (escenario de `prod-smoke`).
4. `.env.production.example` pasa `check_env_keys` con todas las variables nuevas opcionales; hay prueba de candado.
5. `nexus diag` corrió en producción y su resultado está en la carpeta privada.
6. El certificado tiene carpeta propia, fragmento importable y `nexus cert instalar`.
7. GitHub: escaneo de secretos, protección de empujes y alertas activos; Dependabot semanal con prueba de cobertura; `composer audit` y `npm audit` (ambos dentro del contenedor) sin avisos alta o crítica alcanzables.
8. `main` solo recibe PR desde `develop`, con merge commit, code owner y guardas, con cero aprobaciones requeridas por D9; el primer release posterior no abre PR de vuelta. REL-T8c no cuenta para el cierre: es seguimiento permanente fuera de las fases (sección «Seguimiento permanente de D9»).
9. Los avisos pasan por un único punto de normalización de texto; el servidor ignora «Recordarme»; las exportaciones neutralizan fórmulas; los eventos de seguridad se registran.
10. `imports:migrate-sii` se niega fuera de la etapa autorizada (prueba).
11. `CLAUDE.md`, `AGENTS.md`, `ia-tooling.md` y `config/boost.php` están en `develop`, la rama de estado de documentación mezclada y las rutas locales fuera de los documentos públicos.
12. `riel/observabilidad` está en `develop` o descartada por escrito.

### Detalle por riel y tarea

El detalle para ejecutar cada tarea (archivos, pasos, aceptación y supuestos) vive en un archivo por riel:

| Riel | Archivo | Tareas |
|---|---|---|
| Operación | [11.1-operacion.md](fase-11/11.1-operacion.md) | 9 |
| Gobierno del repositorio y flujo de release | [11.1-gobierno-repo.md](fase-11/11.1-gobierno-repo.md) | 11 |
| Seguridad | [11.1-seguridad.md](fase-11/11.1-seguridad.md) | 9 |
| Estándares y documentación | [11.1-estandares.md](fase-11/11.1-estandares.md) | 5 |
| Candados, esquemas, continuidad con el SII y observabilidad | [11.1-candados-esquemas-sii.md](fase-11/11.1-candados-esquemas-sii.md) | 6 |

---

## Fase 11.2 — Candados con línea base, estándares, segundo factor y operación ola 1

**Estado:** ⬜ en filas; cada tarea se detalla al entrar a su riel.

### Objetivo y ventana

Que la deuda nueva ya no entre (candados que bloquean sin arreglar lo viejo), escribir las normas que sustituyen a las bitácoras, entregar el segundo factor de Administrador y Subdirección y terminar lo operativo de corto plazo: colas, restauración medida, PostgreSQL, Valkey y esquemas. Ventana:
del 18 de enero al 30 de abril de 2027 (15 semanas), traslapada dos semanas con la fase 11.1. La fase 11.2 está en filas: cada tarea se detalla (pasos, pruebas, archivos) al entrar a su riel. Cada fila lleva su número de plan 11.2.n, su estado y la columna de PR;
«(fase 11.1)» remite a las tareas de la fase 11.1. Desde D9, el flujo de release ya vigente (solo PR desde `develop`, merge commit, sin exigir rama al día, guardas y CI verde) se da por aplicado; la aprobación obligatoria en `main` se enciende cuando el dueño nombre a la segunda persona que revisa, y nada de esta fase depende de ello.
Los ids son los vigentes de la sección 1.2 de la hoja de ruta. Las tareas entre paréntesis en la hoja son privadas y aquí llevan título neutro.

Prioridad cuando falte capacidad: operación, acceso y repositorio; luego candados; luego lo demás. Ningún PR reinicia infraestructura, mueve tablas ni cambia las Actions de selección mientras haya turnos activos de una selección o un cierre de carga.

### Riel `riel/operacion` (ola 1), prioridad 1

Orden de las tareas: OPR-T4, T5, T14a, T16, T14b, T15, T10, T12, T18, T8, T17b. Las nuevas se ejecutan en la cola del desplegador (5.1 de la hoja).

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.1 | OPR-T4 | Envío externo de respaldos parametrizado y apagado por omisión | M | OPR-T3 (11.1.8) | Apagado no envía y el estado lo dice; modos carpeta y SSH envían, verifican por suma y reportan edad; la imagen de prueba queda anotada en el ADR. | ⬜ | — |
| 11.2.2 | OPR-T5 | Estado de respaldos, avisos y certificado en `nexus status` | M | OPR-T3 (11.1.8) | `nexus status` muestra respaldo, copia externa, espacio, simulacro, colas pausadas y certificado; el gancho de aviso se prueba con receptor simulado; `/health` solo marca `degraded`. | ⬜ | — |
| 11.2.3 | OPR-T14a | Colas `medium` y `heavy`: servicios, constante `QUEUE`, entornos locales | M | OPR-T3 (PR de compose) | Cada servicio atiende solo su cola y `/health` las reporta; scripts y `arquitectura.md` actualizados; un job largo en `medium` no retrasa un correo en `default`. | ⬜ | — |
| 11.2.4 | OPR-T16 | Candado: cada job declara cola coherente con su tiempo máximo | S | OPR-T14a | Prueba de arquitectura con línea base que solo baja; falla al agregar un job largo en `default` o sin `QUEUE`; entra antes de los PR de OPR-T14b. | ⬜ | — |
| 11.2.5 | OPR-T14b | Mover cada job a su cola, una línea por job y un PR por módulo | M | OPR-T14a (11.2.3), OPR-T16 (11.2.4) | Cada job declara `QUEUE` según OPR-D11; `SyncStudentAccountsJob` baja a 120 s y queda en `bulk`; la línea base de OPR-T16 llega a vacío. | ⬜ | — |
| 11.2.6 | OPR-T15 | Despliegue pausa, espera y recrea las colas `medium` y `heavy` con tope | M | OPR-T14a | Con un job simulado en curso, el desplegador pausa, espera, recrea y reanuda, también tras un fallo; vencido el tope recrea con aviso; escenario de `prod-smoke`. | ⬜ | — |
| 11.2.7 | OPR-T10 | Medir restauración completa con copia real de producción | S | OPR-T2 (11.1.6) | Tiempos de `-j` 1, 2 y 4 y de una transacción registrados en `respaldos.md`; el valor de `nexus restore` sale de ahí. Bloqueada por el dueño: persona y volcado. | ⬜ | — |
| 11.2.8 | OPR-T12 | PostgreSQL de producción: parámetros, `PGAPPNAME` y `pg_stat_statements` | M | OPR-T2, OPR-T23 (11.1.4) | `compose.prod.yaml` fija JIT apagado, `%a` en registros y la extensión; `prod-smoke` consulta la vista y un cambio de `PG_*` no recrea postgres sin autorización. | ⬜ | — |
| 11.2.9 | OPR-T18 | Valkey con tope de memoria, política y simulacro de caída | S | OPR-T2, OPR-T23 (11.1.4) | `maxmemory` y `volatile-lru` por variable con omisión; alerta al 70 %; `prod-smoke` detiene y recupera Valkey conservando sesiones y comprueba que encolar con memoria llena falla visible. | ⬜ | — |
| 11.2.10 | OPR-T8 | Simulacro semanal automático de restauración en `backup` | M | OPR-T6 (11.1.7) | Cada semana restaura el último volcado a `nexus_verify`, mide, compara conteos con banda y borra; sin espacio suficiente no corre y avisa. | ⬜ | — |
| 11.2.11 | OPR-T17b | Aviso de vencimiento del certificado a 30 y 14 días | S | OPR-T5, OPR-T17a (11.1.9) | `nexus status` y el check opcional de `/health` muestran el vencimiento; el aviso sale a 30 y a 14 días con receptor simulado. | ⬜ | — |

### Riel `riel/seguridad`, prioridad 1

Orden de las tareas: MOD-T36, SEG-T02, T03b, T04, T05a, T05b, T06, T07, T11, T10, T12, T14, T15a, T19, T15b, T16, T17a, T17b, (T20), (T22), T08b. MOD-T36 va primero y sin comportamiento nuevo (C2).

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.12 | MOD-T36 | Extraer la autenticación del provider de Fortify a una clase propia | M | Ninguna | `AuthenticateUser` con dependencias por constructor y pruebas de tiempo con reloj y caché falsos; las pruebas de acceso vigentes siguen verdes; movimiento puro. | ⬜ | — |
| 11.2.13 | SEG-T02 | Proxies y hosts de confianza configurables | S | `riel/observabilidad` resuelto (fase 11.1) | La confianza en proxies y hosts se define por configuración; una cabecera de reenvío no confiable se ignora (prueba). | ⬜ | — |
| 11.2.14 | SEG-T03b | Oyentes de acceso, poda y emisión desde el freno | M | SEG-T03a (11.1.23) | Acceso correcto, fallo, bloqueo y cierre dejan fila con red y agente; poda programada probada; ninguna escritura dentro del `Timebox`. | ⬜ | — |
| 11.2.15 | SEG-T04 | Denegaciones y bloqueos de Livewire como eventos de seguridad | S | SEG-T03a (11.1.23) | Un 403 de acción Livewire, una propiedad bloqueada alterada y un snapshot de otro usuario dejan evento; el snapshot ajeno responde 419. | ⬜ | — |
| 11.2.16 | SEG-T05a | Evaluador de alertas y notificación a Administradores | M | SEG-T03b | Cada regla inicial genera una campana al Administrador, deduplicada por hora; los umbrales salen de `config/security.php`. | ⬜ | — |
| 11.2.17 | SEG-T05b | Pestaña Seguridad, permiso y alta en la matriz | M | SEG-T05a, SEG-T00 (11.1.21) | La pestaña lista eventos con filtros solo con `core.security.view`; el permiso está en el registro y en `matrix.json`; prueba negativa de alcance. | ⬜ | — |
| 11.2.18 | SEG-T06 | Freno de intentos por usuario y red, y liberación | M | SEG-T03b, MOD-T36 | Freno de intentos por usuario y por red, con pruebas de aislamiento entre redes; el Administrador libera con bitácora. | ⬜ | — |
| 11.2.19 | SEG-T07 | Pausa del NIP por red | S | SEG-T03b | 300 fallos de NIP desde una red pausan solo esa red; el contador global alerta sin pausar; otra red sigue entrando. | ⬜ | — |
| 11.2.20 | SEG-T11 | Marco, guardia y atributo de autorización con prueba de Octane | M | CAN-T3 | Una Action marcada falla con 403 sin permiso y hereda en llamadas anidadas; dos peticiones seguidas no comparten confianza; regla de arquitectura del guardia. | ⬜ | — |
| 11.2.21 | SEG-T10 | Revisar y publicar las listas iniciales de candados de autorización | S | CAN-T3 | Cada entrada revisada antes de publicarse; las no confirmables se corrigen o van a la carpeta privada; el motivo público dice «revalidado en servidor». | ⬜ | — |
| 11.2.22 | SEG-T12 | Guardia en el lote A de Actions | M | SEG-T11 | Las Actions del lote A exigen la habilidad y cada una tiene prueba con y sin permiso; la lista coincide con la del diseño. | ⬜ | — |
| 11.2.23 | SEG-T14 | Reautenticación en acciones críticas | M | SEG-T11, SEG-T00 (11.1.21) | Cada acción de la lista pide contraseña pasados 10 minutos con `x-modal` y reintenta; una anidada hereda; tres fallos emiten evento. | ⬜ | — |
| 11.2.24 | SEG-T15a | Segundo factor: esquema, autenticación memorizada y rutas cerradas | M | SEG-T03a (11.1.23), REL-T4 (11.1.13), MOD-T36 | Con la función activa, el segundo factor no cambia el conteo de intentos ni los tiempos de respuesta; las rutas de Fortify que no se usan responden 404. | ⬜ | — |
| 11.2.25 | SEG-T19 | ADR del segundo factor y flujo documentado | S | SEG-T15a | Nuevo ADR que reabre el ADR-0004, flujo actualizado en `docs/proceso/flujos` y comentario de `config/fortify.php` corregido; avisa a REL-T4 que `passkeys` no se quita. | ⬜ | — |
| 11.2.26 | SEG-T15b | Segundo factor: reto, limitador y pantalla de acceso | M | SEG-T15a, SEG-T00 (11.1.21) | Quien tiene segundo factor entra desde la misma pantalla; `Login` ocurre tras el reto; el limitador por usuario cuenta fallos del reto; hay eventos de aciertos y fallos. | ⬜ | — |
| 11.2.27 | SEG-T16 | Segundo factor: inscripción y códigos con formularios planos | M | SEG-T15b, SEG-T14 | Un Administrador sin factor y con la exigencia encendida se inscribe completo (prueba de navegador); códigos visibles una vez, fuera de bitácora; desactivar con puesto obligado da 403. | ⬜ | — |
| 11.2.28 | SEG-T17a | Comando de emergencia del segundo factor | S | SEG-T16 | `core:two-factor-reset` restablece a un Administrador con motivo y operador declarado, deja evento y alerta; probado antes de encender la exigencia. | ⬜ | — |
| 11.2.29 | SEG-T17b | Segundo factor obligatorio con interruptor de servidor | M | SEG-T17a; pregunta de la fuente de hora | Apagada la variable nada se exige; encendida, Administrador o Subdirección sin factor recibe redirección o 403 salvo inscripción; la hora del servidor está confirmada. | ⬜ | — |
| 11.2.30 | SEG-T20 | Tarea privada de seguridad (privada) | M | SEG-T05a | Detalle en la carpeta privada del dueño. | ⬜ | — |
| 11.2.31 | SEG-T22 | Documentos privados de seguridad (privada) | S | SEG-T05a, SEG-T17a | Detalle en la carpeta privada del dueño. | ⬜ | — |
| 11.2.32 | SEG-T08b | Unificar el escape de los avisos por módulo y dejar un candado | M | FRO-T01 | Un candado automático impide el escape manual en los avisos, un PR corto por módulo mezclado de inmediato; los avisos se muestran como texto; el candado parte de la medición. | ⬜ | — |

### Riel `riel/candados`, prioridad 1

Orden de las tareas: CAN-T3, T29, T4, T5, T10, T8, T14, T15, T17, T19. CAN-T1 (prueba de concepto, fase 11.1) precede a CAN-T8 y CAN-T10.

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.33 | CAN-T3 | Índice AST, línea base única, guardia por conjuntos y workflow de análisis | L | Ninguna (CAN-T1 y CAN-T2 de fase 11.1) | `CodeIndex` y `Baseline` con pruebas propias; `analisis.yml` con job `baseline`; falla un PR que agrega una entrada; pasa un renombre; la etiqueta solo vale puesta por un aprobador. | ⬜ | — |
| 11.2.34 | CAN-T29 | Rutas del mecanismo en CODEOWNERS y reglas de rama para las listas | S | CAN-T3; REL-T6 (11.1.14); REL-T8 (11.1.18) | `CODEOWNERS` cubre guardia, workflows, `CodeIndex`, `Baseline` y la lista de aprobadores; las reglas de `develop` y `main` exigen el check `baseline`; decisión para `riel/*` registrada. | ⬜ | — |
| 11.2.35 | CAN-T4 | Candados baratos: carpeta nueva, alias Blade y códigos de modalidad | S | CAN-T2 (11.1.35), CAN-T3 | Fallan carpeta nueva sin capa asignada, `<x-staffing::…>` no permitido y `code ===` de modalidad o campus; clase nueva de prueba registrada en `shards.json`. | ⬜ | — |
| 11.2.36 | CAN-T5 | Candado de estado estático mutable y singletons bajo Octane | S | CAN-T3 | Falla una propiedad estática mutable o un singleton nuevos; la lista inicial se recalcula con motivo por entrada. | ⬜ | — |
| 11.2.37 | CAN-T10 | Deptrac de aristas de módulos con las 51 declaradas | M | CAN-T1 y CAN-T2 (11.1.35), CAN-T3 | `deptrac/modulos.yaml` con 51 aristas; falla una arista nueva; línea base vacía o la que midió CAN-T1; job `deptrac` en `analisis.yml`. | ⬜ | — |
| 11.2.38 | CAN-T8 | Larastan en CI con línea base por módulo, informativo | M | CAN-T1 y CAN-T2 (11.1.35), CAN-T3 | Job `larastan` en `analisis.yml` con bases por módulo; falla con un error nuevo; versión exacta, exclusión de Dependabot y tiempo y caché registrados. | ⬜ | — |
| 11.2.39 | CAN-T14 | Candado de escrituras fuera de Actions | S–M | CAN-T3 | Techo 0 en Presentación, Queries, Policies, Rules y Modelos tras su tarea de salida; Jobs y Console con lista cerrada y motivo; detección por árbol sintáctico. | ⬜ | — |
| 11.2.40 | CAN-T15 | Candado de lecturas Eloquent en componentes | S–M | CAN-T3 | Línea base por módulo que solo baja; Blade con techo 0; sin consultas nuevas en componentes Livewire. | ⬜ | — |
| 11.2.41 | CAN-T17 | Candado de tamaño de componentes con la política MOD-D4 | S–M | CAN-T3 | Falla un componente sobre su tope registrado (500, meta 400) o un método de más de 60 líneas; subir tope exige la etiqueta `sube-tope`. | ⬜ | — |
| 11.2.42 | CAN-T19 | Modo estricto de modelos solo en pruebas | S–M | CAN-T3 | Activo únicamente con `APP_ENV=testing`, un informe por proceso; producción intacta; sin registro de consultas repetidas fuera de pruebas. | ⬜ | — |

### Riel `riel/gobierno-repo`, prioridad 2

Orden de las tareas: REL-T5, T5a, (T5b), T10, (T17). Comparte `composer.*` con CAN-T8 y CAN-T10 (REL-T4 primero).

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.43 | REL-T5 | Auditar composer y npm en `seguridad.yml` con corrida semanal | M | REL-T4 (11.1.13) | El job falla con un aviso alto simulado en un cambio de bloqueo y no corre en PR sin cambio; la corrida semanal abre un issue con ids. | ⬜ | — |
| 11.2.44 | REL-T5a | Agregar gitleaks por rutas, línea base redactada y su ADR | M | REL-T5 | Falla con un secreto de prueba en cualquier ruta y con un RFC de prueba en `tests/Fixtures/`; no falla en `tests/` ordinario; ADR escrito. | ⬜ | — |
| 11.2.45 | REL-T5b | Tarea privada del repositorio (privada) | S | REL-T5a | Detalle en la carpeta privada del dueño. | ⬜ | — |
| 11.2.46 | REL-T10 | Endurecer el ambiente production del despliegue y atestar las imágenes | S | REL-T8 (fase 11.1) | Política de ramas del ambiente production; las imágenes tienen atestación consultable. | ⬜ | — |
| 11.2.47 | REL-T17 | Documento privado para el dueño (privada) | S | Ninguna | Detalle en la carpeta privada del dueño. | ⬜ | — |

### Riel `riel/estandares`, prioridad 2

Orden de las tareas: DOC-T4, T6, T7, T8, T9, T10, T11, T23, T19.

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.48 | DOC-T4 | Mapa de documentos, matriz de dueños y norma de documentación | S | DOC-T1 (11.1.30) | `docs/README.md` con la matriz y la tabla público o privado; `estandares/README.md` con el índice por frente; `estandares/documentacion.md` con las STD-DOC. | ⬜ | — |
| 11.2.49 | DOC-T6 | `docs-check` v1: rutas, enlaces, tamaños, IP y correos con línea base | M | DOC-T3 (11.1.32) | Job `docs` sin Docker que termina en menos de 30 s y entra a los checks requeridos; romper una ruta o añadir una IP lo hace fallar. | ⬜ | — |
| 11.2.50 | DOC-T7 | ADR de herramientas instaladas y correcciones de ADR-0002, 0013 y 0019 | M | Ninguna | ADR con tabla de `pao`, `pail`, `multiplex` y `laravel-lang`; ADR-0013 marcada reemplazada en lo de red; 0002 y 0019 corregidas; huecos y reserva 0041 declarados. | ⬜ | — |
| 11.2.51 | DOC-T8 | ADR de alcance ITCJ y de detalle de seguridad fuera del repositorio | S | DOC-T7 | Dos ADR mezclados sin detalle explotable: uno sobre una institución con varios campus y valores a configuración, otro sobre qué es público y privado. | ⬜ | — |
| 11.2.52 | DOC-T9 | Norma de backend y modelos | M | DOC-T4, CAN-T2 (11.1.35) | `backend.md` con índice, reglas STD-BE y STD-MO; cada candado cita su tarea CAN o «existe»; enlaza `capas.md` sin copiarla. | ⬜ | — |
| 11.2.53 | DOC-T10 | Norma de pruebas que sustituye a `testing.md` | M | DOC-T4 | `pruebas.md` con STD-PR; historia de mediciones en `archivo/`; enlaces a `capacidad.md` y a la plantilla de PR; `testing.md` queda como puntero hasta DOC-T19. | ⬜ | — |
| 11.2.54 | DOC-T11 | Índice de normas con los frentes dueños | S | DOC-T9, DOC-T10 | `estandares/README.md` enlaza la norma de cada frente con su estado (existe, en cola) sin copiar reglas. | ⬜ | — |
| 11.2.55 | DOC-T23 | Política de planes de agente y retiro de `docs/superpowers` | S | DOC-T4 | La carpeta no queda versionada; `.gitignore` e `ia-tooling.md` dicen dónde van los planes; los dos enlaces rotos se corrigen; destino de los tres planes decidido. | ⬜ | — |
| 11.2.56 | DOC-T19 | Reescribir `CLAUDE.md`, cabecera de `AGENTS.md` y plantilla de PR | M | DOC-T9 a DOC-T11, PLA-T1; CAN-T2, BD-T1, REL-T9 (11.1.20) | `CLAUDE.md` de 100 líneas o menos con enlaces; plantilla con «CI verde» y casillas de seguridad, documentación y datos; defectos de la skill entregados a PLA-T1. | ⬜ | — |

### Riel `riel/patrones`, prioridad 2

Orden de las tareas: PLA-T1, T2, T4. PLA-T1 edita `CLAUDE.md` antes de DOC-T19.

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.57 | PLA-T1 | Documento de patrones; `CLAUDE.md`, arquitectura y skill de módulos | M | CAN-T2 y BD-T1 (fase 11.1) | `docs/arquitectura/patrones.md` describe los seis patrones, `ViewModels/` y los pasos de puesto y de módulo nuevo; `CLAUDE.md` §4 y `arquitectura.md` lo enlazan; skill actualizada. | ⬜ | — |
| 11.2.58 | PLA-T2 | ADR de principios de plataforma y Persona en estado Propuesta | S | Ninguna | Un solo archivo en `docs/decisiones/` con el siguiente número libre al abrir el PR; Persona con opciones, disparador y datos por reunir. | ⬜ | — |
| 11.2.59 | PLA-T4 | Prueba del CHECK de puestos contra el enum | S | Ninguna | La prueba compara el CHECK con `Role::cases()` y falla si difieren; los pasos de alta quedan documentados en `patrones.md`. | ⬜ | — |

### Riel `riel/esquemas`, prioridad 2

Orden de las tareas: BD-T2, T3, T4, T5, T19.

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.60 | BD-T2 | Entrega R1: registro de esquemas, `search_path` ancho, 13 esquemas, candado mínimo | M | BD-T1 (fase 11.1); OPR-T3 y OPR-T6 verificados; enmienda de ADR-0022 aceptada | `schemas.php` lo lee `database.php`; la prueba afirma `public` primero y 13 esquemas; `Schema::create` sin esquema nuevo falla; zona desde `app.timezone`. | ⬜ | — |
| 11.2.61 | BD-T3 | Ayudante de existencia de tablas y candado en app y migraciones | M | BD-T2 | `TermCodesInDataQuery` usa el ayudante y sigue viendo tablas movidas; la prueba estática rechaza `hasTable` sin esquema y datos literales en migraciones. | ⬜ | — |
| 11.2.62 | BD-T4 | Crear `CatalogInspector`, `db:audit` y pruebas de catálogo sobre `pg_catalog` | M | BD-T2 | `db:audit` corre en CI y en copia; falla si una tabla nace en `public`, sin llave primaria, sin comentario o con timestamp sin zona; lee solo `pg_catalog`. | ⬜ | — |
| 11.2.63 | BD-T5 | Crear `SchemaMover` y guion de ensayo; el escáner acepta `SET SCHEMA` solo con él | M | BD-T2 | Mueve tablas y funciones; `migrate:fresh` repetido pasa sin funciones duplicadas; el guion de ensayo está documentado; el escáner rechaza `SET SCHEMA` suelto. | ⬜ | — |
| 11.2.64 | BD-T19 | Candado de llave foránea sin índice y criterio de indexado | S | BD-T4 | La prueba falla con una llave foránea nueva sin índice; la lista de 124 queda congelada; la auditoría está exenta; el criterio queda escrito en el estándar. | ⬜ | — |

### Riel `riel/continuidad-sii`, prioridad 2

Orden de las tareas: CON-T1, T3, T6, T17, T4 (turno en la cola del desplegador, tras OPR-T15), T5, T21, T22, (T23), T11, T12, T13.

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.65 | CON-T1 | Escribir `continuidad.md`: objetivos por etapa, guardia de selección y apagado forzado | S | Ninguna | Trae la tabla de objetivos como supuestos, el procedimiento de guardia, el apagado forzado y enlaces a `respaldos.md`; sin ubicaciones ni custodios. | ⬜ | — |
| 11.2.66 | CON-T3 | Modo `solo_mapas` para organigrama, carreras y materias | M | CON-T2 (11.1.39) | Con la etapa actual, alumnos, kárdex, cuentas y verificación terminan bien y los catálogos conservan conteo y huella; con diferencia de catálogo la corrida se detiene sin escribir. | ⬜ | — |
| 11.2.67 | CON-T6 | Matriz de dueño aprobada y los 11 pendientes del corte como issues | S | Ninguna | `corte-sii.md` con la matriz aprobada y fecha; cada pendiente de `migracion-sii.md` tiene issue con responsable. | ⬜ | — |
| 11.2.68 | CON-T17 | Prueba de concurrencia real al elegir un grupo con procesos en paralelo | M | Ninguna | Diez procesos eligen el último grupo libre: un ganador, nueve rechazos con el mensaje esperado, cero deadlocks sin traducir; corre en `concurrencia.yml`. | ⬜ | — |
| 11.2.69 | CON-T4 | Pausa de despliegues con una entrada por dueño | M | OPR-T15 (turno en la cola del desplegador) | Dos dueños pausan; quitar uno deja la pausa; el archivo `paused` viejo se lee como «manual»; `nexus status` muestra los dueños. | ⬜ | — |
| 11.2.70 | CON-T5 | `nexus datos sii`: pausa, respaldo, contenedor desacoplado, candado y reanudación | L | CON-T2, CON-T3, CON-T4 | Matar la sesión SSH no detiene la corrida; un despliegue forzado no la mata; dos corridas se rechazan; la pausa se levanta al terminar; una ventana abierta sigue en pausa. | ⬜ | — |
| 11.2.71 | CON-T21 | `nexus ventana abrir` y `cerrar`: pausa con dueño y volcados frecuentes | M | CON-T4, OPR-T3, OPR-T6 | Abierta: un volcado cifrado por hora (o el valor del parámetro), retención de 24, comprobación de espacio y pausa visible; al cerrar vuelve el horario diario. | ⬜ | — |
| 11.2.72 | CON-T22 | `entorno-local.sh` acepta el paquete cifrado y lo descifra | S | OPR-T3 (11.1.8) | Con un paquete de prueba cifrado el script restaura en los entornos locales de pruebas y espejo; sin clave falla con mensaje. | ⬜ | — |
| 11.2.73 | CON-T23 | Inventario privado (privada) | S | OPR-T7 (11.1.5) | Detalle en la carpeta privada del dueño. | ⬜ | — |
| 11.2.74 | CON-T11 | Registro de chequeos de `/health` por módulo en Core | M | Contrato `Check` público (primer paso de la tarea, C13) | Un módulo registra su chequeo por etiqueta sin que Core lo conozca; el costo de los chequeos existentes no cambia; prueba de arquitectura. | ⬜ | — |
| 11.2.75 | CON-T12 | Chequeo del reloj de la selección y valor de caché del planificador | M | CON-T11 | Con selección viva y tres minutos de atraso `/health` dice degradado con el atraso; con cero selecciones vivas el chequeo hace cero consultas. | ⬜ | — |
| 11.2.76 | CON-T13 | `estado.json` cada minuto y su envío con el canal de la copia externa | M | OPR-T4, OPR-T5 | Trae salud, respaldos y dueños de pausa sin datos personales; en `prod-smoke` con destino simulado llega y envejece al parar el agente. | ⬜ | — |

### Riel `riel/ui-componentes`, prioridad 3

Orden de las tareas: FRO-T05, T06, T01 (en coordinación con SEG-T08b), T02, T04, T20, T15, T07, T08, T12, T41. Las decisiones de interfaz parten de la maqueta HTML aprobada (FRO-T05).

| N.º | Ref. | Tarea | Tamaño | Depende de | Aceptación | Estado | PR |
|---|---|---|---|---|---|---|---|
| 11.2.77 | FRO-T05 | Maquetas HTML de la ronda 1 de componentes y estados | M | Ninguna | Maquetas a 390, 768 y 1440 px, en claro y oscuro, de los nueve puntos del diseño; aprobación del dueño comentada en el issue. | ⬜ | — |
| 11.2.78 | FRO-T06 | Tokens tipográficos y anchos de drawer en `app.css` | S | Ninguna | Utilidades con los valores de `DESIGN.md`; compilar no cambia ninguna captura; pruebas de contraste y de arquitectura verdes. | ⬜ | — |
| 11.2.79 | FRO-T01 | Aviso propio `x-core::toast` como texto, anunciado y persistente | M | FRO-T05, SEG-T08a (11.1.24) | Un aviso se muestra siempre como texto; sobrevive a `wire:navigate`; el error dura hasta cerrarse o 15 s; la región viva anuncia. | ⬜ | — |
| 11.2.80 | FRO-T02 | Prueba genérica de que los avisos se pintan como texto | S | FRO-T01 | Una prueba de navegador con marcado genérico verifica texto literal y una sola codificación; no nombra llamadas ni campos; entra con el arreglo ya en producción. | ⬜ | — |
| 11.2.81 | FRO-T04 | Realce global de errores de campo enlazados y foco al primero | M | Ninguna | Con error de validación el campo tiene `aria-invalid` y descripción enlazada, y el foco va al primero; axe sin fallas en un formulario. | ⬜ | — |
| 11.2.82 | FRO-T20 | Verificar axe y probarlo en 10 a 15 pantallas, en claro y oscuro | M | Ninguna | `window.axe` confirmado; pantallas clave con `assertAccessible` en ambos temas y datos sembrados; archivo de excepciones por regla y pantalla. | ⬜ | — |
| 11.2.83 | FRO-T15 | Extender `Baseline` con campo de cuenta y lector de Blade común | S | CAN-T3 | Las reglas por número guardan una cuenta que no sube sin pasar por la guardia de CI; una regla de ejemplo falla al agregar o dejar obsoleta una entrada. | ⬜ | — |
| 11.2.84 | FRO-T07 | Componente `x-core::drawer-panel` con cierre diferido opcional | M | FRO-T05, FRO-T06 | Prueba de Livewire abrir, cerrar y reabrir con estado limpio; con `defer-close` cerrar no genera petición; el foco vuelve al disparador; entrada en la página viva. | ⬜ | — |
| 11.2.85 | FRO-T08 | Componente `x-core::page-header` | S | FRO-T05, FRO-T06 | Renderiza `<h1>` de 26/30 px con insignias y acciones, sin consultas; una pantalla migrada sin diferencia salvo las normadas por la maqueta. | ⬜ | — |
| 11.2.86 | FRO-T12 | Componente `x-core::catalog-table` con marco, pie y tarjetas móviles | M | FRO-T05, FRO-T06 | Exige `caption` y `scope="col"`; región desplazable enfocable; pie con rango; una pantalla de catálogo migrada sin diferencia visual. | ⬜ | — |
| 11.2.87 | FRO-T41 | Revisión visual y de axe de las pantallas de segundo factor | S | FRO-T05, FRO-T20, SEG-T15b, SEG-T16 | Las pantallas de reto, alta con QR y códigos siguen la maqueta aprobada, pasan axe en claro y oscuro y se operan con teclado. | ⬜ | — |

### Dependencias que cruzan rieles

- CAN-T1 (prueba de concepto, fase 11.1) antes de CAN-T8 y CAN-T10. CAN-T3 antes de todo lo que cita `CodeIndex` o `Baseline`: SEG-T10, SEG-T11, FRO-T15 y PLA-T3.
- MOD-T36 y REL-T4 antes de SEG-T15a. OPR-T3 antes de CON-T21 y CON-T22. OPR-T4 y OPR-T5 antes de CON-T13.
- CAN-T2 y BD-T1 (fase 11.1) antes de PLA-T1; REL-T9 (11.1.20) antes de DOC-T19; PLA-T1 antes de DOC-T19.
- FRO-T05 (maquetas) antes de FRO-T01, T07, T08 y T12; FRO-T01 antes de SEG-T08b. FRO-T41 después de SEG-T15b y SEG-T16.
- BD-T2 y BD-T3 solo cuando el respaldo cifrado ya esté verificado (OPR-T3 y OPR-T6) y la enmienda de ADR-0022 aceptada.
- OPR-T14b antes que cualquier refactor de jobs de la fase 11.3 (C11).
- CAN-T14, T15 y T17 antes de abrir cualquier riel de refactor de la fase 11.3.
- Cola del desplegador (solo `riel/operacion` modifica sus archivos): OPR ola 1, CON-T4, CON-T5 y CON-T21, REL-T11 y REL-T13, BD-T6 y BD-T14 a T16, uno a la vez y trayendo `develop` antes de abrir el PR.
- Archivos compartidos: `composer.*` (REL-T4 primero, luego CAN-T8 y CAN-T10), `CLAUDE.md` (DOC-T1, CAN-T2, BD-T1, REL-T9, PLA-T1, DOC-T19), `config/database.php` solo `riel/esquemas`, `ci.yml` solo REL-T15.
- Roces que se resuelven con orden: SEG-T08b y FRO-T01 comparten el concern de avisos y SEG-T08b va por módulo, un PR corto cada uno. `riel/tutoriales` y `riel/os-sistemas` siguen abiertos: las tareas globales hacen cambios mínimos y traen su rama con merge.

### Ventanas sin trabajo paralelo

- BD-T2 (entrega R1 de esquemas): una hora con el desplegador en pausa y respaldo fresco.
- SEG-T17b (encender la exigencia del segundo factor): variable del servidor que cambia el dueño, en ventana anunciada y con el comando de emergencia probado.
- CAN-T3 entra a `develop` con un PR de línea base inicial; mientras se mezcla, ningún otro PR de excepciones.
- OPR-T14a y OPR-T15 (nuevas colas y flujo de pausa del despliegue): reinicio del worker fuera de turnos.

### Preguntas del dueño antes de la fase 11.2 y supuesto vigente

| Pregunta | Supuesto si no responde | Bloquea |
|---|---|---|
| Larastan y Deptrac como dependencias de desarrollo con ADR | Sí; sin aprobación solo corre CAN-T1 | CAN-T8, CAN-T10 |
| Aprobadores de crecimientos de línea base; check `baseline` requerido solo en `develop` y `main` | El dueño y quien designe; aviso en `riel/*` | CAN-T3, CAN-T29 |
| Enmendar ADR-0022 para poner `public` primero en el `search_path` | Sí | BD-T2 |
| Fuente de hora sincronizada para el segundo factor y procedimiento de recuperación del acceso administrativo | Definida fuera del repositorio; SEG-T17b no se enciende sin ella | Encender el segundo factor |
| La clave de la aplicación dentro del paquete cifrado; restablecer el factor de un Administrador solo por comando del servidor | Sí a ambas, con la custodia definida fuera del repositorio | SEG-T17a, SEG-T24 |
| Variación condicionada de una tarea privada (ver la carpeta privada del dueño) | No se construye (SEG-T20b) | SEG-T20b |
| RPO y RTO por etapa y canal de aviso de respaldo viejo o disco lleno | RPO 24 h con volcados cada 4 h en ventanas; RTO 8 h; aviso por registro y `nexus status` | OPR-T6, T8, T17b, CON-T14 |
| Matriz de dueño del dato y fecha de congelamiento del SII para catálogos | Ningún paso por decidir corre; solo `solo_mapas` | CON-T6, T7, T9, T10 |
| Las 21 aristas que el mapa no dibuja | Legítimas, marcadas para revisar | CAN-T10, CAN-T12 |
| Navegadores y meta de accesibilidad | Chrome, Edge, Firefox de los últimos dos años y Safari 16; WCAG 2.1 AA | FRO-T20, FRO-T21 |
| Borde de campo a 3:1 y aviso de error que dura hasta cerrarse | Solo si la maqueta aprobada lo incluye | FRO-T05, FRO-T23 |
| Servicios Escolares fuera del segundo factor obligatorio; las dependencias con avisos se tratan en REL-T4 | Sí a ambas, con excepción máxima de 30 días renovable | SEG-T15a, REL-T4 |

### Criterios de salida

1. La guardia de línea base está requerida en `develop` y `main`; un PR de prueba que agrega una excepción es rechazado; Larastan corre informativo por módulo; Deptrac de aristas es bloqueante con las 51 aristas declaradas; existen candados de escrituras, lecturas y tamaño.
2. `docs-check` corre en su job y está entre los checks requeridos; `CLAUDE.md` tiene 100 líneas o menos; el índice de normas enlaza a cada frente dueño; las normas de backend, modelos, pruebas y documentación están en `develop`.
3. El segundo factor funciona para Administrador y Subdirección (inscripción, reto, códigos, reautenticación, comando de emergencia) con el interruptor probado; la exigencia se enciende cuando el dueño lo decide y está respondida la pregunta de la fuente de hora.
4. La pestaña de seguridad y la alerta a Administradores operan; el freno por usuario y por red está activo; el escape de los avisos está unificado y vigilado.
5. Las colas `default`/`bulk`, `medium` y `heavy` están activas; cada job está en su cola con el candado de OPR-T16; el despliegue pausa y reanuda las colas largas.
6. La restauración completa con copia real de producción se midió (OPR-T10) y su tiempo está en la carpeta privada; el simulacro semanal corre; Valkey tiene tope de memoria y política; PostgreSQL de producción tiene parámetros, `application_name` y `pg_stat_statements`.
7. Los 13 esquemas existen; `db:audit` corre en CI; ninguna tabla nueva nace en `public` sin registro.
8. `nexus status` muestra frescura del último respaldo y días al vencimiento del certificado; `/health` expone el reloj de la selección; el aviso a 30 y 14 días del certificado funciona.
9. El aviso propio se anuncia a lectores de pantalla; axe se probó en 10 a 15 pantallas en claro y oscuro; REL-T10 endureció el ambiente de producción.

Nota por D9: ningún criterio de esta fase espera la aprobación obligatoria en `main`; la tarea de seguimiento para subir el ruleset a una aprobación queda abierta hasta que el dueño nombre al segundo revisor.

---

## Fases 11.3 y 11.4 (vagas)

Estado de ambas fases: 🟦 vagas. Este documento es el punto de partida para la sesión de planeación de cada una, no un plan ejecutable.

> **Aviso para todos los rieles y sesiones:** nadie implementa nada de las fases 11.3 y 11.4 sin que antes se haga una sesión de planeación que las detalle (tareas con criterios de aceptación, asignación a rieles, fechas por módulo, dependencias confirmadas y preguntas del dueño contestadas). Las filas de abajo son la asignación de partida de la hoja de ruta, con ids de diseño y sin número de plan; el número de plan (11.3.n y 11.4.n) se asigna en la sesión de planeación, y las tareas «al tocar» de la fase 11.4 no lo reciben hasta que se toman.

Convenciones que valen en las dos fases (decisiones D1 a D10 del dueño): capas lógicas con candados sobre las carpetas actuales; trabajo intercalado con las funciones de R2 y R3 sin congelarlas; ramas `riel/<x>` que salen de `develop`, PR de tarea con squash al riel y entrada del riel a `develop` con merge commit;
un PR por tarea de menos de 400 líneas netas (salvo PR mecánicos de movimiento con etiqueta); TDD con Pest; Pint antes de cada commit; la suite completa solo corre en CI; planes sin bloques de código y decisiones de interfaz con maqueta HTML antes de construir. Las tareas privadas aparecen con título neutro y su detalle vive en la carpeta privada del dueño;
en el tablero público solo llevan una fila neutra.

---

## Fase 11.3 — Refactores por módulo, frontend, esquemas y operación madura

**Estado:** 🟦 vaga

**Objetivo.** Reducir la deuda medida módulo por módulo, junto a las funciones y con la línea base de los candados bajando; terminar el catálogo de componentes y adoptarlo dentro de cada refactor; mover las tablas a su esquema de módulo y dejar a la aplicación con un rol de privilegios mínimos; y dejar la operación lista para R3 (restauración general, simulacro humano, ensayo de reconstrucción).

**Ventana estimada.** Del 3 de mayo al 29 de octubre de 2027 (26 semanas), suponiendo que la optimización recibe la mitad de la capacidad de dos o tres sesiones en paralelo. Si las funciones tienen prioridad, las fechas se recorren; el orden y las dependencias no cambian. Cada riel entra a `develop` al cerrar cada ola, no una sola vez al final.

### Rieles (asignación de partida)

Las tareas van en el orden en que se proponen dentro de cada riel. Entre paréntesis, las opcionales. Las marcadas «(privada)» se registran con título neutro; su detalle está en la carpeta privada del dueño.

| Riel | Tareas (ids de diseño) |
|---|---|
| `riel/operacion` (ola 2) | OPR-T11, OPR-T13, OPR-T19, OPR-T20, OPR-T21, (OPR-T22, privada) |
| `riel/candados` (ola 2) | CAN-T16, CAN-T18, CAN-T12, CAN-T13, CAN-T25, CAN-T27, CAN-T28, CAN-T22, CAN-T9, CAN-T20 |
| `riel/esquemas` | BD-T6, BD-T7, BD-T8, BD-T9, PLA-T8, PLA-T9, PLA-T10, BD-T23, BD-T24, BD-T25 |
| `riel/roles-bd` | BD-T11, BD-T12, BD-T14, BD-T15, BD-T16, BD-T13, (BD-T17, privada), (BD-T18, privada) |
| `riel/seguridad` (ola 2) | SEG-T13, SEG-T18, SEG-T21, SEG-T25, SEG-T26, SEG-T28, SEG-T29b, SEG-T32, SEG-T33, SEG-T34, (SEG-T35, privada), SEG-T01b |
| `riel/docs-partir` | DOC-T13, DOC-T12, DOC-T14, DOC-T15, DOC-T17, DOC-T16, DOC-T24, DOC-T25, DOC-T20, (DOC-T21, privada), DOC-T22 |
| `riel/gobierno-repo` | REL-T15, REL-T12, (REL-T14, privada), REL-T5c |
| `riel/ui-componentes` | FRO-T09, FRO-T10, FRO-T11, FRO-T13, FRO-T14, FRO-T16, FRO-T17, FRO-T18, FRO-T19, FRO-T23, FRO-T24, FRO-T25, FRO-T26, FRO-T03, FRO-T22, FRO-T36, FRO-T37, FRO-T21, FRO-T34, FRO-T42, FRO-T43 |
| `riel/refactor-core` | PLA-T7, MOD-T10, MOD-T11, PLA-T5, MOD-T13, MOD-T14, MOD-T16, MOD-T35, MOD-T34, MOD-T23, FRO-T27, PLA-T3 |
| `riel/refactor-carga` | MOD-T33, MOD-T30, MOD-T31, MOD-T21a, FRO-T29 |
| `riel/refactor-validacion` | MOD-T40, MOD-T41, MOD-T43, MOD-T42a, MOD-T42b, MOD-T42c, MOD-T42e, FRO-T32 |
| `riel/refactor-staffing` | MOD-T12, MOD-T51, MOD-T50, MOD-T52, MOD-T54, FRO-T31 |
| `riel/refactor-scheduling-solver` | MOD-T20, MOD-T22, MOD-T60, MOD-T61, MOD-T62, FRO-T30 |
| `riel/refactor-imports` | MOD-T70, MOD-T71a, MOD-T71b, MOD-T71c, MOD-T71d, MOD-T72, MOD-T73, MOD-T74 (solo según la respuesta del dueño) |
| `riel/refactor-faculty` | MOD-T44, MOD-T46, FRO-T28 (módulos sin riel propio: aquí o en un riel de adopción de interfaz), FRO-T33 |
| `riel/continuidad-sii` (ola 2) | CON-T7, CON-T8, CON-T9, CON-T10, CON-T14, CON-T15, CON-T16, CON-T18, CON-T19, CON-T20 |

### Dependencias que cruzan rieles

- Todo refactor espera los candados de escrituras, lecturas y tamaño (CAN-T14, CAN-T15 y CAN-T17, de la fase 11.2) y la norma DOC-T9. Los que tocan pureza esperan CAN-T16. Los que parten un componente traen la adopción de FRO-T07, FRO-T08 y FRO-T12, que ya estarán en `develop`.
- Primitivas y registros de Core (en `riel/refactor-core` y `riel/refactor-staffing`): PLA-T8 espera MOD-T10; MOD-T30 espera PLA-T8; PLA-T5 espera MOD-T11; PLA-T7 va antes de MOD-T34. MOD-T12 se ejecuta primero en Staffing (primitiva en Core) y luego un PR por módulo; MOD-T50 y MOD-T52 esperan MOD-T12 y MOD-T51.
- Esquemas: primero los canarios (Solver, Communication, Demand) en BD-T7; luego BD-T8 y BD-T9. BD-T9 espera BD-T6.
- Roles de base de datos: BD-T14 espera BD-T11; BD-T15 espera BD-T14 y BD-T12; BD-T13 espera BD-T11 y BD-T12. El corte de roles (BD-T17 y BD-T18) va al final de la fase y nunca en el mismo release que un movimiento de tablas.
- Cola del desplegador: BD-T6, BD-T14, BD-T15 y BD-T16 piden turno a `riel/operacion` antes de abrir su PR (traen `develop` primero).
- SEG-T13 (guardia en el lote B de Actions) se acuerda por issue con cada riel dueño del módulo, conforme a la regla dura 3 de `CLAUDE.md`.
- OPR-T11 y OPR-T21 deben estar antes de que abra R3 (inscripción). FRO-T42 debe estar antes de la siguiente apertura de selección.
- Documentos: DOC-T13 antes de cualquier partición; DOC-T15 antes de DOC-T16; DOC-T14 y DOC-T17 antes de DOC-T25.
- Cada refactor trae al mismo tiempo la adopción de componentes dentro de su riel, después de partir la pantalla; por eso `riel/ui-componentes` no toca pantallas que otro riel esté partiendo.

### Qué puede ir en paralelo

- Los refactores de módulos distintos avanzan juntos porque cada uno toca su carpeta de `app/Modules` y sus pruebas: `riel/refactor-carga`, `riel/refactor-validacion`, `riel/refactor-staffing`, `riel/refactor-scheduling-solver`, `riel/refactor-imports` y `riel/refactor-faculty`.
- `riel/operacion`, `riel/gobierno-repo`, `riel/continuidad-sii` y `riel/candados` rara vez comparten archivos con los refactores y pueden correr a su lado.
- **Chocan entre sí o con otros:** `riel/refactor-core` y `riel/seguridad` (ambos tocan Core); `riel/esquemas` y `riel/roles-bd` con cualquier PR que escriba SQL o migraciones de un módulo en movimiento; `riel/docs-partir` con todo lo que edite documentos de dominio; `riel/ui-componentes` con cualquier pantalla en refactor.

### Ventanas sin trabajo paralelo

- **Partición de documentos** (DOC-T14, DOC-T16, DOC-T17, FRO-T24, FRO-T40): uno o dos días por documento, avisando a los rieles abiertos.
- **Movimientos de esquemas** (BD-T7 a BD-T9): una ventana por release (R2 y R3), con el desplegador en pausa, respaldo fresco y fuera de selección, cierre de carga y recálculo de avance; el PR de release lleva la casilla de la ventana.
- **Corte de roles** (BD-T17 y BD-T18): ventana anunciada con el administrador de servidores, desplegador en pausa y sin movimiento de tablas.
- **`strict_types`** (CAN-T23): se aplica por módulo al abrir su riel de refactor, no al cierre; PR mecánico partido por subcarpeta, exento del tope de 400 líneas con etiqueta.
- **SEG-T13:** una ventana por módulo con el riel dueño, sin trabajo paralelo sobre sus Actions.
- Un archivo «caliente» solo se parte tras 14 días sin commits en `develop` ni diferencias en un riel abierto (supuesto vigente).
- No se libera nada que reinicie infraestructura, mueva tablas o cambie las Actions de selección mientras haya turnos activos de una selección o un cierre de carga. Las fechas exactas las fija el calendario de ventanas del dueño.

### Criterios de salida

1. En cada módulo con riel de refactor, los componentes citados bajaron del tope de CAN-T17 y la línea base de tamaño es menor que al entrar (la guardia lo prueba). Ningún componente nuevo supera 400 líneas.
2. Las nueve primitivas y registros acordados (MOD-T10, T11, T12, T13, T14, T16, T31, T35, T51) están en `develop` y adoptadas por los módulos que las usan; el `morphMap` se aplica y su candado está en cero.
3. El catálogo de componentes está completo y publicado detrás de la bandera apagada en producción; las pantallas partidas lo usan; los candados de estructura, estilo y accesibilidad son requeridos.
4. Las etapas R2 y R3 de esquemas están aplicadas: `db:audit` confirma que ninguna tabla de los doce módulos medianos y grandes sigue en `public`. Core queda para la fase 11.4.
5. La aplicación se conecta con un rol de privilegios mínimos (`db:audit --roles` lo verifica) y la suite de CI corre con ese rol; la inmutabilidad de la bitácora tiene tres capas.
6. Restauración general probada (`nexus restore` con base temporal e intercambio); simulacro humano mensual corriendo; ensayo de reconstrucción con cronómetro hecho por una persona distinta al autor; tiempos máximos por servicio impuestos.
7. `reglas-de-negocio.md`, `modelo-de-datos.md` y la arquitectura están partidos por módulo con las páginas de punteros generadas; las reglas largas están cortadas con cada riel revisado por el dueño lado a lado; existe el registro único de supuestos.
8. Segundo factor exigido según la decisión D3; reautenticación y guardia en los lotes A y B de Actions; política de seguridad de contenido en modo reporte; política de bitácora hacia adelante; estándar de seguridad publicado.
9. Matriz de dueño del dato aprobada y modo por paso (`sii_wins`, `nexus_wins`, `insert_only`) operando; reversión de lote probada con la exportación anterior.
10. Prueba de concurrencia real de elección de grupo y escenario S1 de selección en vivo corriendo en su flujo aparte.

### Preguntas que el dueño contesta antes de entrar (con el supuesto de la hoja de ruta)

- Cambios de comportamiento de EndRoleAssignment, recálculo de choques al cambiar cupos, cálculo de impacto y bitácora de nombramiento terminado: (supuesto por confirmar) ninguno aprobado; no se programa nada (MOD-T15, T24, T25 no existen hasta responder).
- Importaciones con bitácora por registro y los mismos eventos que una alta manual; normalización de la clave de materias: (supuesto por confirmar) sí para catálogos y docentes; sí a normalizar en PR propio; la desactivación directa queda declarada como excepción hasta responder (MOD-T71b, T71c, T74).
- PR de solo movimiento por encima de 400 líneas, con etiqueta, y PR mecánicos de `strict_types`: (supuesto por confirmar) sí, con revisión por diferencia de archivos.
- Cuándo se puede partir un archivo caliente: (supuesto por confirmar) 14 días sin commits ni diferencias.
- Revisión del corte de historia lado a lado por el dueño (DOC-T16): (supuesto por confirmar) sí; sin revisión el riel no se mezcla.
- Lista de términos prohibidos de la interfaz y guía de textos (DOC-T12, FRO-T25): (supuesto por confirmar) la fija el dueño; sin su lista la prueba de glosario no se activa.
- Fechas prohibidas para releases con movimientos de esquemas y quién ejecuta el paso del servidor del corte de roles: (supuesto por confirmar) prohibidas selecciones vivas, cierres de carga y recálculo de avance; lo ejecuta el dueño con el administrador de servidores.
- Que toda la suite de CI corra con el rol de la aplicación (BD-T13): (supuesto por confirmar) sí, con activación gradual por shard.
- Carga esperada (docentes simultáneos en la oferta de selección) y recursos del servidor (CON-T18, CON-T20, FRO-T37): (supuesto por confirmar) 100 simultáneos y 4 núcleos con 16 GB, solo para planear.
- Respuesta a los supuestos por confirmar (DOC-T15): (supuesto por confirmar) el dueño responde; ninguno bloquea hasta que marque cuáles.

### Nota de planeación

Al entrar a la fase se hace una sesión de planeación que (a) confirma o corrige esta asignación de rieles, (b) fija fechas por módulo según la agenda de R2 y R3 y el calendario académico, (c) detalla cada tarea con criterios de aceptación y (d) registra las filas en el archivo de la fase del plan y en el tablero. Hasta entonces la fase está marcada 🟦 y ninguna tarea se toma.

---

## Fase 11.4 — Mediano plazo y trabajo «al tocar»

**Estado:** 🟦 vaga

**Objetivo.** Hacer lo que depende de decisiones aún abiertas del dueño (destino de la copia externa de respaldos, consulta del crudo del SII, licencia y titularidad, hardware) o que solo se justifica cuando el archivo se vuelve a tocar.

**Ventana estimada.** Del 1 de noviembre de 2027 en adelante, sin fecha de cierre. La fase se evalúa cuando se cierre, no antes.

### Qué significa «al tocar»

Una tarea «al tocar» no es un proyecto ni tiene fecha. Se hace dentro del PR de la función (o del refactor) que ya necesite modificar ese archivo o módulo: quien lo toca por otra razón aplica también la mejora y la cita con su id de diseño en el commit y en el PR. Si pasa mucho tiempo sin que nadie toque el archivo, la tarea no se fuerza:
al cerrar la fase se revisa cada una y se deja o bien el archivo tocado con su PR, o bien una nota de descarte con la razón. Tampoco recibe número de plan hasta que se toma. Dos consecuencias prácticas:
el tamaño del PR sigue el tope de 400 líneas netas (si la mejora lo rompe, se parte en un PR aparte de la misma función), y la tarea nunca obliga a abrir un módulo que está en medio de una selección o un cierre de carga.

### Rieles (asignación de partida)

| Riel | Tareas (ids de diseño) |
|---|---|
| `riel/esquemas` | BD-T10 (mover Core y cerrar `public`, después del corte de roles), BD-T21, BD-T22, BD-T26 (según la decisión D7 del dueño), PLA-T11, PLA-T12 (solo si se aprueba escribir alias) |
| `riel/gobierno-repo` | REL-T11, REL-T13, REL-T14 (privada), REL-T16 |
| `riel/operacion` | Activar la copia externa de respaldos (OPR-T4) con el destino que defina el ITCJ; CON-T24, CON-T25 (equipo tibio, junto con la fase 9 del plan), CON-T26 |
| `riel/candados` | CAN-T11 y CAN-T23 (por módulo, al tocar), CAN-T21, CAN-T24, CAN-T26 |
| `riel/seguridad` | SEG-T20b, SEG-T23, SEG-T24a, SEG-T24b, SEG-T24c (privadas), SEG-T36 |
| `riel/ui-componentes` | FRO-T35, FRO-T38, FRO-T39, FRO-T40, FRO-T44, FRO-T45 |
| Dentro del riel de cada módulo, al tocar | MOD-T21b, MOD-T42d, MOD-T45b a MOD-T45e, MOD-T53, MOD-T55, MOD-T56, MOD-T57, MOD-T58, MOD-T63, MOD-T75, MOD-T77, MOD-T78, MOD-T80; DOC-T18 |

### Dependencias que cruzan rieles

- BD-T10 va después de BD-T18 (corte de roles).
- REL-T13 va después de REL-T14 y REL-T12; REL-T16 va después de REL-T13.
- CAN-T24 va después de CAN-T19 y de los presupuestos de FRO-T37.
- MOD-T58 va después de MOD-T56; MOD-T63 va después de MOD-T62.
- CON-T25 y CON-T26 se coordinan con la fase 9 del plan.
- REL-T11 y REL-T13 pasan por la cola del desplegador de `riel/operacion`.

### Qué puede ir en paralelo

Casi todo es independiente. Las dos excepciones son BD-T10, que es una ventana larga sin trabajo paralelo sobre Core ni sobre sus migraciones, y REL-T11 y REL-T13, que esperan turno en la cola del desplegador.

### Ventanas sin trabajo paralelo

- **BD-T10:** movimiento de Core a su esquema; ventana anunciada, desplegador en pausa, respaldo fresco, fuera de selección y cierre de carga; sin PR paralelos sobre Core.
- **Cola del desplegador:** un PR a la vez sobre los archivos de despliegue.

### Criterios de salida (se evalúan al cerrar la fase)

1. Core vive en su esquema y `public` solo contiene tablas de Laravel.
2. Existe un destino de copia externa activo con un envío probado, o la decisión queda registrada con fecha de revisión.
3. La decisión D7 se tomó y quedó registrada; si hubo consulta del crudo del SII, su rol es de solo lectura.
4. El paquete de despliegue está firmado y el desplegador lo verifica, o el modo «advertir» tiene una fecha escrita.
5. Cada tarea «al tocar» tiene ya un archivo tocado con su PR o una nota de descarte.

### Preguntas que el dueño contesta antes de entrar (con el supuesto de la hoja de ruta)

- Destino de la copia externa: lo define el ITCJ (D5; OPR-T4, CON-T24, CON-T25).
- Cómo y quién consulta el crudo del SII desde Nexus: (supuesto por confirmar) ninguna pantalla; solo lectura del administrador de la base (BD-T26).
- Si se aprueba escribir alias en `activity_log` y `notifications`: (supuesto por confirmar) no hasta que se mueva una clase de módulo o llegue el primer módulo ERP (PLA-T11, PLA-T12).
- Si el repositorio y GHCR pasan a una organización con segundo propietario del ITCJ, y la licencia y titularidad: (supuesto por confirmar) no por ahora; no se toca la licencia (REL-T16).
- Quién custodia la clave de firma de paquetes y desde qué fecha: (supuesto por confirmar) sin fecha la firma queda en modo advertir (REL-T13, REL-T14).
- Las preguntas de las tareas privadas de seguridad se llevan en la carpeta privada del dueño.

### Nota de planeación

Igual que la fase 11.3: antes de tomar cualquier tarea de la fase 11.4 se hace una sesión de planeación que confirme la asignación, ordene lo que ya esté desbloqueado por las respuestas del dueño y marque cuáles tareas «al tocar» se mantienen. Mientras no exista esa sesión, la fase está marcada 🟦 y nadie implementa nada de ella.

---

## Seguimiento permanente de D9 (fuera del conteo de cierre)

REL-T8c queda fuera de la numeración de las fases porque solo puede ejecutarse cuando el dueño nombre a la segunda persona que revisa, y esa fecha no depende del plan. No cuenta para el cierre de la fase 11.1 ni de ninguna otra: la regla dura 10 de `CLAUDE.md` se aplica a las tareas numeradas, y esta se vigila en el registro de riesgos (fila 3). El riel `riel/gobierno-repo` la abre cuando exista el nombre.

### REL-T8c — Subir `main` a una aprobación cuando haya revisor nombrado (seguimiento de D9) · tamaño S

**Estado:** ⛔ bloqueada hasta que el dueño nombre a la persona revisora · **PR:** —

**Para qué:** encender la aprobación obligatoria de `main`, la revisión de code owner y la aprobación del último push en cuanto el dueño nombre a la segunda persona que revisa. Completa D3 en lo que toca a GitHub. Cierra: CAL-02, GAP6-04.

**Depende de:** REL-T8, REL-T9 y que el dueño nombre a la persona revisora (con permiso de escritura, distinta de quien empuja a `develop`). **Bloquea:** nada.

**Archivos:**
- Configuración de GitHub (ruleset de `main`), aplicada por el dueño.
- Modifica `.github/CODEOWNERS` (si la persona nombrada no figura), `.github/scripts/verificar-gobierno.sh` (la constante `APROBACIONES_ESPERADAS` pasa de 0 a 1), `docs/operacion/gobierno-repositorio.md`, `CONTRIBUTING.md` y `tests/Unit/Deploy/GovernanceVerificationScriptTest.php`.

**Pasos:**
1. Confirmar con el dueño quién es la persona revisora y que tiene permiso de escritura (`gh api repos/<propietario>/<repositorio>/collaborators/<usuario>/permission --jq .permission`). Comprobable: devuelve `write` o `admin`. Hasta entonces la tarea no se inicia.
2. Actualizar la prueba del script de verificación: «con el ruleset de una aprobación el script pasa y con cero falla» (la respuesta falsa del `gh` trae `required_approving_review_count: 1`). Verla fallar con `--filter=GovernanceVerificationScriptTest`.
3. Si la persona no figura en `.github/CODEOWNERS`, agregarla a las rutas sensibles; cambiar `APROBACIONES_ESPERADAS` a 1 en `verificar-gobierno.sh`;
   actualizar `gobierno-repositorio.md` y `CONTRIBUTING.md` (la frase «cuando el dueño nombre revisor» pasa a «una aprobación de una persona con escritura distinta de quien hizo el último push, que sea code owner si el PR toca rutas de `CODEOWNERS`»). Verla pasar con el mismo comando.
4. Editar el ruleset de `main` (`gh api -X PUT repos/<propietario>/<repositorio>/rulesets/<id>`): una aprobación requerida, revisión de code owner y aprobación del último push activadas. La aprobación de un agente no cuenta: `can_approve_pull_request_reviews` de Actions sigue en falso. Comprobable: `bash .github/scripts/verificar-gobierno.sh --ruleset` sale con todas las líneas ✓.
5. En la siguiente liberación, comprobar que el PR no se puede mezclar sin la aprobación y que, tras un push nuevo al PR, la aprobación se descarta. Comprobable: `gh pr view <n> --json reviewDecision,mergeStateStatus` muestra `REVIEW_REQUIRED` antes de aprobar y `CLEAN` después.
6. Pint y commit de los cambios del repositorio: `docs(github): require one approval on main now that a reviewer is named`.

**Aceptación:** el ruleset de `main` exige una aprobación, code owner y último push; el script de verificación lo confirma; la documentación lo describe sin condicional.

**Supuestos:** Q1: hasta que se nombre revisor, el release y el hotfix dependen de una sola persona y se registra como riesgo abierto; la tarea queda bloqueada por esa respuesta del dueño. Sin bypass de emergencia hasta que el dueño lo pida; si hace falta, el procedimiento de `gobierno-repositorio.md` describe cómo el administrador desactiva el ruleset.

---

## Riesgos abiertos registrados

Sin detalle explotable; el registro completo, con su fecha de revisión, vive en la carpeta privada del dueño.

| # | Riesgo | Estado |
|---|---|---|
| 1 | Destino de la copia externa de respaldos (D5) | Lo define el ITCJ (OPR-T4). Se revisa cada mes con el administrador de servidores |
| 2 | Retención de los datos importados y del crudo del SII (D7) | Sin purga por decisión del dueño; revisión el 31 de marzo de 2027 |
| 3 | Aprobación obligatoria en `main` sin segunda persona que revise | Por D9 el ruleset se aplica con cero aprobaciones; mientras no haya revisor nombrado, quien libera y quien aprueba es la misma persona. Cierra REL-T8c |
| 4 | Conectividad del servidor por medir | Se planea con el supuesto restrictivo de la carpeta privada hasta que OPR-T1 y OPR-T2 midan |
| 5 | Tarea operativa privada | Seguimiento en OPR-T7, fuera del repositorio |
| 6 | Hallazgos de la auditoría que ningún frente cierra del todo | Registrados por id en la carpeta privada, con tarea o decisión pendiente |
| 7 | Política de credenciales iniciales | Se conserva por D3; seguimiento en una tarea privada (11.2.30) |

## Supuestos por confirmar

Preguntas del dueño antes de la fase 11.1, con el supuesto que se usa mientras no responda. Ninguno es regla de negocio.

| Pregunta | Supuesto | Bloquea |
|---|---|---|
| ¿Cuándo caen las próximas ventanas de selección, cierre de carga e inscripción? | (supuesto por confirmar) Ningún release que reinicie infraestructura, mueva tablas o cambie Actions de selección mientras haya turnos | OPR-T6, OPR-T14a, OPR-T15, OPR-T23, BD-T2 |
| ¿Quién es la segunda persona con permiso de escritura que aprueba el PR a `main`? | (supuesto por confirmar) Con D9 ya no bloquea REL-T8, REL-T8b ni REL-T9: el ruleset se aplica con cero aprobaciones y REL-T8c queda esperando el nombre | REL-T8c |
| ¿Quién es la persona distinta al autor para OPR-T2, OPR-T10 y OPR-T22, y quién tiene acceso de administración al servidor? | (supuesto por confirmar) Sin responsable esas tareas quedan bloqueadas y OPR-T22 se hace en una máquina virtual local | OPR-T2, OPR-T10, OPR-T12, OPR-T18 |
| ¿Qué conectividad necesita el servidor? Ver la carpeta privada | (supuesto por confirmar) Supuesto restrictivo de red, definido en la carpeta privada (pregunta 1 del diseño) | OPR-T17a, SEG-T17b, REL-T13 |
| ¿Se acepta ampliar la imagen del desplegador con las herramientas de envío y cifrado y definir la clave de cifrado de respaldos en la tarea privada? | (supuesto por confirmar) Sí a ambas; el detalle de la clave vive en la carpeta privada | OPR-T3, OPR-T7 |
| ¿Se acepta que el servicio `ops` corra con privilegios mínimos de lectura y montajes de solo lectura? | (supuesto por confirmar) Sí | OPR-T3 |
| ¿Se acepta que un release que reinicia postgres, valkey o caddy espere `nexus infra autorizar`? | (supuesto por confirmar) Sí | OPR-T23 |
| ¿Se cierra `riel/observabilidad` a `develop` o se descarta? | (supuesto por confirmar) Se cierra | SEG-T03a, SEG-T29b, CON-T15 |
| ¿Se acepta la ventana de liberación mecánica (1 a 2 horas) y que una corrección urgente tarde horas, con rollback y `DEPLOY_PAUSED` como carril de emergencia? | (supuesto por confirmar) Sí | REL-T7b, REL-T8 |
| Plazos de atención de avisos de dependencias | (supuesto por confirmar) Alta o crítica alcanzable en 7 días; no alcanzable en 30; media en 90 | REL-T4, REL-T5 |
| ¿Quién elige entre las maquetas de seguridad (SEG-T00) y qué canal de reporte de vulnerabilidades se publica en `SECURITY.md`? | (supuesto por confirmar) Reporte privado de GitHub; acuse en cinco días hábiles | SEG-T05b, SEG-T14, REL-T2 |
| ¿Se acepta guardar la IP completa de los eventos de seguridad 180 días y dejar por confirmar los plazos de conservación y el responsable del tratamiento? | (supuesto por confirmar) 180 días con IP completa; los documentos de privacidad llevan campos por confirmar | SEG-T03a, SEG-T31 |
| ¿El segundo factor opcional alcanza también a los coordinadores, además de los jefes? | (supuesto por confirmar) Sí, opcional para jefes y coordinadores | SEG-T15a, SEG-T16 |
| ¿Se quita en `main` la exigencia de rama al día y se aplican las guardas de árbol idéntico? | (supuesto por confirmar) Sí, como lo describen D3 y D9 | REL-T8 |
| ¿El informe de la prueba de concepto de Larastan y Deptrac (CAN-T1) entra al repositorio como `docs/arquitectura/poc-candados.md`? | (supuesto por confirmar) Sí, solo el informe en prosa; si el dueño prefiere que no entre, el informe se guarda en la carpeta privada y la tarea se cierra con una nota en el issue | CAN-T1 |

Las preguntas de las fases 11.2, 11.3 y 11.4 están en cada fase, con su supuesto.
