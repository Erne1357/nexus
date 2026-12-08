# Editor del mapa del campus — diseño

**Fecha:** 3 de diciembre de 2026 · **Estado:** aprobado por el usuario el 4 de diciembre de 2026 · **Planes:** `docs/superpowers/plans/2026-12-04-editor-del-mapa-1-base.md` y `-2-editor.md` · **Módulo:** Facilities (lo consume Scheduling) · **Riel propuesto:** `riel/editor-mapa`

## 1. Intención

Que un admin mantenga el mapa del campus desde Nexus, sin programador: edificios, salones y demás espacios, entradas, andadores, áreas y estacionamientos con sus cajones, además de la foto y la descripción de cada lugar.

El mapa es el Inicio de todo el que entra a Nexus. Por eso el editor no puede volverlo más lento ni más pesado: el mapa público sigue bajando un recurso chico y guardable en el navegador.

## 2. Cómo funciona hoy

- **Geometría:** archivos fijos del repositorio en `public/ubicatec/geo/`.
  - `piso0.json`: 25 edificios, 3 estacionamientos y 5 canchas, en latitud y longitud.
  - `piso1.json` y `piso2.json`: 331 y 166 espacios interiores, en latitud y longitud.
  - `accesos.json`: 384 tramos de andador con ancho, 44 entradas y 5 áreas verdes, ya en metros. Trae también `plazas` (vacío) y `theta` (sin uso).
- **Textos y fotos:** escritos a mano en `resources/js/ubicatec/data.js` (`BINFO`, `SPACE_INFO`, `DEPT_IMG`): categoría, descripción, foto, teléfono, palabras de búsqueda, altura y departamentos de cada edificio. Las 29 fotos son archivos de `public/ubicatec/img/`.
- **Base de datos:** solo el catálogo. `buildings` y `rooms` guardan clave y nombre, y se ligan al mapa con `map_key`: el nombre del polígono para el edificio y `<polígono>|<nombre del espacio>` para el salón. `departments.map_key` usa la misma forma para la oficina del departamento.
- **Datos académicos:** `CampusMapQuery` (Scheduling) los embebe en la página como JSON, con caché por huella. Ahí viajan el nombre y la clave de catálogo de cada edificio y salón, con llave `map_key`.
- **El navegador** proyecta latitud y longitud a metros (`proj` en `data.js`), gira 180° el edificio Guillot (`ROT_FIX`) y deduce el deporte de una cancha por su nombre.

Medido con los datos de hoy: los cuatro archivos pesan 303 KB (28.5 KB con gzip). Todo en un solo archivo, ya en metros y con dos decimales, pesa 92 KB (21.5 KB con gzip).

## 3. Metas, no metas y anti-metas

### Metas

1. Todo lo que dibuja el mapa sale de la base de datos. Después de la primera etapa el mapa se ve igual que hoy.
2. El admin agrega, modifica y oculta:
   - edificios: forma, datos, descripción y foto;
   - espacios interiores: salones, laboratorios, oficinas, baños, escaleras, elevadores y los demás tipos que ya existen;
   - entradas;
   - andadores;
   - áreas: estacionamientos, canchas, áreas verdes y el terreno del campus;
   - filas de cajones dentro de un estacionamiento.
3. Las coordenadas se teclean como «latitud, longitud». Un polígono nuevo abre con 4 esquinas y se le pueden agregar más.
4. Un espacio interior tiene que caer dentro del contorno de su edificio.
5. Los cambios se guardan como borrador y solo llegan al mapa público al publicar. Se puede volver a activar una publicación anterior.
6. El mapa público no pesa más que hoy y, mientras no haya una publicación nueva, las visitas repetidas no bajan la geometría otra vez.

### No metas (primera versión)

- Dibujar con clics o arrastrar esquinas. La captura es tecleada.
- El mapa de otro campus. La estructura lleva `campus_id`, pero solo se construye Campus I.
- Tipos que el admin pueda crear. La lista de tipos es fija.
- Conteo o disponibilidad de cajones. Los cajones son solo dibujo.
- Cajones en batería (en ángulo). Solo perpendiculares a su fila.
- Más de dos pisos por edificio. El visor solo dibuja y rutea las plantas 1 y 2, y el campus nunca ha necesitado una tercera (decisión del usuario, 4 de diciembre de 2026).
- Galería de fotos. Es una foto por lugar.
- Un botón para descartar todo el borrador. Un error se corrige editando o volviendo a mostrar el elemento.
- Revisar que dos espacios del mismo piso no se encimen.
- Mover un espacio, una entrada o una fila de cajones a otro edificio o estacionamiento. Se oculta y se crea otro.
- Corregir los datos actuales. Se importan como están.
- Mejoras de rendimiento ajenas al editor (el dibujo continuo a 60 cuadros, el JSON académico embebido).

### Anti-metas

- Que el Inicio pese más o haga más peticiones que hoy.
- Que un elemento a medio capturar se vea en el mapa público.
- Que cambie algún `map_key` existente y se rompa la liga con salones, departamentos o clases.
- Borrar físicamente un elemento.

## 4. Restricciones del proyecto

- Las escrituras pasan por Actions (transacción, bitácora, evento); las lecturas, por Queries; la autorización, por Policies con `AuthorizesActor`.
- Llaves UUIDv7, `is_active` y soft deletes. Componentes Livewire MFC con MaryUI. Sin diálogos del navegador.
- Migraciones expand/contract: durante el despliegue conviven el release anterior y el nuevo. Los archivos de `public/ubicatec/geo/` no se borran en el release que deja de usarlos.
- Los datos no van en migraciones. La carga inicial es un comando de Artisan de una sola vez, idempotente y con `--dry-run`, anotado en `docs/operacion/despliegue.md`.
- Sin dependencias nuevas.
- «Sin API para la UI»: la publicación se sirve como un recurso versionado, equivalente a los `geo/*.json` de hoy. Esa decisión se anota en ADR-0030.
- Cada regla nueva lleva id en `docs/dominio/reglas-de-negocio.md` y una prueba que la nombra. `docs/dominio/modelo-de-datos.md` se actualiza con las tablas nuevas.
- Octane: nada con estado en singletons.
- `phpunit.xml` apaga el visor 3D; las pruebas de navegador del mapa lo encienden.

## 5. Enfoques considerados

| Enfoque | Qué es | A favor | En contra |
|---|---|---|---|
| A. Una tabla por tipo | Columnas nuevas en `buildings` y tablas aparte para espacios, áreas, andadores, entradas y cajones | La base valida cada tipo; es la forma de los catálogos | Cinco tablas con sus acciones, permisos, pantalla y pruebas casi iguales |
| **B. Una tabla de elementos** | Una fila por elemento con tipo, puntos y ligas al catálogo | Un solo juego de acciones y un solo formulario; todo tipo hereda ocultar, bitácora, vista previa y selección | Los datos propios de cada tipo se validan en código |
| C. Documento con versiones | Cada guardado es una copia completa del mapa | Lo más simple; descartar el borrador sale gratis | La bitácora no dice qué cambió; dos admins se pisan; la liga al catálogo sigue siendo texto |

**Elegido por el usuario: B** (3 de diciembre de 2026). Es el que menos código pide y respeta las acciones con bitácora por cambio. Su límite aceptado: no hay «descartar todo el borrador».

## 6. Diseño

### 6.1 Datos

**Tabla `map_elements`** (Facilities). Es el borrador: lo que el admin ve y edita.

| Columna | Tipo | Uso |
|---|---|---|
| `id` | uuid v7 | |
| `campus_id` | uuid, FK | Campus del mapa |
| `kind` | string (enum `MapElementKind`) | Tipo del elemento |
| `key` | string | Identificador estable dentro del mapa. No cambia al renombrar |
| `name` | string, nulo | Nombre que se muestra. Andadores y áreas verdes no tienen |
| `building_id` | uuid, FK a `buildings`, nulo | El edificio del catálogo: el propio (tipo edificio) o el que contiene al elemento (espacios y entradas) |
| `floor` | smallint, nulo | Piso de un espacio interior, desde 1 |
| `room_id` | uuid, FK a `rooms`, nulo, único | El salón del catálogo de un espacio que da clase |
| `parent_id` | uuid, FK a `map_elements`, nulo | El estacionamiento de una fila de cajones |
| `points` | jsonb | Lista de pares `[latitud, longitud]`: contorno, línea, un punto o dos puntos, según el tipo |
| `attributes` | jsonb | Datos propios del tipo (abajo) |
| `position` | integer | Orden estable de los elementos: el de la carga inicial y, después, el de alta. El visor depende del orden (a nombre repetido, gana el primero) |
| `is_active` | boolean | `false` es «oculto del mapa» |
| `deleted_at`, marcas de tiempo | | Convención; el editor no borra |

**Tipos** (`MapElementKind`), con el código numérico que ya usa el mapa entre paréntesis:

- Edificio (0).
- Espacios: salón (3), laboratorio (12), oficina (6), baños (5), baños de hombres (8), baños de mujeres (9), escalera (2), elevador (10), pasillo (4), bodega (14), punto de venta (11), área de descanso (13).
- Áreas: estacionamiento (7), cancha (15), área verde. Una cancha o un estacionamiento con edificio y piso es interior; hoy hay uno de cada uno.
- Terreno del campus (la «sombra» del campus): el contorno del suelo sobre el que va todo. Hay uno solo por campus y no se oculta. Pedido del usuario del 4 de diciembre de 2026.
  - Hoy no existe como dato: el navegador lo calcula como la envolvente de edificios y áreas (12 esquinas, 543 × 481 m) más 18 m de margen.
  - La carga inicial guarda ese mismo contorno, así que el mapa se ve igual. Desde ahí el admin lo teclea como cualquier polígono y el mapa dibuja el suelo con él; la banqueta que lo rodea sigue saliendo 3 m más afuera.
- Entrada, andador y fila de cajones.

**`attributes` por tipo:**

| Tipo | Atributos |
|---|---|
| Edificio | categoría (Salones, Departamentos, Laboratorios, Administrativo, Servicios, Deportes, Comida), pisos (1 o 2), altura en metros (opcional; si falta son 6 m por piso), descripción, teléfono, palabras de búsqueda, departamentos que lo usan (claves), foto |
| Espacio | descripción, palabras de búsqueda y foto, opcionales |
| Entrada | estimada (sí o no). Hoy 39 de las 44 son «Acceso estimado»: el mapa las pinta en gris y la ruta lo dice |
| Andador | ancho en metros. Hoy los 384 tramos tienen 2 puntos y anchos de 2.6 a 6.5 m |
| Cancha | deporte: fútbol, fútbol americano, béisbol o basquetbol |
| Fila de cajones | número de cajones; tipo (normal, discapacitados, motos); lado hacia el que salen los cajones, visto del inicio al fin de la fila (izquierda, derecha o ambos, para filas espalda con espalda); fondo del cajón en metros (por omisión 5 m, y 2.2 m para motos). El ancho de cada cajón resulta del largo de la fila entre el número de cajones |

**`key`** conserva las llaves de hoy:
- Edificio: el nombre de su polígono, igual a `buildings.map_key`.
- Espacio: su nombre crudo, de modo que `<key del edificio>|<key del espacio>` sigue siendo el `rooms.map_key` y el `departments.map_key` actuales.
- Un elemento nuevo recibe su `key` del nombre con el que nace; un salón o laboratorio, de su clave de catálogo, como los de hoy (el espacio «105» es el salón 105). Si ya existe en ese edificio se le agrega `#2`, `#3`… El admin nunca la teclea ni la ve.
- Los identificadores de los espacios dentro del mapa pasan a salir de su `key`, no de su posición en el archivo. Efecto de una sola vez: los favoritos y recientes de espacios guardados en el navegador, y los enlaces directos a un espacio, dejan de apuntar. Los de edificios no cambian.

El nombre y la clave que muestra el mapa para un edificio o un salón con catálogo siguen saliendo del catálogo (`buildings`, `rooms`) por `CampusMapQuery`, como hoy.

**Tabla `map_publications`.** Cada publicación es una fila: `campus_id`, `hash` del contenido, `payload` (el JSON exacto que se sirve), quién publicó y cuándo, y `is_live` (una sola viva por campus, con índice único parcial). Se conservan las últimas 20.

### 6.2 Publicación

- **`PublishCampusMap` (Action):** revisa que todo el borrador cumpla las reglas (6.3, «Cuando cambia el contenedor»), toma los elementos activos, proyecta latitud y longitud a metros con las mismas constantes que hoy usa `data.js`, redondea a centímetros, arma el JSON compacto, lo guarda como publicación viva y deja bitácora.
- **`ActivateMapPublication` (Action):** vuelve viva una publicación anterior. El borrador no cambia.
- **Proyección:** las constantes del origen pasan a una sola clase de PHP (`MapProjection`). El navegador deja de proyectar.
- **Contenido:** edificios, espacios, áreas, andadores, entradas, áreas verdes, filas de cajones y el punto de partida por omisión. Ese punto sigue la regla de hoy: el centro del estacionamiento cuyo nombre contiene «principal». Los elementos van con su `key`; los nombres crudos de espacios, como hoy.
- **Fotos:** cada elemento con foto lleva su dirección completa en la publicación.
- **Cómo se sirve:** una ruta con sesión, `GET /mapa/{hash}.json`, responde el `payload` desde la caché (Valkey) con `Cache-Control: private, max-age=31536000, immutable`. La dirección cambia con cada publicación, así que el navegador la guarda para siempre.
- **La página** recibe la dirección de la publicación viva en el marco del mapa (`stage.blade.php`). Ese dato va fuera de la caché de 30 días de `CampusMapQuery`.
- **Sin publicación todavía:** el servidor arma el mismo JSON a partir de los archivos de hoy (6.6). El mapa nunca se queda sin geometría, ni en un despliegue ni en una instalación nueva.

### 6.3 Editor

**Pantalla** `Editor del mapa`, en Administración, solo para quien tenga el permiso (6.5).

```
┌ Editor del mapa ───────────────────── Cambios sin publicar: 3   [Publicar] ┐
│ Edificios │ Espacios │ Entradas │ Andadores │ Áreas │ Estacionamientos     │
├──────────────────────────────────┬─────────────────────────────────────────┤
│ Edificio Y · Lab. de Mecatrónica │                                         │
│ Nombre    [...................]  │                                         │
│ Clave [Y]   Categoría [Labs ▾]   │      Vista previa en 2D del borrador    │
│ Pisos [1]   Altura [    ] m      │      (lo que editas, resaltado)         │
│ Descripción [.................]  │                                         │
│ Foto  meca.webp [Cambiar][Quitar]│                                         │
│ Esquinas (latitud, longitud)     │                                         │
│  1 [31.720694, -106.423461]      │                                         │
│  2 [...]   3 [...]   4 [...]     │                                         │
│  [+ Agregar esquina]             │                                         │
│  [Guardar]   [Ocultar del mapa]  │                                         │
└──────────────────────────────────┴─────────────────────────────────────────┘
```

- **Izquierda:** la lista de la pestaña (búsqueda y filtro de ocultos) y, al elegir un elemento o dar de alta, su formulario.
- **Derecha:** el mismo visor del mapa, en vista 2D, leyendo el borrador.
- **Publicar** abre un `x-modal` de confirmación con el número de cambios. Un apartado «Versiones» lista las publicaciones y deja activar una anterior.
- **«Cambios sin publicar»** cuenta los elementos modificados después de la publicación viva.

**Campos por pestaña:**

| Pestaña | Campos |
|---|---|
| Edificios | clave y nombre (catálogo), categoría, pisos, altura, descripción, teléfono, palabras de búsqueda, departamentos, foto, esquinas (mínimo 3) |
| Espacios | edificio, piso, tipo, nombre, esquinas, descripción y foto opcionales. Si el tipo es salón o laboratorio: clave, tipo de salón, capacidad y departamento dueño (catálogo) |
| Entradas | edificio, nombre, una coordenada |
| Andadores | ancho, puntos (mínimo 2) |
| Áreas | tipo (estacionamiento, cancha, área verde), nombre, esquinas, deporte si es cancha. Aquí va también el terreno del campus: uno solo, sin alta ni ocultar, solo sus esquinas |
| Estacionamientos | las filas de cajones de un estacionamiento: inicio y fin de la fila, número de cajones, tipo, lado, fondo |

**Tres ayudas que la captura tecleada vuelve necesarias:**

1. **Vista previa de lo tecleado.** Mientras se llena el formulario, el visor dibuja encima el contorno del elemento en edición, antes de guardar. Al guardar, el visor recarga el borrador.
2. **Clic en el visor para elegir.** Tocar un elemento abre su formulario. Hace falta sobre todo para los 384 andadores, que no tienen nombre.
3. **Clic para leer una coordenada.** Tocar un punto del visor muestra su «latitud, longitud» con un botón para copiar. No dibuja nada.

**Reglas de captura:**

- Cada coordenada es un campo «latitud, longitud» que acepta lo que se copia de Google Maps. Se rechaza lo que no se pueda leer.
- **Dentro del campus:** toda coordenada cae dentro del terreno del campus o a no más de 100 m de su contorno (decisión del usuario, 4 de diciembre de 2026). Así se detecta un par invertido o un dígito mal tecleado. Con el terreno de hoy pasa todo lo actual: lo más alejado son andadores a unos 20 m del contorno.
- Las esquinas del propio terreno no tienen contra qué medirse: se rechaza la que caiga a más de 1.5 km del origen del campus.
- Un polígono lleva entre 3 y 60 esquinas.
- **Espacio dentro del edificio:** cada esquina cae dentro del contorno de su edificio, con 0.5 m de tolerancia. Con esa tolerancia pasan los 497 espacios actuales; hoy 3 se salen, por 26 cm como máximo. El piso es 1 o 2 y no puede ser mayor que los pisos del edificio.
- **Entrada:** a no más de 10 m del contorno de su edificio. Las 44 de hoy quedan a 4.3 m o menos. Una entrada importada conserva su marca de «estimada»; cuando el admin la guarda, o da de alta una, deja de serlo.
- **Fila de cajones:** sus dos puntos caen dentro de su estacionamiento, con la misma tolerancia; de 1 a 200 cajones; el ancho que resulta por cajón va de 0.8 a 4 m.

**Cuando cambia el contenedor.** Las reglas anteriores se revisan al guardar el elemento de adentro. Si lo que cambia es el contenedor, la regla es otra, para que se pueda mover un edificio sin quedar atorado:

- Cambiar el contorno de un edificio, de un estacionamiento o del terreno del campus se guarda aunque deje elementos fuera. El editor avisa cuántos quedaron fuera y los marca en la lista.
- Bajar los pisos de un edificio por debajo del piso de alguno de sus espacios activos sí se rechaza, con error en el campo.
- **Publicar revisa todo el borrador.** Si algún elemento activo rompe una regla, no publica y lista cuáles. El borrador es el lugar de los estados intermedios; el mapa público nunca los ve.

**Catálogo.** Regla confirmada por el usuario: un salón o laboratorio dibujado en el mapa existe también en el catálogo de Salones.

- Al guardar un edificio o un espacio de tipo salón o laboratorio, el editor llama a las Actions que ya existen (`CreateBuilding`, `UpdateBuilding`, `CreateRoom`, `UpdateRoom`).
- Se busca por clave en el campus, con la misma regla que `SyncCampusMap`: si el registro existe y no está en el mapa, se liga; si no existe, se crea; si ya está ligado a otro elemento, es un error sobre el campo de la clave.
- El catálogo cambia al guardar. El dibujo del mapa cambia al publicar.
- Los demás tipos (baños, escaleras, oficinas…) viven solo en el mapa.

Después del primer guardado, el elemento queda ligado al mismo registro del catálogo, del que cuelgan las clases y la historia:

- **Cambiar la clave** de un edificio o salón ya ligado renombra ese registro (`UpdateBuilding`, `UpdateRoom`). No liga ni crea otro.
- **«Nombre»** de un salón o laboratorio es el nombre del catálogo (`rooms.name`), que es el que muestra el mapa. Puede ir vacío: el mapa muestra entonces «Salón» y su clave, como hoy.
- **El edificio de un espacio no se cambia** después del alta, porque su `map_key` lleva el edificio. Tampoco el de una entrada ni el estacionamiento de una fila de cajones. El piso sí se puede cambiar.
- **El tipo:** entre salón y laboratorio se cambia libremente. Un espacio de otro tipo puede volverse salón o laboratorio; ahí pide los datos del catálogo y aplica la búsqueda por clave. Un espacio con salón del catálogo no puede pasar a un tipo sin catálogo: se oculta y se crea otro.

**Ocultar.** «Ocultar del mapa» pone `is_active` en falso. El elemento sigue en la lista del editor, marcado, y «Mostrar» lo regresa. Ocultar un edificio deja fuera de la publicación a sus espacios y entradas. No toca el catálogo: activar o desactivar un edificio o un salón del catálogo sigue en sus pantallas de siempre. Las clases de un salón que ya no está en el mapa se muestran como «Sin salón en el mapa», como hoy.

### 6.4 Fotos

- Una foto por edificio o espacio. Entra un jpg, png o webp de hasta 10 MB.
- Se normaliza con GD, con las mismas defensas que `PhotoNormalizer` (tope de píxeles y de lado). Sale una imagen apaisada de 1280 px de ancho como máximo. Se reusa o se generaliza esa clase; no se copia.
- Se guarda en un disco nuevo, `map_photos`, bajo `storage/app`, que en producción ya es un volumen compartido.
- Se sirve por una ruta con sesión cuya dirección incluye la versión del archivo, con caché larga.
- Las 29 fotos actuales no se mueven: el elemento importado apunta al archivo de `public/ubicatec/img/`. Cambiar la foto guarda la nueva en el disco; quitarla solo borra la referencia.

### 6.5 Permisos

- Un permiso nuevo en `FacilitiesPermission`: `facilities.map.edit` («Editar y publicar el mapa del campus»), con dimensión de campus.
- No se concede de fábrica a ningún puesto: el admin ya lo tiene por ser admin. La concesión de la Subdirección hoy es `FacilitiesPermission::cases()`; se cambia por la lista explícita de los permisos actuales para que no reciba el nuevo.
- `MapElementPolicy` decide el acceso a la pantalla, a la ruta del borrador y a cada acción.
- Prueba negativa de alcance: la Subdirección y el docente no entran a la pantalla ni a la ruta del borrador.

### 6.6 Carga inicial y convivencia con lo actual

- **Lector de los archivos actuales** (`LegacyCampusMap`): lee `piso0`, `piso1`, `piso2` y `accesos.json`, más un archivo de datos PHP con lo que hoy está en `BINFO`, `SPACE_INFO` y `DEPT_IMG`. Entrega la lista de elementos en latitud y longitud.
  - Aplica una sola vez lo que hoy hace el navegador: el giro de 180° del edificio Guillot (contorno, espacios y entradas) y el deporte de cada cancha según su nombre.
  - Convierte a latitud y longitud lo que hoy está en metros (andadores, entradas, áreas verdes).
  - `plazas` y `theta` no se importan.
- **Sin publicación viva**, la ruta de la publicación sirve el JSON armado con ese lector. Así el mapa funciona desde el despliegue, antes de correr el comando, y en desarrollo y pruebas sin pasos extra.
- **Comando `facilities:import-campus-map`** (`--dry-run`; el campus va por argumento, `C1` por omisión):
  1. Corre primero `SyncCampusMap` con su dataset de siempre, que es quien crea y liga los 25 edificios y los 180 salones y laboratorios con sus `map_key`. Así el comando sirve igual en producción que en una instalación nueva, la demo o las pruebas.
  2. Guarda los elementos con las Actions del editor y los liga a `buildings` y `rooms` por su `map_key`.
  3. Un salón o laboratorio que aun así no encuentre su registro (un salón borrado, una clave ocupada) se importa sin liga y sale en el reporte del comando. La regla de «todo salón del mapa tiene catálogo» aplica a lo que se captura en el editor.
  4. Publica.

  Idempotente: un elemento que ya existe (por tipo, edificio y `key`; para lo que no tiene `key` propia, por sus puntos) no se duplica. Una corrida posterior no publica un borrador que el admin no haya publicado: solo publica si dio de alta algún elemento o si el campus aún no tiene publicación viva. Se corre una vez en producción después de un respaldo y se anota en «Comandos de una sola vez».
- **`SyncCampusMap` después de la carga.** Esa Action corre en cada `imports:migrate-sii` (paso `mapa`), y esa migración se repite en el corte oficial. Hoy reescribe el catálogo desde un dataset fijo: renombra y reactiva edificios, regresa salones a su edificio, crea los que falten y desactiva los edificios de Campus I que no están en el dataset y no tienen salones activos, lo que incluiría uno recién creado en el editor. Con el editor eso ya no vale. **Cuando el campus tiene edificios en el mapa del editor, manda el editor:**
  - no renombra, crea ni reactiva edificios o salones a partir del dataset;
  - solo regresa a su edificio y a su `map_key` los salones ligados a un elemento, que es lo que una corrida nueva del paso `aulas` deshace;
  - «edificio del mapa» pasa a ser «edificio con elemento»: uno creado en el editor no se desactiva.

  El reparto por letra de Campus II y el contacto de los departamentos no cambian. El cambio vive en Facilities; el paso `mapa` de Imports solo ajusta su reporte, y se avisa a quien lleva Imports en el issue (CLAUDE.md, regla dura 3).
- **Limpieza posterior** (otro release): se borran los archivos de `public/ubicatec/geo/`, el lector y el archivo de datos, cuando ningún release vivo los use.

### 6.7 Cambios en el mapa (JavaScript)

- `data.js`: `load()` baja una sola dirección (la de la publicación o la del borrador) y arma la misma estructura que hoy. Se van la proyección, `BINFO`, `SPACE_INFO`, `DEPT_IMG` y `ROT_FIX`.
- `app.js`:
  - dibuja las filas de cajones (rayas pintadas; azul para discapacitados; cajón corto para motos) en una o dos mallas unidas para todo el campus;
  - toma el deporte de la cancha del dato, no del nombre;
  - dibuja el suelo y arma la cuadrícula de la ruta con el terreno del campus que viene en la publicación, en lugar de calcular la envolvente. La cámara de inicio y la luz no cambian de lugar;
  - gana un modo de edición, con la forma del modo «elegir» que ya existe (`enablePick`): dibujar el contorno en edición, avisar qué elemento se tocó y avisar la coordenada del punto tocado.
- El resto del mapa no cambia: ruta, etiquetas, búsqueda, ocupación, modo noche y el selector de salón.

### 6.8 Reglas de negocio nuevas

Se agregan a `docs/dominio/reglas-de-negocio.md` con los siguientes ids libres de la serie MP:

1. El mapa público muestra la publicación viva; los cambios del editor no se ven hasta publicar.
2. Solo quien tiene el permiso del mapa (de fábrica, el admin) edita y publica.
3. Un elemento del mapa no se borra: se oculta y se puede volver a mostrar.
4. Un espacio interior cae dentro del contorno de su edificio (tolerancia de 0.5 m).
5. Un salón o laboratorio del mapa tiene su salón en el catálogo.
6. Una fila de cajones cae dentro de su estacionamiento.
7. Toda coordenada del mapa cae dentro del terreno del campus o a no más de 100 m de su contorno.
8. No se publica un borrador con algún elemento activo que rompa una regla.
9. Con edificios en el mapa del editor, la normalización del catálogo (`SyncCampusMap`) sigue al editor y no al dataset fijo.

## 7. Etapas

El trabajo de cada etapa se commitea directo en el riel `riel/editor-mapa`, que está publicado. El único PR es el del riel hacia `develop` (#1025).

| Etapa | Qué entrega | Se ve |
|---|---|---|
| 1 | El servidor arma la publicación desde los archivos actuales y el mapa lee ese único JSON | Nada: el mapa es idéntico |
| 2 | Tablas, modelo, Actions genéricas (crear, modificar, ocultar, mostrar), publicar y activar, permiso, comando de carga inicial | Nada |
| 3 | Pantalla del editor con Edificios (datos, foto, esquinas), vista previa, selección con clic, lector de coordenadas, publicar y versiones | El editor |
| 4 | Espacios interiores, con el catálogo de Salones y la validación dentro del edificio | Pestaña Espacios |
| 5 | Entradas, andadores y áreas | Tres pestañas |
| 6 | Filas de cajones y su dibujo | Estacionamientos |
| 7 | Limpieza de los archivos y el lector actuales (release posterior) | Nada |

## 8. Pruebas

- **Unit:** proyección de ida y vuelta; punto dentro de polígono con tolerancia; armado de la publicación; reglas por tipo.
- **Mapa idéntico (etapa 1):** el JSON armado desde los archivos actuales tiene 25 edificios, 497 espacios, 8 áreas, 384 andadores, 44 entradas y 5 áreas verdes, con cada punto a menos de 1 cm de lo que hoy calcula `data.js`, y Guillot ya girado.
- **Feature:** Actions (bitácora y eventos), publicar y activar, la ruta de la publicación (sesión, encabezados de caché, 404 con un hash desconocido, respaldo sin publicación), el comando (idempotente, `--dry-run`), el componente del editor (errores por campo, alta del salón en el catálogo) y la prueba negativa de alcance.
- **Navegador:** un flujo del admin (cambia la descripción de un edificio, publica y el Inicio la muestra). `CampusMapTest` sigue en verde.
- Cada regla nueva tiene una prueba que la nombra.

## 9. Modelos de IA por tarea

Pedido del usuario: el plan asigna a cada tarea el modelo que le corresponde.

| Modelo | Tareas |
|---|---|
| El más capaz | Etapa 1 completa (conversión y prueba de identidad); el motor genérico de la etapa 2; el modo de edición del visor en la etapa 3; el dibujo de los cajones; la revisión cruzada de cada PR |
| Intermedio | Formularios, reglas y pruebas por tipo (etapas 4 a 6); la pantalla del editor; la Policy; el comando |
| El más económico | Pasar `BINFO` a un archivo de datos PHP; actualizar la documentación (modelo de datos, reglas, plan, ADR); la limpieza de la etapa 7 |

## 10. Lo que queda a quien lo construya

- Los nombres exactos de las llaves del JSON compacto.
- Cómo se reparte el editor en componentes Livewire.
- Si `PhotoNormalizer` se generaliza con parámetros o se extrae lo común.
- El número de tarea en `docs/plan/` y los ids libres de las reglas.
- Dónde entra la carga inicial en la demo por puntos.
- La foto que hoy da `DEPT_IMG` a la ficha de un departamento: en qué elemento se guarda, sin que la ficha cambie.
- En qué pestaña se editan la cancha y el estacionamiento que hoy son interiores (lo natural es Espacios).
- El texto de la ruta que hoy dice «(declarado en el repo)».

## 11. Decisiones tomadas por quien escribió este diseño

El usuario las puede corregir:

- **`SyncCampusMap` sigue al editor** una vez que hay edificios en el mapa del editor (6.6). Es la que más conviene revisar: toca lo que pasa en el corte oficial del SII.
- **Publicar se niega** si el borrador rompe una regla; cambiar un contorno sí se guarda aunque deje elementos fuera (6.3).
- Después del primer guardado: cambiar la clave renombra el registro del catálogo; el edificio de un espacio no se cambia; un espacio con salón del catálogo no puede pasar a un tipo sin catálogo (6.3).
- La carga inicial corre primero `SyncCampusMap`; lo que no encuentre su salón se importa sin liga y se reporta (6.6).
- Una entrada deja de ser «estimada» cuando el admin la guarda.
- Los cajones salen a la izquierda, a la derecha o a ambos lados de su fila; fondo de 5 m, y 2.2 m para motos.
- Los favoritos y enlaces directos a espacios guardados en el navegador se pierden una vez (6.1).
- La publicación vive en la base y se sirve por una ruta con sesión, no como archivo en disco.
- Sin publicación viva, el servidor arma el JSON desde los archivos actuales.
- El giro de Guillot y el deporte de las canchas se resuelven una vez, al leer los archivos actuales.
- `key` estable separada del nombre, para no tocar ningún `map_key`.
- La búsqueda por clave al guardar un edificio o un salón sigue la regla de `SyncCampusMap`.
- Tolerancias: 0.5 m (dentro del edificio y del estacionamiento) y 10 m (entrada). La de 100 m alrededor del terreno es del usuario; la de 1.5 km queda solo para las esquinas del propio terreno.
- Se conservan 20 publicaciones.
- Un solo permiso para editar y publicar.
- Las fotos actuales se quedan donde están.
- La foto que hoy da `DEPT_IMG` al departamento Económico-Administrativo se guarda en el espacio de su oficina. Única diferencia a la vista de la etapa 1: la ficha de esa oficina ahora muestra la foto.
- El formulario no deja que un guardado pise en silencio el cambio de otra persona: avisa y pide volver a abrir el elemento.
- Columna `position` para que el orden de los elementos sea estable.
