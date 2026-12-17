# Menú por puesto y «Mi puesto» — diseño

Fecha: 16 de diciembre de 2026. Riel `riel/menu-puesto`, colgado de `riel/puesto-y-carga`. En ese mismo riel padre va `riel/pestanas-carga`, la revisión de las pantallas de la carga que hace otra sesión. Las filas del plan van de la 1.200 en adelante en `docs/plan/fase-1-catalogos-importacion.md`.

Maquetas (ficticias): `.impeccable/mocks/decision/menu-puesto-2026-12/`, vista «D · Por etapa» con «Mi puesto» en su variante «Tablero». Se regeneran con `python3 _src/build.py`.

## 1. Por qué

El usuario (15 de diciembre de 2026): el menú por módulos está bien para el admin, que ve todo, pero no para los demás. La JPD ve cinco áreas, y tres de ellas traen una sola pantalla (Académico › Validar la carga, Recursos humanos › Docentes, Administración › Materias). Con eso, el sistema parece recortado. Lo que pidió: «algo más que se sienta que ellos están en su puesto y no solo que parezca que tienen todo limitado».

La revisión de las pestañas de la carga encontró además que el trabajo de la JPD queda repartido en tres áreas. Encontró también que nadie sabe en qué periodo ni en qué etapa va: la credencial dice «Ago-Dic 2026», las pantallas de la carga trabajan «Ene-Jun 2027» y el calendario muestra otra etapa.

## 2. Lo que decidió el usuario (confirmado del 15 al 16 de diciembre de 2026)

1. Los puestos que no son admin tienen un **menú por puesto**. El admin conserva el menú por módulos tal como está hoy.
2. El menú se arma con **secciones de trabajo**, y cada pantalla declara su sección (enfoque A de la ronda 3). Los nombres de las secciones siguen el alcance del puesto: Mi departamento, Mi carrera o Institución.
3. La forma del menú es la **opción D, «Columna por etapa»**:
   - una sola columna con todo el puesto a la vista, sin brincar entre iconos;
   - en «Carga del semestre», arriba van solo las pantallas de la etapa en curso, con «Ahora: <etapa>» y su cierre;
   - las demás pantallas quedan plegadas en una fila «Otras etapas · n» que se abre en el mismo lugar;
   - el buscador las encuentra aunque estén plegadas.
4. **«Mi puesto»** es la llegada después de entrar y reemplaza a «Resumen». El mapa queda a un clic.
5. La forma de «Mi puesto» es el **tablero** (variante 2):
   - lleva «Avance de <unidad>», «Lo que te toca hoy» y «Tu equipo y avisos»;
   - no lleva el calendario de etapas;
   - se descartan los mosaicos y la palabra gigante.
6. **Los perfiles van separados:** ningún puesto lleva una sección «Como docente». La JPD que también da clases ve «Mi carga», «Oferta Académica» y «Orden de selección» solo cuando cambia a su perfil de docente. Esto reemplaza la decisión del 15 de diciembre de 2026 de poner una sección aparte. En palabras del usuario: «separar bien los puestos y perfiles».
7. La JPD sigue viendo «Docentes», ahora dentro de su puesto, en «Mi departamento».

## 3. Metas, no metas y anti-metas

**Metas**
- Cada puesto que no es admin abre Nexus y ve su lugar de trabajo: su puesto y su unidad arriba, y sus pantallas agrupadas por lo que hace.
- La JPD pasa de 18 renglones en cinco áreas a unos 10 en una columna (maqueta D).
- El menú dice en qué etapa va la carga de su unidad y cuándo cierra.
- «Mi puesto» dice qué le toca hoy con cifras reales y un botón a cada pantalla.

**No metas**
- El menú, la llegada y el Resumen del admin no cambian.
- No se tocan permisos, grants ni alcances. Las pantallas abren y se bloquean igual que hoy.
- No se rediseñan las pantallas de la carga: eso es `riel/pestanas-carga`.
- El calendario de etapas no va en «Mi puesto».
- Las cifras de pendientes no van en el menú, porque la opción C se descartó.

**Anti-metas** (si pasa alguna, el trabajo falla aunque funcione)
- Que una pantalla que alguien necesita quede inalcanzable: plegada sí, pero el buscador y el enlace directo siempre llegan.
- Que el menú muestre cifras o etapas equivocadas: mejor no mostrar nada que mostrar algo falso.
- Que el docente o el alumno pierdan su tablero actual.
- Que el admin note algún cambio en su menú.

## 4. Enfoques considerados

| Opción | Qué es | Por qué no / por qué sí |
|---|---|---|
| A · Franja por secciones | El shell de hoy (franja de 64 px y columna de 224 px), con las secciones del puesto como iconos | Se sigue brincando de icono en icono. El usuario sospecha que esa división es justo lo que confunde hoy. |
| B · Columna del puesto | Una columna de 288 px con todas las secciones a la vista | Larga para la JPD (18 renglones) en un sistema que la gente apenas empieza a usar. |
| C · Con pendientes | Como B, más el conteo en cada entrada | Mucho ruido, y un conteo equivocado confunde. |
| **D · Columna por etapa (elegida)** | B con la carga plegada por etapa | Todo en un solo lugar, sin brincar, y solo lo de la etapa en curso arriba. |

## 5. Diseño

### 5.1 Secciones de trabajo

- **Enum nuevo en Core: `WorkSection`.** Sus casos, en el orden del menú:
  - `Validacion`: «Validación».
  - `CargaSemestre`: «Carga del semestre».
  - `Unidad`: su nombre sale del alcance del puesto activo. Es «Mi departamento» si el puesto tiene alcance de unidad, «Mi carrera» si lo tiene de carrera e «Institución» si su alcance es de todo el instituto (Subdirección, directivos).
  - `Comunicacion`: «Comunicación y Difusión».
  - `Configuracion`: «Configuración», para puestos no admin que tengan algo de ahí.
  - `Personal`: la del perfil docente o alumno; va sin encabezado, como lista plana.
- **Cada `NavigationItem` tiene su `section`.** La toma del criterio de abajo, por su área y su grupo; solo la declara en el `navigation()` de su provider si es una excepción (decisión del plan: cumple «cada pantalla declara su sección» sin tocar ochenta entradas ni chocar con `riel/pestanas-carga`). Una prueba cubre la tabla completa.
- **Las entradas personales** («Mi carga», «Oferta Académica», «Orden de selección» y las del alumno) van en `Personal`.
- **Criterio de asignación** (decisión de este documento). El plan trae una tabla con la sección de cada entrada que existe, armada con este criterio:

  | Área y grupo de hoy | Sección |
  |---|---|
  | Académico › Validación | Validación |
  | Académico › Experiencia | Unidad |
  | Carga académica, cualquier grupo | Carga del semestre |
  | Servicios escolares, Recursos humanos, Recursos financieros | Unidad |
  | Comunicación | Comunicación |
  | Administración › Institución, Catálogos, Datos | Unidad |
  | Administración › Configuración | Configuración |
  | Mi espacio | Personal |
- **Lo que no cambia:** `area` y `group` siguen igual y los sigue usando el menú del admin. El grupo de las entradas de Carga académica (Propuesta, Horarios, Asignación, Cierre y publicación) es lo que la sección `CargaSemestre` usa para plegar por etapa (§5.3). No hace falta declarar nada nuevo.
- **Reglas que siguen aplicando** encima del menú por puesto, igual que hoy: MN-02 (disponible en el periodo), MN-05 y MN-06 (carga visible y etapas de jefe y JPD) y MN-08 y MN-09 (enfoque del jefe). Deciden qué entradas se ven; el menú por puesto solo decide cómo se acomodan.
  - **Jefe enfocado (MN-09).** Ve Mi puesto, Mapa y Validación (Validar catálogos y Validar la carga). Inicio y Resumen pasan a ser Mi puesto. Sus entradas de Mi espacio (Mi carga, Oferta) quedan en su perfil de docente (§5.2).
  - **Jefe sin enfoque.** Además ve Carga del semestre y Mi departamento, sin Docentes ni Servicios escolares (MN-08). Las maquetas de «Jefa (sin enfoque)» muestran Docentes, pero MN-08 manda.

### 5.2 Quién ve qué forma

- **Puesto activo admin:** el menú por áreas de hoy, sin cambios.
- **Cualquier otro puesto activo** (subdirección, directivo, jefe de departamento, jefe de proyecto docente, coordinador, personal, docente, alumno): el menú por puesto.
- **Entradas personales:** se muestran solo si el **puesto activo** es docente o alumno.
  - Hoy salen para cualquiera que tenga el puesto de docente entre los suyos, porque `Actor::allowsAny` revisa los permisos personales contra `heldRoles()`.
  - El cambio va **solo en el menú**, el buscador (Ctrl K), la banda y las páginas recientes. `allowsAny` no cambia: la pantalla sigue abriendo por su enlace, y una notificación dirigida a su perfil de docente ya cambia de perfil al abrirla (`OpenNotification`).

### 5.3 La columna (opción D)

**Escritorio (≥ 1200 px).** Una columna de 288 px en lugar de la franja más la columna. De arriba abajo:

1. **Buscador** «Busca una pantalla…». Filtra las entradas con la misma regla que el buscador de hoy.
2. **Ficha del puesto:**
   - el nombre del puesto y su unidad (o su carrera);
   - si la persona tiene más de un puesto, el enlace «Cambiar a <otro puesto>»;
   - con dos puestos, el enlace cambia directo (`SwitchRole`); con tres o más, abre el selector de perfil de la credencial.
3. **Mi puesto y Mapa del campus.**
4. **Las secciones con encabezado**, en el orden de `WorkSection`. Con una sola sección visible, se muestra como lista plana sin encabezado.

**«Carga del semestre» con plegado por etapa:**
- Se pliega solo si el puesto activo ve la etapa de una carga de su unidad, es decir, cuando aplica MN-06 (hoy, jefe de departamento y JPD).
- La etapa en curso la decide MN-06 y no el calendario: el estado de sus cargas en su periodo de carga (`Actor::loadTerm()`). La línea «Ahora: <etapa>» da el nombre del estado de la carga.
- El grupo que va arriba sale del estado: borrador o propuesta → Propuesta; asignación o ajustes → Asignación; cerrada, aprobada o publicada → Cierre y publicación; re-análisis → Horarios.
- Abajo de «Ahora» va el cierre: «Cierra el <día> <fecha>», tomado del calendario del periodo de carga (`term_stages`, ver abajo). Si no hay ventana, esa línea no se pone.
- Las entradas de los demás grupos van en «Otras etapas · n», que se abre en el mismo lugar con subencabezados por etapa. Es un `<details>` nativo, que funciona con teclado.
- **«Otras etapas» lleva solo lo que el puesto ya ve.** MN-06 sigue escondiendo las pantallas de etapas en las que su carga no está, y el plegado no destapa nada. Ejemplo: con la carga en asignación, la JPD ve Horarios, Choques y avance, Acuerdos, Versiones publicadas y Horarios publicados plegados, y arriba Carga actual, Asignación docente, Carga por docente y Solicitudes de cambio. Con n = 0, la fila no se pone.
- **Cargas en estados distintos** (decisión de este documento, por confirmar). Si su unidad tiene varias cargas en el periodo de carga (por campus o modalidad) en estados distintos:
  - arriba van los grupos de todos esos estados juntos;
  - «Ahora» nombra cada estado distinto, empezando por el menos avanzado.
- **De dónde sale la fecha de cierre:** de la ventana de `term_stages` de la etapa que corresponde al estado de la carga, no del grupo. Borrador y propuesta → Proposal; asignación → Staffing; ajustes → Rooms; cerrada y aprobada → Closing; publicada → Publication; re-análisis → Reanalysis. Con varias cargas, se usa la que cierra primero.
- **Cuándo «Otras etapas» se abre sola:**
  - si la pantalla actual está dentro, se ve abierta;
  - al buscar se abre y, al borrar la búsqueda, vuelve a como estaba.
- **Sin plegado:** si el puesto no tiene etapa (coordinador, Subdirección, directivo) o si su unidad no tiene cargas, la sección se ve como hoy, con subencabezados por etapa solo si se cumple la regla de MN-01 (al menos dos grupos y ocho entradas).

**Tableta (< 1200 px).**
- La franja muestra los iconos de las secciones, cada uno **con su nombre visible debajo**. Es el hallazgo 3 de la revisión de las pestañas: hoy los iconos no tienen etiqueta.
- La liebre abre la columna completa encima del contenido.

**Celular.** La liebre abre una hoja con la misma columna: buscador, ficha, secciones y plegado.

### 5.4 «Mi puesto»

- **Ruta:** `/mi-puesto`, con el nombre `core.my-position`. `/resumen` (`core.summary`) queda igual para el admin.
  - Con otro puesto activo, `/resumen` redirige a `/mi-puesto` con 302, porque depende del puesto.
  - Con el admin activo, `/mi-puesto` redirige a `/resumen`.
  - Los enlaces internos al Resumen apuntan a la que toca según el puesto activo.
- **Llegada:** quien entra con un puesto que no es admin llega a «Mi puesto». El admin llega a donde llega hoy.
- **Docente y alumno:** su tablero de hoy (`HomePanels`) es su «Mi puesto», sin cambios de contenido; solo cambia el nombre en la banda.

**Los demás puestos, en forma de tablero** (las cajas con filete del Resumen del docente):

1. **Encabezado.** El título es «Mi puesto». Debajo: «<puesto> · <unidad> · <periodo de carga>, en <etapa>»; sin etapa, termina en el periodo.
2. **«Avance de <unidad>».** De dos a cuatro medidores, cada uno con «n de total» y su barra.
3. **Una fila con dos cajas:**
   - **«Lo que te toca hoy»:** cada pendiente lleva la cifra en Mono, qué es, de qué pantalla viene y un botón a esa pantalla. Si algo está mal (choques, docentes sobre su tope), lleva el icono de advertencia. Sin pendientes, dice «Nada pendiente por hoy».
   - **«Tu equipo y avisos»:**
     - el equipo son los demás puestos vigentes de su unidad (jefe, JPD, coordinadores de las carreras del departamento; para el coordinador, el jefe y la JPD de su departamento), con un enlace para escribirles por la mensajería de Comunicación si existe; si no, sin enlace;
     - los avisos son sus tres notificaciones más recientes de la campana.

**Puestos sin unidad, etapa o datos** (decisión de este documento, por confirmar). Una caja sin datos no se pinta.
- **Subdirección y directivo** (alcance de todo el instituto):
  - el encabezado dice «Institución»;
  - el avance son los departamentos por estado de su carga (por ejemplo, «Cargas cerradas · n de total»);
  - los pendientes son los que den los providers para su puesto;
  - no llevan caja de equipo, porque todo el instituto no es un equipo; la caja queda solo con «Avisos».
- **Personal:** lo que den los providers, y su equipo es su unidad.
- **Sin pendientes ni avance:** «Nada pendiente por hoy» y los avisos.

**Contrato con los módulos** (Core no conoce las pantallas de nadie):
- `PendingWork`: un objeto de solo lectura con `label` (en español), `count`, `route`, `params`, `tone` (`warning` o `info`) y `primary` (si es el pendiente principal, el que lleva el botón relleno).
- `ProgressMetric`: un objeto de solo lectura con `label`, `value` y `total`.
- Cada provider declara `positionPanels(): array` con dos claves, `pending` y `progress`. Cada una es una lista de `Closure(Actor): iterable<PendingWork|ProgressMetric>`, igual que `navigation()`.
- Core las junta, las llama con el `Actor` del puesto activo y las ordena: primero los `primary`, luego `warning`, luego `info`. Muestra como máximo 5 pendientes y 4 medidores.
- Cada closure aplica el alcance del puesto. Una que no aplica al puesto devuelve una lista vacía.
- Este contrato entra primero, en un PR chico, para que `riel/pestanas-carga` escriba las de Scheduling, Staffing y AcademicLoad. Este riel escribe las de Core, CatalogValidation y las demás.

### 5.5 Página de «no disponible» y textos del puesto

- **Página de «no disponible».** Cuando una pantalla del menú está cerrada por el periodo (MN-02) o por la etapa (MN-06), en lugar del 403 crudo se muestra la página dentro del shell, con banda y menú. Lleva el título de la pantalla y su motivo (`whyUnavailable`, o el de MN-06). Si se sabe, dice cuándo abre y qué puede hacer mientras tanto. Los textos de cada pantalla de la carga los da `riel/pestanas-carga`. El estado 403 se conserva.
  - Primeros textos, los de Horarios (`scheduling.editor`), del 16 de diciembre de 2026:
    - antes de su etapa: «Horarios abre en la etapa {etapa}, el {fecha de inicio}. Mientras, revisa la carga de tu {carrera|departamento} en «Validar la carga».»;
    - con la carga cerrada o publicada: «La carga de {departamento} ya está {cerrada|publicada}; los horarios se consultan en «Horarios publicados».»;
    - si en esa modalidad la carga no lleva horario: «En {modalidad} la carga no lleva horario por bloques; no hay nada que acomodar aquí.»
  - La fecha de inicio sale de `term_stages`. La etapa, de MN-06.
- **Descripciones de los puestos** (`Role::description()`, la ficha del puesto). Que no prometan lo que la etapa no da. Por ejemplo, la del coordinador promete «armas la propuesta de horarios», pero Horarios le responde 403 en esta etapa. Se reescriben como lo que hace el puesto en el proceso, sin verbos de pantallas que dependen de la etapa.
- **Los tres relojes** (decisión de este documento, por confirmar):
  - la credencial sigue diciendo el periodo que se consulta, como hoy;
  - el periodo de carga y su etapa se dicen en «Ahora» (menú) y en el encabezado de «Mi puesto»;
  - el calendario de etapas, que hoy estaba en el Resumen, ya no aparece para estos puestos, así que deja de contradecir.

### 5.6 Reglas de negocio

En el mismo PR que las implementa se agregan a `docs/dominio/reglas-de-negocio.md`:
- **MN-10**, menú por puesto (§5.1 a §5.3);
- **MN-11**, perfiles separados (§5.2);
- **MN-12**, «Mi puesto» (§5.4).

Lo que viene de §2 va marcado «confirmado el 16 de diciembre de 2026». Lo que este documento decide por su cuenta va como «supuesto por confirmar». MN-01 se actualiza: el menú por áreas pasa a ser el del admin.

## 6. Pruebas

- **Feature: el menú por puesto activo.**
  - JPD: secciones Validación, Carga del semestre y Mi departamento, sin Mi carga.
  - JPD con perfil de docente: solo lo personal.
  - Coordinador: Mi carrera.
  - Jefe enfocado: solo Validación (MN-09).
  - Jefe sin enfoque.
  - Subdirección: Institución.
  - Docente y alumno: lista plana.
  - Admin: igual que antes, con una prueba de no regresión sobre `visibleByArea`.
- **Feature: plegado por etapa.**
  - Cada estado de la carga pone arriba el grupo que le toca; con dos cargas en estados distintos, los dos grupos.
  - «Otras etapas» no aparece con n = 0 y nunca muestra una pantalla escondida por MN-06.
  - Sin cargas, no hay plegado.
  - La pantalla actual abre «Otras etapas».
- **Feature: «Mi puesto».**
  - Junta y ordena lo que dan los providers, con los topes de 5 y 4.
  - Alcance negativo: el coordinador de otra carrera no ve los pendientes de esta.
  - `/resumen` redirige con otro puesto activo; el admin lo conserva.
  - Docente y alumno conservan su tablero.
  - La llegada después de entrar.
- **Feature: página de «no disponible»,** con el shell y su motivo, respondiendo 403.
- **Arch:** toda `NavigationItem` declara `section`.
- **Browser:** la JPD entra, cae en «Mi puesto», abre «Otras etapas», busca una pantalla plegada y cambia a su perfil de docente.

## 7. Entrega

Un PR por fila del plan, con un commit por subtarea, todos hacia `riel/menu-puesto`:

| Fila | Contenido |
|---|---|
| 1.200 | Contrato de «Mi puesto» (`PendingWork`, `ProgressMetric`, `positionPanels()`), sin pantalla. Se avisa a `riel/pestanas-carga`. |
| 1.201 | `WorkSection`, la `section` de todas las entradas y el menú por puesto (columna D, plegado por etapa, tableta con etiquetas, celular). MN-10 y MN-01. |
| 1.202 | Perfiles separados y «Cambiar a <puesto>» en la ficha. MN-11. |
| 1.203 | «Mi puesto» (ruta, llegada, tablero y las closures de los módulos de este riel). MN-12. |
| 1.204 | Página de «no disponible» y descripciones de los puestos. |

## 8. Lo que queda al builder

- Los nombres de clases, componentes Blade/Livewire y rutas internas que este documento no fija.
- La tabla con la sección de cada entrada, siguiendo el criterio de §5.1.
- Los medidores de avance de cada puesto, de dos a cuatro, con datos que ya existen. En las maquetas: grupos con docente, horas asignadas, docentes con disponibilidad y grupos validados para la JPD; grupos abiertos, lugares, materias con grupo y grupos revisados para el coordinador; catálogos validados, docentes revisados, salones revisados y grupos con visto bueno para el jefe.
- El detalle visual, siguiendo DESIGN.md y las maquetas.
