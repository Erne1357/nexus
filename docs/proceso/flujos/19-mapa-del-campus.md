# Mapa del campus

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026; puesto al día con la ronda 2 del editor, rama `riel/editor-mapa`, y con `develop` en `47ac78ea`: icono y tema del mapa, tarea 1.115, e Inicio del docente en su turno, SEL-23). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

El mapa del campus en 3D es la pantalla de **Inicio** de todo el que tiene sesión (salvo el docente durante su orden de selección, cuyo Inicio es la Oferta, SEL-23; el mapa sigue en `/?mapa=1`). Su dibujo (terreno, edificios,
espacios, entradas, andadores, áreas verdes, jardineras, árboles y filas de cajones) vive en la base como un **borrador** que solo edita quien
tiene `facilities.map.edit` (de fábrica, el admin) en el **Editor del mapa**. Andadores, filas de cajones, áreas verdes, estacionamientos y jardineras se **dibujan sobre el visor**; los árboles se agregan tocando el mapa. Un elemento se oculta o se **elimina**. Lo editado no se ve hasta **publicar**:
cada publicación es una versión guardada del mapa y una de ellas es la **viva**, la que ven todos. Cada edificio y cada
salón o laboratorio del mapa está ligado a su registro de los catálogos de Edificios y Salones, y se guardan juntos.
La carga inicial y la normalización del catálogo con el mapa son comandos del servidor. Sobre la versión viva, el
Inicio pinta las clases del periodo de consulta, y la orden de selección usa el mismo mapa para que el docente elija
salón.

Las tablas permiten un borrador (un terreno) y una versión viva por campus, pero las pantallas trabajan con un solo
**campus del mapa**: el de los elementos guardados o, sin elementos, el de los edificios con clave de mapa. La carga
inicial y la normalización usan `C1` (Campus I) por omisión, y el mapa de UbicaTec que se importa es el de Campus I
(ADR-0030). El editor, el Inicio y el selector de salón leen solo ese campus. Los salones de Campus II no reciben clave
de mapa: la normalización solo los reparte por letra en edificios «A», «B»…, y el editor solo liga salones del campus
del mapa.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Admin | `facilities.map.edit` (MP-06: de fábrica no se concede a ningún puesto, solo el admin lo tiene) y los permisos de Edificios y Salones | Edita el borrador, publica y vuelve a una versión anterior |
| Subdirección | `facilities.building.view/create/update` y `facilities.room.view/create/update`, sin `facilities.map.edit` | Cambia edificios y salones en sus catálogos; no edita el mapa |
| Operación del servidor | Acceso al servidor para correr comandos de Artisan | Corre la carga inicial (`facilities:import-campus-map`) y la normalización (`facilities:sync-campus-map`); la migración del SII corre la normalización en su paso `mapa` |
| Cualquier usuario con sesión | Sin permiso propio: la ruta `home` solo pide sesión | Consulta el mapa en Inicio |
| Alumno (puesto activo) | — | Ve los lugares completos y solo sus clases (MP-04): las de los grupos que cursa según el kárdex del SII, y solo si el mapa se armó con las clases históricas del SII y su campus es el del mapa; con la carga publicada de Nexus no ve clases |
| Docente en su turno de selección | Sigue en [Orden de selección](13-orden-de-seleccion.md) | Elige salón tocándolo en el mapa |
| Nexus | — | Arma y sirve la versión viva, guarda en caché lo que calcula y normaliza el catálogo |

**Cómo llega cada quien.** Inicio (`/`, ruta `home`) no es una entrada del menú (su icono es el del mapa), y no la cierran ni el interruptor de la
carga académica (MN-05) ni el enfoque del jefe de departamento (MN-09): todo el que tiene sesión la abre. «Editor del mapa» está en Administración › Catálogos y solo le sale a quien tiene
`facilities.map.edit`; «Edificios» y «Salones» están en el mismo grupo para quien tiene sus permisos. El jefe de
departamento, enfocado por omisión, solo trae en su menú Mi espacio, «Validar catálogos» y «Validar la carga», y no
tiene permisos del mapa ni de estos catálogos. El docente llega al selector desde su turno en la orden de selección
(ver [Orden de selección](13-orden-de-seleccion.md)). Mientras ese docente tiene turno, abrir `/` lo lleva a «Oferta Académica» y el icono de Inicio del menú abre `/?mapa=1`, que muestra el mapa sin redirigir (SEL-23).

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph OPE["Operación del servidor"]
        O1(["Mapa en los archivos de UbicaTec"])
        O2["Corre la carga inicial del mapa"]
        O3["Corre la normalización o la migración del SII"]
    end
    subgraph ADM["Admin con permiso del mapa"]
        A1["Abre el Editor del mapa"]
        A2["Da de alta, cambia u oculta un elemento"]
        A2b["Dibuja sobre el visor o toca el mapa para un árbol"]
        A2c["Elimina un elemento"]
        A3["Publica el borrador"]
        A4["Vuelve a una versión anterior"]
    end
    subgraph USR["Usuarios con sesión"]
        U1["Abre Inicio"]
        U2["El docente elige salón en el mapa"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Normaliza el catálogo con el mapa"]]
        S2[["Copia los elementos al borrador ligados al catálogo"]]
        S3[["Publica la primera versión"]]
        C1{"¿Cumple las reglas de captura?"}
        S4[["Guarda el elemento con su edificio o salón"]]
        S4b[["Eliminado: sale del borrador y de la lista"]]
        S4c[["Árbol: se guarda o se mueve al instante"]]
        C2{"¿Hay terreno y nada fuera de regla?"}
        S5[["Nueva versión viva; guarda las 20 más nuevas"]]
        S6[["Esa versión vuelve a estar viva"]]
        V1(["Versión viva del mapa"])
        S7[["Pinta la versión viva con las clases del periodo"]]
        S8[["Marca los salones elegibles y avisa el elegido"]]
        S9[["Regresa cada salón al edificio que le da el mapa"]]
    end
    O1 --> O2 --> S1 --> S2 --> S3 --> V1
    S3 --> A1
    A1 --> A2 --> C1
    C1 -->|"no"| A2
    A1 --> A2b --> A2
    A1 --> A2c --> S4b --> A3
    A2b --> S4c --> A3
    C1 -->|"sí"| S4 --> A3 --> C2
    C2 -->|"no"| A2
    C2 -->|"sí"| S5 --> V1
    A1 --> A4 --> S6 --> V1
    V1 --> U1 --> S7
    V1 --> U2 --> S8
    O3 --> S9
```

### Guardar un salón o laboratorio del mapa con su salón del catálogo

```mermaid
flowchart TB
    subgraph ADM["Admin con permiso del mapa"]
        A1["Escribe la clave del salón en un espacio nuevo"]
        A2["Corrige la clave o los datos"]
    end
    subgraph SIS["Nexus (automático)"]
        C0{"¿Puede dar de alta o editar en Salones?"}
        C1{"¿Ese salón ya está en el mapa?"}
        C2{"¿Existe en el catálogo del campus?"}
        S1[["Lo pasa al edificio del espacio"]]
        S2[["Lo crea en el edificio del espacio"]]
        C3{"¿El espacio cumple las reglas de captura?"}
        C4{"¿Otro salón ya ocupa ese lugar del mapa?"}
        S3[["Guarda espacio y salón juntos y los liga"]]
        S4[["No guarda nada y dice la falta en su campo"]]
        E0(["Sin permiso: no guarda nada"])
    end
    A1 --> C0
    C0 -->|"no"| E0
    C0 -->|"sí"| C1
    C1 -->|"sí"| S4
    C1 -->|"no"| C2
    C2 -->|"sí"| S1 --> C3
    C2 -->|"no"| S2 --> C3
    C3 -->|"no"| S4
    C3 -->|"sí"| C4
    C4 -->|"sí"| S4
    C4 -->|"no"| S3
    S4 --> A2 --> C1
```

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Operación del servidor | Servidor: `php artisan facilities:import-campus-map {campus=C1} [--dry-run]` | Carga inicial del mapa (`ImportCampusMap`) | Están los archivos de `public/ubicatec/geo` y existe el campus. Cada edificio del mapa tiene su registro en Edificios: si falta alguno, la corrida real no importa nada (la simulación los lista). Cada elemento cumple las reglas de captura y el borrador se puede publicar (MP-12); si no, aborta todo y dice cuál. La excepción es el árbol del archivo que MP-15 rechaza (hoy cae dentro de un edificio activo o fuera del terreno): no se carga, la carga sigue y el resumen dice cuántos | Primero corre la normalización (`SyncCampusMap`, paso 9). Da de alta cada elemento (1,344 en total, 380 de ellos árboles de `arboles.json`, que crea solo si el campus nunca tuvo árboles, contando los eliminados; MP-15) en el borrador con `CreateMapElement`, ligado a su edificio y, si es salón o laboratorio, a su salón por `map_key` (sin salón en el catálogo se importa sin liga y se reporta). Publica solo si dio de alta algo que no sea un árbol o el campus no tiene versión viva. Idempotente: lo que ya existe no se toca. `--dry-run` hace todo y revierte | A nadie; imprime un resumen |
| 2 | Admin | Administración › Catálogos › «Editor del mapa» (`/facilities/map`) | Abre el editor; el visor lee el borrador por `/facilities/map/draft.json` | `MapElementPolicy`: `facilities.map.edit` en el campus del mapa. El editor trabaja solo el campus del mapa: el de los elementos guardados; sin elementos en la base, la pantalla dice que corran `php artisan facilities:import-campus-map` | Nada. Muestra las pestañas (Edificios, Entradas, Andadores, Áreas, Estacionamientos y Árboles), la lista de la pestaña con búsqueda y ocultos, el visor del borrador, «Cambios sin publicar: N» y «Fuera de regla: N» (o la falta del terreno) | — |
| 3 | Admin | Editor › Edificios › «Nuevo edificio» o un edificio | `SaveMapBuilding` (con `CreateBuilding`, `RestoreBuilding` o `UpdateBuilding`, y `CreateMapElement` o `UpdateMapElement`) | `facilities.map.edit`. Además `BuildingPolicy::create` si el guardado crea o restaura un edificio, o `BuildingPolicy::update` si le cambia la clave o el nombre (MP-06, MP-09). La clave no está ya en el mapa. Reglas de captura (MP-11). Si otra sesión cambió el elemento: «Alguien más cambió este elemento.» | Edificio del catálogo y su contorno, juntos o ninguno (MP-09): busca la clave en el campus (también borrados), lo restaura o lo crea y le escribe `map_key` igual a la llave del elemento. En una edición cambia contorno, atributos y, si llegan, clave y nombre del catálogo. Bitácora | A nadie |
| 4 | Admin | Editor › Edificios › abre un edificio › sección «Espacios» (Piso 1 y Piso 2; el visor abre su interior) › «Nuevo espacio» o un espacio | `SaveMapSpace` (con `CreateRoom` o `UpdateRoom`, y `CreateMapElement` o `UpdateMapElement`) | `facilities.map.edit`. Si es salón o laboratorio, además `RoomPolicy::create` o `RoomPolicy::update`. El espacio cae dentro de su edificio y su piso es 1 o 2 sin pasar los del edificio (MP-08). Un salón que ya está en el mapa no se liga a otro espacio; un espacio con salón solo cambia entre salón y laboratorio | Salón o laboratorio: el salón del catálogo y el espacio, juntos o ninguno (MP-09). Si el salón existe sin espacio, lo pasa al edificio del espacio con los datos que lleguen; si no existe, lo crea. Escribe `map_key` = `<llave del edificio>|<llave del espacio>`. Otros tipos (oficina, baños, escalera…) no tocan el catálogo. Editar no mueve el salón de edificio. Bitácora | A nadie |
| 5 | Admin | Editor › Entradas, Andadores, Áreas (terreno, estacionamientos, canchas, áreas verdes y jardineras) o Estacionamientos › alta o edición | `CreateMapElement` o `UpdateMapElement` | `facilities.map.edit`. Coordenadas tecleadas como «latitud, longitud», un renglón por punto, dentro del terreno o a no más de 100 m (MP-11). Entrada a 10 m o menos de su edificio (MP-08). Fila de cajones dentro de su estacionamiento de afuera, de 1 a 200 cajones (MP-10). Un terreno por campus; un elemento por edificio y por salón | Elemento del borrador. Guardar una entrada la deja de marcar como estimada. Puede llevar foto. Una jardinera cae completa dentro del terreno y sin encimarse con un edificio activo (MP-14). Bitácora | A nadie |
| 5b | Admin | Formulario de un andador, fila de cajones, área verde, estacionamiento o jardinera, con el visor en vista de arriba (2D) | Dibuja sobre el visor (el dibujo solo escribe las coordenadas en los campos del formulario; guardar sigue siendo `CreateMapElement` o `UpdateMapElement`) | `facilities.map.edit`. Tocar agrega puntos con imán; un polígono se cierra con su primer punto o «Terminar», una línea con «Terminar» o doble toque y una fila de cajones termina sola en el segundo punto; hay deshacer, manijas que se arrastran y medidas; teclear un campo mueve su manija. En una fila de cajones, el tipo y el lado se cambian en el formulario y la vista previa de cajones se redibuja al instante | Nada hasta «Guardar»; entonces valen las mismas reglas del paso 5 (MP-10, MP-11, MP-14) | A nadie |
| 5c | Admin | Editor › Árboles | `CreateMapElement` o `UpdateMapElement` (alta, mover) y `DeleteMapElement` (quitar), cada toque al instante | `facilities.map.edit`. La pestaña no tiene lista: muestra cuántos árboles hay. Tocar suelo libre agrega un árbol; tocar uno lo elige para arrastrarlo o quitarlo con «Quitar árbol» o Supr. Dentro del terreno (0.5 m de tolerancia), no dentro de un edificio activo y a lo sumo 1,500 por campus (MP-15) | Un árbol del borrador, con bitácora. Los que quedaron dentro de un edificio porque este se movió después, o fuera del terreno porque se redibujó, salen en rojo y la pestaña los cuenta | A nadie |
| 6 | Admin | Formulario del elemento › «Ocultar» o «Mostrar» | `UpdateMapElement` con `is_active` | `facilities.map.edit`. El terreno no se oculta. Ocultar no revisa reglas; mostrar de nuevo sí | El elemento queda oculto o visible (MP-07). Un edificio oculto saca de la publicación sus espacios y entradas; un estacionamiento oculto, sus filas | A nadie |
| 6b | Admin | Formulario del elemento › «Eliminar» › modal › confirmar | `DeleteMapElement` | `facilities.map.edit`. No se elimina el terreno, un edificio ni un espacio (se ligan a los catálogos, MP-09): un espacio se oculta. Sí la entrada y lo demás de afuera | Borrado lógico (`deleted_at`, recuperable solo desde la base; MP-07): el elemento sale de la lista, del visor y de la publicación. Eliminar un estacionamiento elimina también sus filas de cajones y el modal dice cuántas. Bitácora por elemento | A nadie |
| 7 | Admin | Editor › «Publicar» › modal › «Publicar» | `PublishCampusMap` | `MapElementPolicy::publish` (`facilities.map.edit` en el campus). Hay terreno activo. Ningún elemento que se publicaría rompe una regla (MP-12; un árbol dentro de un edificio queda fuera sin bloquear); si alguno la rompe, el modal lista las faltas y no publica. Avisa, sin impedirlo, si el punto de partida quedaría en el origen | Nueva versión viva (`map_publications`) con el JSON del borrador (v2: lleva también la lista de jardineras `pl` y la de árboles `tr`; no lleva los elementos eliminados ni los árboles que caen dentro de un edificio activo, que no impiden publicar, MP-15); apaga la anterior y conserva las 20 más nuevas. Si el JSON es igual al de la viva no crea otra: solo la marca al día. Bitácora. Desde ese momento el Inicio de todos muestra esta versión | A nadie |
| 8 | Admin | Editor › «Versiones» › «Volver a esta versión» › confirmar | `ActivateMapPublication` | `MapElementPolicy::publish`. La versión sigue guardada (si no: «Esa versión ya no está guardada.») | Esa versión queda viva y apaga la anterior. El borrador no cambia: lo editado desde que esa versión estuvo al día vuelve a contar como cambio sin publicar. Bitácora | A nadie |
| 9 | Operación del servidor | Servidor: `php artisan facilities:sync-campus-map [--dry-run]`; también el paso `mapa` de la migración del SII | Normaliza edificios, salones y departamentos con el mapa (`SyncCampusMap`) | Campus del mapa `C1`. Sin edificios en el editor, sigue el archivo de datos del mapa; con edificios en el editor, sigue al editor (MP-13) | **Con el archivo de datos:** crea, renombra o reactiva edificios; mueve cada salón del SII que cruza al edificio del mapa y le da `map_key` y nombre; crea los espacios sin salón (aula 30, laboratorio 20, sin dueño); desactiva edificios fuera del mapa sin salones activos. **Con el editor:** solo regresa cada salón ligado a un elemento visible al edificio y al `map_key` que le da el mapa, suelta el `map_key` que el mapa le da a otro salón y desactiva edificios sin elemento ni salones activos. En los dos modos reparte por letra los salones del edificio `CAMPUSII` de `C2` y pone la ubicación y el contacto de los departamentos. Los dueños de los salones no cambian. Conflictos al reporte | A nadie; imprime un resumen |
| 10 | Cualquier usuario con sesión | Inicio (`/`, ruta `home`) | Pinta el mapa (`CampusMapQuery` y la dirección de la versión viva de `CampusMapPublicationQuery`) | Con sesión. `?lugar=b:<edificio>` abre un lugar al cargar; `?mapa=1` muestra el mapa aunque el Inicio del perfil sea otra pantalla (SEL-23). El mapa sigue el tema de la aplicación: con el tema oscuro (`nexus-dark`) se pinta en modo noche y con el claro, de día; ya no hay botón «Noche» y el cambio de tema recolorea el mapa en el mismo cuadro (tarea 1.115) | Nada. Dibuja la versión viva (o, si el campus no tiene ninguna, la que sale de los archivos de UbicaTec), con sus jardineras y sus árboles (los de la versión viva si es v2; con una v1, los de `public/ubicatec/geo/arboles.json`), en el modo del tema, con los edificios, salones, departamentos y las clases del periodo de consulta (TP-04): las de la carga publicada de Nexus en ese campus o, sin ella, las históricas del SII. Con un periodo pasado o futuro no hay «ahora» (MP-02). Sin grado en los docentes (MP-03). El alumno ve solo las clases de los grupos que cursa según el kárdex del SII, y solo si el mapa se armó con las históricas del SII y su campus es el del mapa; con la carga publicada de Nexus no ve clases (MP-04) | — |
| 11 | Docente en su turno | Orden de selección › cajón del grupo › salón › pestaña «Mapa» | Selector sobre el mapa (`scheduling::components.map-picker`); al tocar un salón elegible, `chooseRoomByMapKey` lo elige | Su turno, grupo libre y sin choque. Elegibles y motivos de los no elegibles salen de la selección (SEL-01 a SEL-04) | Nada en el mapa. La pestaña de omisión es «Lista», con todos los salones elegibles; «Mapa» solo aparece si hay alguno. En «Mapa» resalta los elegibles que tienen clave de mapa, apaga los demás con su motivo y elige el tocado; los elegibles sin clave de mapa salen debajo como botones «Fuera del mapa». El mapa es siempre el del campus del mapa: el selector recibe el campus del grupo pero no lo usa, así que con un grupo de Campus II no resalta ningún salón y los elegibles quedan en «Lista» y en «Fuera del mapa». Tomar el grupo sigue en [Orden de selección](13-orden-de-seleccion.md) | — |
| 12 | Admin o Subdirección | Administración › Catálogos › «Edificios» (`/facilities/buildings`) y «Salones» (`/facilities/rooms`) | `CreateBuilding`, `UpdateBuilding`, `CreateRoom`, `UpdateRoom` | `BuildingPolicy` y `RoomPolicy` en el campus | Cambian el catálogo. Al publicar, el nombre y la clave de cada edificio salen del catálogo. Un salón pasado a otro edificio en Salones vuelve al que le da el mapa en la siguiente normalización (MP-13). Bloqueos y dueños de salón siguen en [Cupos, acuerdos y salones](11-cupos-acuerdos-y-salones.md) | A nadie |

## Reglas que aplican

- `MP-01` — el mapa del Inicio sigue el periodo de consulta y guarda lo que calcula en caché por periodo, campus y huella de sus datos; un cambio tarda hasta un minuto en verse.
- `MP-02` — con un periodo pasado o futuro no hay «En clase ahora» ni ocupación en vivo, y los textos van en pasado o futuro.
- `MP-03` — el mapa no muestra el grado del docente.
- `MP-04` — el alumno ve solo las clases de los grupos que cursa (del kárdex del SII), los docentes de su departamento y de sus clases; los lugares completos.
- `MP-05` — el Inicio muestra la versión viva; lo que se edita no se ve hasta publicar; sin versión guardada se arma con los archivos de UbicaTec.
- `MP-06` — solo quien tiene `facilities.map.edit` edita y publica; un guardado que escribe Edificios o Salones pide además ese permiso.
- `MP-07` — un elemento se oculta o se elimina (borrado lógico); no se eliminan el terreno, los edificios ni los espacios; eliminar un estacionamiento elimina sus filas.
- `MP-08` — un espacio cae dentro de su edificio (0.5 m de tolerancia) en piso 1 o 2; una entrada, a 10 m o menos.
- `MP-09` — edificio, salón o laboratorio del mapa y su registro del catálogo se guardan juntos o ninguno.
- `MP-10` — una fila de cajones cae dentro de su estacionamiento, de 1 a 200 cajones, con sus medidas.
- `MP-11` — toda coordenada cae en el terreno o a no más de 100 m; medidas de andadores, nombres de estacionamientos y canchas.
- `MP-12` — no se publica sin terreno ni con un elemento activo fuera de regla; publicar dice cuáles.
- `MP-13` — con edificios en el editor, la normalización sigue al editor y no al archivo de datos.
- `MP-14` — una jardinera es un polígono dentro del terreno (0.5 m), sin encimarse con un edificio activo; se publica en `pl`.
- `MP-15` — un árbol es un punto dentro del terreno, fuera de edificios activos, hasta 1,500 por campus; se publica en `tr`; uno que cae dentro de un edificio no se publica ni bloquea, y uno que quedó fuera del terreno sí bloquea (el editor marca en rojo unos y otros); la carga inicial los crea solo si el campus nunca tuvo árboles, y deja fuera, contándolos, los que la regla rechaza.
- `TP-04` — el periodo de consulta de la credencial es el que muestra el mapa.

## Lo que hace solo el sistema

- **Servir la versión viva.** El Inicio solo lleva la dirección `/mapa/<hash>.json`; el navegador la guarda para siempre
  porque su contenido no cambia (ADR-0030). El hash de la viva de cada campus está en caché 60 segundos y publicar o
  volver a una versión lo olvida después del commit. El borrador del editor (`/facilities/map/draft.json`) nunca se
  guarda en el navegador. Las fotos se sirven por `/mapa/foto/{elemento}/{versión}`, con sesión.
- **Caché de los datos del Inicio** (MP-01): por periodo, campus y huella de los datos que lee; un periodo estable vive
  30 días y uno reciente diez minutos; la huella se recalcula cada 60 segundos. El recorte del alumno se hace después de
  la caché.
- **Revisión del borrador.** El editor revisa todo el borrador contra las reglas al abrir, al guardar o cambiar un
  elemento y cuando una publicación se niega; no en cada pantalla pintada.
- **Versiones.** Publicar borra las versiones no vivas más allá de las 20 más nuevas.
- **Eventos sin oyentes.** Dar de alta o cambiar un elemento (`MapElementCreated`, `MapElementUpdated`) y publicar
  (`CampusMapPublished`) emiten eventos que hoy nadie escucha.
- **Bandera del visor.** Con `config('nexus.campus_map_3d')` apagada, o sin ninguna versión de la que armar el mapa, el
  Inicio y el selector muestran un aviso en lugar del mapa en 3D.

## Dónde está en el código

- Actions: `app/Modules/Facilities/Actions/` (`ImportCampusMap`, `CreateMapElement`, `UpdateMapElement`,
  `DeleteMapElement`, `SaveMapBuilding`, `SaveMapSpace`, `PublishCampusMap`, `ActivateMapPublication`, `SyncCampusMap`, `CreateBuilding`,
  `UpdateBuilding`, `RestoreBuilding`, `CreateRoom`, `UpdateRoom`).
- Comandos: `app/Modules/Facilities/Console/ImportCampusMapCommand.php`, `Console/SyncCampusMapCommand.php`; paso de la
  migración del SII: `app/Modules/Imports/Sii/Steps/CampusMapStep.php` (sigue en
  [Importación de catálogos](05-importacion-de-catalogos.md)).
- Modelos, enums y reglas: `app/Modules/Facilities/Models/MapElement.php`, `Models/MapPublication.php`,
  `Enums/MapElementKind.php`, `Enums/MapEditorTab.php`, `Rules/MapElementRules.php`, `Support/CampusMapPayload.php`,
  `Support/LegacyCampusMap.php`.
- Pantallas: `app/Modules/Facilities/Livewire/pages/map-editor/`, `Livewire/components/map-element-form/`,
  `Livewire/Concerns/` (`EditsMap…`, `PublishesMap`), `Views/map-editor/`, `Views/map/stage.blade.php`; Inicio:
  `app/Modules/Scheduling/Livewire/pages/map/`; selector: `app/Modules/Scheduling/Livewire/components/map-picker/`.
- Lecturas y direcciones: `app/Modules/Facilities/Queries/MapElementQuery.php`, `Queries/CampusMapPublicationQuery.php`,
  `Http/Controllers/` (`CampusMapDraft`, `CampusMapPublication`, `MapPhoto`), `Routes/web.php`;
  `app/Modules/Scheduling/Queries/CampusMapQuery.php`, `app/Modules/Scheduling/Routes/web.php` (ruta `home`).
- Permisos: `app/Modules/Facilities/Policies/MapElementPolicy.php`, `Enums/FacilitiesPermission.php`,
  `FacilitiesServiceProvider.php`.
- Decisiones: `docs/decisiones/0030-three-js-para-el-mapa-del-campus.md`.
- Pruebas: `tests/Feature/Facilities/` (`ImportCampusMapTest`, `MapEditorPageTest`, `MapEditorPublishTest`,
  `MapPublicationTest`, `MapElementActionsTest`, `MapElementFormTest`, `SaveMapBuildingTest`, `SaveMapSpaceTest`,
  `SyncCampusMapTest`, `MapElementPolicyTest`), `tests/Feature/Scheduling/` (`CampusMapPageTest`,
  `CampusMapQueryTest`, `CampusMapStudentScopeTest`, `MapPickerTest`).
