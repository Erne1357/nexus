# Editor del mapa, ronda 2: dibujo, espacios por edificio, eliminar, jardineras y árboles — diseño

**Fecha:** 7 de diciembre de 2026 · **Estado:** aprobado por el usuario el 7 de diciembre de 2026 · **Antecede:** `docs/superpowers/specs/2026-12-03-editor-del-mapa-design.md` (ronda 1, mezclada a `develop` en el PR #1025) · **Módulo:** Facilities · **Riel:** `riel/editor-mapa` (PR nuevo a `develop`)

## 1. Intención

La ronda 1 dejó un editor donde todo se captura tecleando coordenadas. Al usarlo, el usuario encontró que eso no sirve para lo que se acomoda a ojo sobre el terreno: andadores, filas de cajones, áreas verdes, contornos de estacionamiento, jardineras y árboles. Los cajones no salían en el Inicio porque nadie los había capturado: la carga inicial no los trae y teclearlos fila por fila no es práctico.

Esta ronda deja **dibujar sobre el mapa, en vista de arriba**, lo que no necesita exactitud de plano. Lo que sí la necesita (edificios, salones y espacios, entradas, canchas y terreno) se sigue tecleando. Además:

- los espacios se editan dentro de su edificio;
- los elementos se pueden eliminar;
- hay dos tipos nuevos: jardineras y árboles.

El mapa es el Inicio de todos. Sigue en pie la restricción de la ronda 1: el Inicio no se vuelve notablemente más lento ni más pesado.

## 2. Cómo funciona hoy

- **Editor** (`/editor-del-mapa`, `map-editor`): seis pestañas (`MapEditorTab`): Edificios, Espacios, Entradas, Andadores, Áreas (terreno, estacionamientos, canchas y áreas verdes) y Estacionamientos (filas de cajones). Cada pestaña tiene una lista, su botón de alta y un formulario (`map-element-form`) con las coordenadas tecleadas en latitud y longitud.
- **Visor en modo edición** (`resources/js/ubicatec/edit.js`, en un archivo aparte que el Inicio no descarga):
  - un toque emite `map-point-picked` con el punto en metros y, si la pestaña elige algo ahí, `map-element-picked`;
  - el formulario manda cada coordenada tecleada por `map-editor-preview` y el visor la dibuja encima en color de acento;
  - el editor abre en vista 2D (cámara cenital).
- **Datos:** una tabla `map_elements`, con `kind`, `points` (pares lat/lng), `attributes`, `is_active` y `deleted_at`. Las formas son:
  - polígono: de 3 a 60 esquinas;
  - línea: de 2 a 60 puntos;
  - segmento: 2 puntos;
  - punto: 1.
  Los 384 andadores son líneas de 2 puntos. El visor y el modelo ya admiten andadores de N puntos: `app.js` dibuja cada tramo y un disco en cada vértice.
- **Publicación** (`CampusMapPayload`): un JSON con listas por tipo:
  - `b`: edificios;
  - `sp`: espacios;
  - `g`: estacionamientos y canchas;
  - `gr`: áreas verdes;
  - `w`: andadores con ancho;
  - `d`: entradas;
  - `st`: filas de cajones.
- **Ocultar** (MP-07): `is_active` en falso. Hoy nada se borra.
- **Árboles:** no son datos. `app.js` reparte hasta 380 árboles con un sorteo de semilla fija sobre las celdas de área verde de la cuadrícula de rutas, así que salen siempre en el mismo lugar.
- **Rutas:** se calculan sobre una cuadrícula de celdas de 1.5 m (`app.js`). Solo los edificios y lo que queda fuera del terreno bloquean. Cada celda tiene un costo: el andador cuesta 6, el suelo abierto 10, el estacionamiento 11, el área verde 30 y la cancha 70. La ruta prefiere los andadores, pero también cruza suelo abierto. Un andador que no toca a otro se sigue usando; lo que pasa es que la ruta brinca por suelo abierto entre los dos.
- **Carga inicial** (`facilities:import-campus-map`): ya corrió en la base de desarrollo del usuario (964 elementos). **No ha corrido en producción.**

## 3. Metas, no metas y anti-metas

### Metas

1. **Qué se dibuja y qué se teclea:**

   | Se dibuja (vista de arriba) | Se teclea |
   |---|---|
   | Andadores, filas de cajones, áreas verdes, contornos de estacionamiento, jardineras y árboles | Edificios, salones y espacios, entradas, canchas y terreno |

2. Al dibujar se llenan los mismos campos de coordenadas del formulario. Siguen siendo editables: teclear un valor mueve el punto dibujado.
3. Los puntos de lo dibujado se pueden **arrastrar**.
4. Un andador es **un solo elemento con varios puntos**. Su ancho se teclea y empieza en 3 m.
5. Al dibujar un andador, un punto que cae a unos **2 m** de otro andador o de una entrada **se pega** a él.
6. Mientras se dibuja, el visor está en **vista de arriba (2D)**.
7. **Fila de cajones:** se toca el inicio y el fin; el tipo (normal, discapacitados o motos) y el lado se eligen en el formulario, con vista previa al instante. El fondo va de 1 a 6 m (MP-10, ya en `develop`). El fondo que se propone al elegir el tipo cambia: 6 m para autos y discapacitados, 4 m para motos (hoy son 5 m y 2.2 m; decisión del usuario del 7 de diciembre de 2026). MP-10 se actualiza con esos valores.
8. **Eliminar:** el elemento sale de la lista y del mapa, y se puede recuperar solo desde la base. **Ocultar** se queda para lo temporal.
9. **Jardineras**, tipo nuevo:
   - se dibujan como polígono;
   - se ven elevadas unos 40 cm, con guarnición y pasto;
   - pueden llevar árboles;
   - las rutas no pasan sobre ellas;
   - van en cualquier parte del campus, no solo en estacionamientos.
10. **Árboles**, tipo nuevo: uno por uno, un toque agrega, se pueden quitar y arrastrar. Los árboles de hoy pasan como elementos en el mismo lugar, así que el mapa se ve igual.
11. **Espacios dentro de su edificio:** desaparece la pestaña Espacios. Al abrir un edificio hay dos secciones, «Datos» y «Espacios», y la segunda se divide en Piso 1 y Piso 2. El visor abre el interior de ese edificio en el piso elegido.

### No metas (esta ronda)

- **Foto aérea o satelital de referencia** debajo del dibujo. Se consideró y el usuario eligió no usarla: las medidas las asegura la escala del mapa, las medidas a la vista y las coordenadas pegadas desde Google Maps cuando haga falta exactitud. Se puede sumar después sin rehacer nada.
- Dibujar edificios, espacios, entradas, canchas o el terreno.
- Recuperar desde la pantalla un elemento eliminado.
- Historial de deshacer más allá del formulario abierto.
- Editar el mapa desde un celular. El editor se usa con mouse en computadora.
- La limpieza de los archivos viejos (etapa 7 de la ronda 1), que sigue esperando a que la carga inicial corra en producción.

### Anti-metas (sería un fracaso aunque funcione)

- Que el Inicio pese o tarde notablemente más. Presupuesto: el JSON publicado crece a lo sumo unos 5 KB comprimido por los árboles de hoy (unos 380; con más árboles crece en proporción), y el JavaScript del Inicio a lo sumo unos 2 KB comprimido.
- Que el dibujo guarde por fuera del formulario y de sus Actions, saltándose las reglas MP y la bitácora.
- Que pegar un punto mueva un elemento que ya existe. Solo se mueve el punto nuevo; lo de coordenadas exactas nunca cambia por un dibujo.
- Que al pasar los árboles de hoy cambie el aspecto del mapa más allá del tamaño de cada árbol (ver §6.6).

## 4. Restricciones del proyecto

- Todo lo de la ronda 1 sigue vigente:
  - escrituras solo por Actions, con transacción y bitácora;
  - lecturas por Queries;
  - Livewire MFC + MaryUI;
  - sin diálogos del navegador (ADR-0023);
  - permiso `facilities.map.edit` (MP-06);
  - catálogos con soft delete y nunca borrado físico;
  - reglas con id en `docs/dominio/reglas-de-negocio.md`;
  - expand/contract en migraciones;
  - pruebas TDD con Pest y una prueba negativa de alcance por pantalla.
- Sin dependencias nuevas: el dibujo se hace con three.js, que el visor ya usa.
- El código del dibujo vive en el archivo del modo edición (`edit.js`) o en otro que solo pida el editor; nunca en lo que descarga el Inicio. Lo que el Inicio sí necesita dibujar (jardineras y árboles como datos) va en `app.js` y cuenta contra el presupuesto de §3.
- Un cambio al modelo actualiza `docs/dominio/modelo-de-datos.md` en el mismo PR.
- La carga inicial aún no corre en producción. Puede crecer, por ejemplo para traer los árboles, siempre que siga siendo idempotente y que su JSON publicado siga siendo idéntico al armado desde los archivos.
- **Datos en producción (CLAUDE.md, decisión del 7 de diciembre de 2026):** una feature entrega su importador o su tipo de operación, nunca los datos. La carga inicial del mapa es la excepción aprobada en la ronda 1: lee la geometría pública de `public/ubicatec/geo/`, que ya está en el repositorio y se borra en la etapa 7. `arboles.json` (§6.6) sigue esa misma excepción: el usuario la aceptó el 7 de diciembre de 2026 con la condición de que se borre al final, y quedó en la lista de borrado de la etapa 7 (Task 14 del plan 2 de la ronda 1).

## 5. Enfoques considerados

| Enfoque | Cómo | A favor | En contra |
|---|---|---|---|
| **A. Extender el visor del editor (elegido)** | Un modo de dibujo en `edit.js`, en vista de arriba: toques que agregan puntos, manijas que se arrastran, pegado y medidas, todo sobre el mismo visor 3D del Inicio. Los puntos van a los campos del formulario | Un solo mapa. Lo dibujado se ve como lo verá el Inicio. Reusa la proyección, la vista previa, el toque y la vista 2D que ya existen. El Inicio no carga nada nuevo del dibujo | Arrastrar sobre three.js pide cuidado: hay que apagar el paneo de la cámara mientras se arrastra una manija |
| B. Capa plana de dibujo (SVG) encima del visor | Un segundo dibujo del campus, solo contornos, para dibujar | Tocar y arrastrar es más sencillo | Un segundo dibujo del campus que mantener. No se ve el resultado real hasta guardar |
| C. Librería de mapas con satélite y herramientas de dibujo | Leaflet o MapLibre con un servicio de imágenes | Calcar sobre foto real. Herramientas hechas | Dependencia y motor de mapa nuevos. Servicio externo con términos, llave y quizá costo. El editor pesa más |

El usuario eligió **A**, sin foto de referencia, el 7 de diciembre de 2026.

## 6. Diseño

### 6.1 Datos

- **Tipos nuevos en `MapElementKind`:**
  - `planter` (jardinera): polígono;
  - `tree` (árbol): punto.

  Los dos viven a nivel de campus, sin edificio ni piso. `map_elements` no necesita columnas nuevas; `kind` admite los dos valores nuevos, con su migración si el tipo está restringido en la base.
- **Eliminar** usa la columna `deleted_at`, que ya existe (soft delete). Un elemento eliminado:
  - no sale en listas, en el visor del editor ni en la publicación;
  - no cuenta para las reglas;
  - no se puede volver a mostrar desde la pantalla.
- **Andadores:** el modelo no cambia. Un andador dibujado es una línea de 2 a 60 puntos con `attributes.width`.

### 6.2 Reglas de negocio

| Id | Cambio |
|---|---|
| MP-07 | Se reescribe. Un elemento se oculta (`is_active` en falso) o se **elimina** (soft delete, recuperable solo desde la base). No se eliminan desde el editor el terreno, los edificios ni los espacios, porque los dos últimos se ligan a los catálogos de Edificios y Salones (MP-09). Eliminar un estacionamiento elimina también sus filas de cajones. Ocultar sigue igual. |
| MP-14 (nueva) | Una jardinera es un polígono de 3 a 60 esquinas, de al menos la superficie mínima de los polígonos, con todas sus esquinas dentro del contorno del terreno (0.5 m de tolerancia, sin el margen de 100 m de MP-11) y sin encimarse con ningún edificio activo: ninguna esquina de uno cae dentro del otro y sus lados no se cruzan. |
| MP-15 (nueva) | Un árbol es un punto dentro del contorno del terreno (0.5 m de tolerancia, sin el margen de 100 m de MP-11). El campus tiene a lo sumo 1,500 árboles. Un árbol no se agrega ni se mueve dentro de un edificio activo. Si queda dentro porque después se movió el edificio, no impide publicar (excepción a MP-12): se queda fuera de la publicación y el editor lo marca. |

Pegar puntos, medir y forzar la vista 2D no son reglas de negocio: son ayudas del editor.

### 6.3 El modo de dibujo (visor, `edit.js`)

**Cuándo está encendido.** Al abrir el formulario de un tipo que se dibuja: andador, fila de cajones, área verde, estacionamiento o jardinera.
- En un alta, el dibujo empieza solo.
- En una edición, se ven manijas en los puntos del elemento, listas para arrastrarse, y un botón «Redibujar» empieza de cero.

**Vista.** Al encenderse, el visor pasa a vista de arriba. En 3D las manijas se esconden y el visor dice «Cambia a la vista de arriba para dibujar». El botón 3D sigue disponible para revisar cómo queda.

**Puntos.**
- Cada toque agrega un punto al final.
- Un polígono se cierra tocando su primer punto o con «Terminar». Una línea termina con «Terminar» o con doble toque. Una fila de cajones termina sola en el segundo punto.
- «Deshacer punto» (y Ctrl+Z dentro del visor) quita el último.

**Manijas.**
- Arrastrar una manija mueve ese punto. Mientras se arrastra, la cámara no se mueve.
- En el centro de cada lado hay una manija chica: arrastrarla inserta un punto ahí.
- Una manija elegida se borra con Supr, si la forma conserva su mínimo de puntos.

**Formulario.** Cada cambio del dibujo escribe la lista de coordenadas (latitud y longitud) en los campos del formulario. Teclear un campo mueve su manija, por el camino que ya existe (`map-editor-preview`). Guardar sigue siendo el botón del formulario, que pasa por las Actions y las reglas. El dibujo nunca guarda solo.

**Medidas a la vista:**
- andadores: el largo de cada tramo y el largo total;
- polígonos: el área en m²;
- filas de cajones: el largo de la fila y el ancho de cada cajón (largo entre número de cajones), en color de advertencia si sale del rango de MP-10.

**Pegado (solo andadores).**
- Un punto tocado o arrastrado a 2 m o menos de un vértice de otro andador, de un tramo de otro andador o de una entrada se pega al más cercano de ellos.
- Se pega al vértice si lo hay, si no al tramo, si no a la entrada, y se marca mientras se pega.
- Con Alt presionado no se pega.
- Nunca se mueve el otro elemento.

**Fila de cajones.**
- Tocar el inicio y el fin llena las dos coordenadas.
- El número de cajones se propone con el largo entre el ancho usual del tipo y se puede editar. Anchos usuales: 2.5 m normal, 3.8 m discapacitados, 1.2 m motos.
- El lado y el tipo se cambian en el formulario y la vista previa de los cajones se redibuja al instante, con la misma malla que el Inicio (`stalls.js`). Hoy el editor no la usa (la fila se ve como una línea), así que esta ronda la carga en el modo de edición.

### 6.4 Editor (pantalla)

- **Pestañas:** Edificios, Entradas, Andadores, Áreas, Estacionamientos y Árboles. Espacios deja de ser pestaña.
  - Áreas suma las jardineras a terreno, estacionamientos, canchas y áreas verdes.
  - Una dirección vieja con `tab=spaces` abre Edificios.
- **Edificio → «Datos» | «Espacios».** El formulario de un edificio tiene esas dos secciones.
  - «Espacios» muestra un selector Piso 1 | Piso 2 (solo los pisos que tiene el edificio), la lista de sus espacios en ese piso y «Nuevo espacio».
  - Abrir un espacio muestra su formulario de siempre, con un «← Volver a <edificio>».
  - El visor abre el interior del edificio en el piso elegido y sigue los toques sobre los espacios, como hoy lo hace la pestaña Espacios.
- **Eliminar.** Botón «Eliminar» en el formulario de todo elemento que se puede eliminar (MP-07). Confirma con `x-modal`, que dice qué se elimina; en un estacionamiento, también cuántas filas se van con él. La pantalla sigue diciendo que nada cambia en el Inicio hasta publicar.
- **Pestaña Árboles.** No tiene lista de renglones: muestra cuántos árboles hay y la ayuda.
  - Con la pestaña abierta, tocar suelo libre agrega un árbol y lo guarda al instante, por la Action de alta con sus reglas y su bitácora.
  - Tocar un árbol lo elige: se arrastra para moverlo, o se quita con «Quitar árbol» o Supr. Mover o quitar también se guarda al instante, por sus Actions.
  - Un toque dentro de un edificio o fuera del terreno no agrega nada y dice por qué.
  - Los árboles que quedaron dentro de un edificio, porque el edificio se movió después, se ven en rojo, y la pestaña dice cuántos hay. No entran a la publicación ni la bloquean (MP-15). Se tocan y se quitan o se arrastran como cualquier otro.

### 6.5 Visor del Inicio (`app.js`)

- **Jardineras:** cada polígono se dibuja elevado 0.4 m, con su borde de guarnición (el material de los andadores) y la tapa de pasto. Para la cuadrícula de rutas son obstáculo, como un edificio.
- **Árboles:**
  - Desde esta ronda, toda publicación y todo borrador traen la lista de árboles, con una versión nueva del JSON (`v`). El mapa armado desde los archivos la trae también, leída de `arboles.json` (§6.6). Cada árbol se dibuja en su punto, sobre la jardinera si cae en una. Su tamaño sale de una función fija de sus coordenadas, así que no hace falta un campo.
  - Una lista vacía significa que no hay árboles: no se sortean. Eliminar todos los árboles deja el campus sin árboles.
  - Solo un JSON de una versión anterior, sin la lista (una publicación hecha antes de esta ronda y reactivada desde «Versiones»), usa el sorteo de hoy. Ese respaldo se va con la limpieza de la etapa 7.
  - En la base de desarrollo, donde la carga inicial ya corrió sin árboles, el borrador queda sin árboles hasta volver a correr la carga, que los agrega (§6.6).
- **Lo demás** se dibuja como hoy:
  - andadores de N puntos (ya soportados);
  - áreas verdes y estacionamientos dibujados (los mismos polígonos de siempre);
  - cajones (`stalls.js`).
- **Peso:** lo nuevo del Inicio respeta el presupuesto de §3, y el PR reporta los bytes del JSON y de `main-*.js` antes y después.

### 6.6 Carga inicial: los árboles de hoy

Los árboles de hoy salen de la cuadrícula de rutas del visor, así que no se pueden recalcular fuera del navegador sin copiar ese código.

Se capturan una sola vez: se corre el visor con el mapa de hoy, se leen las posiciones que genera su sorteo y se guardan en `public/ubicatec/geo/arboles.json`, junto a los demás archivos del mapa viejo. Son geometría pública como ellos, y se van con ellos en la etapa 7.

Con ese archivo:
- `facilities:import-campus-map` crea un elemento `tree` por posición cuando el campus no tiene árboles. Así correr la carga otra vez no los duplica, y en la base de desarrollo, donde la carga ya corrió, los agrega.
- El mapa armado desde los archivos (`LegacyCampusMap`) lee el mismo archivo, así que la publicación importada sigue siendo idéntica a la armada desde los archivos (lo fija la prueba de hoy).

La posición de cada árbol no cambia. Su tamaño sí puede cambiar, porque pasa a salir de sus coordenadas (§6.5).

### 6.7 Permisos

`facilities.map.edit` cubre dibujar, eliminar, agregar y quitar árboles. Eliminar no pide permisos de catálogo, porque edificios y espacios no se eliminan desde aquí.

## 7. Etapas

| # | Etapa | Qué entrega |
|---|---|---|
| 1 | Eliminar, espacios por edificio y fondos de cajón | Los fondos propuestos de 6 m (autos y discapacitados) y 4 m (motos) con MP-10 al día; MP-07 reescrita y la Action de eliminar, con su cascada a filas; el botón y su modal; la pestaña Espacios dentro del edificio |
| 2 | Motor de dibujo | Modo de dibujo en `edit.js` (vista 2D, puntos, cerrar o terminar, deshacer, manijas, insertar y borrar puntos, medidas) conectado al formulario; aplicado a andadores (con pegado), áreas verdes, estacionamientos y filas de cajones |
| 3 | Jardineras | Tipo, MP-14, alta y edición con dibujo, dibujo en el Inicio, obstáculo en las rutas |
| 4 | Árboles | Tipo, MP-15, captura de `arboles.json`, carga inicial, lista en la publicación, árboles como datos en el Inicio con respaldo, pestaña Árboles |

El orden va de lo que no toca el visor a lo que más lo toca. La etapa 4 depende de la 3, para que un árbol se pinte sobre una jardinera.

## 8. Pruebas

- **Unit y feature:**
  - las Actions de eliminar (cascada, bitácora, publicación sin eliminados) y de árbol;
  - MP-07, MP-14 y MP-15, cada una con una prueba que la nombra;
  - las formas nuevas en la publicación;
  - la carga inicial con árboles, idempotente y sin duplicar;
  - el JSON idéntico entre la publicación importada y la armada desde los archivos.
- **Livewire:**
  - el edificio con «Datos | Espacios»;
  - `tab=spaces` abre Edificios;
  - el modal de eliminar;
  - la pestaña Árboles (alta al toque, quitar, regla rota);
  - la prueba negativa de alcance: otro rol no edita ni elimina.
- **Navegador:**
  - dibujar un andador tocando el visor en 2D, pegarlo a uno existente y guardarlo;
  - arrastrar una manija y que cambie la coordenada del formulario;
  - insertar un punto en un lado;
  - dibujar una fila de cajones y verla al instante;
  - una jardinera en el Inicio;
  - agregar y quitar un árbol;
  - un árbol que queda dentro de un edificio sale en rojo en el editor y no entra a la publicación;

  Las pruebas de navegador del editor siguen partidas en archivos de no más de unos 150 s en CI, con sus tiempos en `tests/.pest/shards.json`.
- **Peso:** el PR mide y reporta el JSON publicado y `main-*.js`.

## 9. Modelos de IA por tarea

La decisión de la ronda 1 sigue en pie: Fable para lo difícil (el motor de dibujo, el pegado y los árboles en el visor), Sonnet para lo de rutina (Actions, reglas, formularios, pruebas) y Haiku para lo mecánico.

## 10. Lo que queda a quien lo construya

- La llave de las listas nuevas en el JSON (por ejemplo `pl` para jardineras y `tr` para árboles) y su forma exacta.
- Cómo se capturan las posiciones del sorteo de hoy para `arboles.json`: por ejemplo, una prueba de navegador que lee lo que el visor generó.
- El dibujo exacto de las manijas, del punto pegado y de las etiquetas de medida, con los tokens de `DESIGN.md`.
- La función de tamaño de un árbol a partir de sus coordenadas.
- Cómo se ve en el visor del editor un árbol elegido.

## 11. Decisiones tomadas por quien escribió este diseño (el usuario puede cambiarlas)

1. No se eliminan desde el editor el terreno, los edificios ni los espacios; esos se ocultan. Las demás clases sí se eliminan.
2. Eliminar un estacionamiento elimina sus filas de cajones, con el número en el modal. Bloquear hasta borrar las filas una por una habría sido más molesto.
3. Insertar un punto arrastrando la manija del centro de un lado, y borrar un punto con Supr. Sin eso, corregir un andador de muchos puntos obliga a redibujarlo.
4. Alt desactiva el pegado, para el caso raro de querer un punto cerca de otro andador sin unirlo.
5. Pegar sirve para que los andadores queden continuos, sin huecos de suelo abierto entre ellos. No hay aviso de andador suelto: las rutas también cruzan suelo abierto, así que un andador suelto se sigue usando.
6. Anchos usuales para proponer el número de cajones: 2.5 m normal, 3.8 m discapacitados y 1.2 m motos. Siempre son editables.
7. Árboles:
   - se guardan al instante en su pestaña, sin formulario por árbol;
   - el tope es de 1,500 (hoy hay hasta 380);
   - el tamaño sale de sus coordenadas, así que los árboles de hoy pueden cambiar de tamaño pero no de lugar.
8. Las jardineras van en la pestaña Áreas, sin nombre, como un área verde. Los árboles tienen una pestaña propia, la última de la barra.
9. Las jardineras son obstáculo para las rutas. Los árboles no, como hoy.
10. MP-14 y MP-15 piden estar dentro del contorno del terreno, sin el margen de 100 m de MP-11, porque fuera del terreno no hay suelo dibujado. Solo cuentan los edificios activos: uno oculto no se publica.
11. Un árbol que queda dentro de un edificio porque el edificio se movió no bloquea la publicación: se queda fuera y se marca en rojo. Un árbol no vale detener una publicación, y la pestaña Árboles no tiene lista donde marcarlo como error.
