# ADR-0044 — Procedimientos almacenados para las cargas masivas

**Estado:** Aceptada (decisión del usuario, 28 de diciembre de 2026) · **Fecha:** 2026-12-28 · Plan: [oferta-academica-20271.md](../plan/oferta-academica-20271.md)

## Contexto
Las cargas del SII pasan fila por fila por PHP. El kárdex (2 010 867 renglones) tardó 2 h 08 min el 9 de noviembre de 2026. Con los grupos y los inscritos de cada día, eso ya no sirve. Una prueba con SQL por conjuntos sobre una copia de producción hizo el cruce, la eliminación de repetidos y los índices en unos 10 s. La prueba no trae todas las reglas ni escribe en la tabla final: es una referencia.

## Decisión
- La lógica de las cargas masivas vive en procedimientos almacenados de PostgreSQL. Laravel sube el archivo con `COPY`, llama al procedimiento y muestra el resultado.
- Su código no va en este repositorio, que es público. Vive en un repositorio privado y entra a producción por paquete.
- Aquí queda el catálogo: nombre, propósito, motivo, versión y huella, en `procedures()` del provider de cada módulo. Nexus compara la huella con lo instalado y avisa si no coincide (`procedures:status` y `/health`, sin tirar el servicio).
- El paquete es uno de datos (ADR-0042) con la operación `core.stored_procedure`: usa su simulacro, su transacción, su bitácora y su comando en el servidor. No es SQL libre: solo se ejecuta el código cuya huella está en el catálogo del release.
- Los procedimientos viven en el esquema `sp`, uno por nombre. El comentario de cada uno guarda su versión, la huella de su código y la de su definición, así que no hace falta una tabla y viaja en los respaldos.
- Cada carga tiene revisión (no escribe) y aplicación (una transacción), y deja su corrida con archivo, huella, usuario y conteos.
- Es una excepción a «las escrituras pasan solo por Actions», limitada a cargas masivas. Una Action sigue autorizando, llamando al procedimiento y dejando la bitácora de la corrida. Lo que hace una persona en pantalla sigue por Actions.

## Consecuencias
- El cifrado de NIP y contraseñas no se acelera: sigue en la cola.
- Las cargas masivas dejan una bitácora por corrida, no una por fila.
- El CI público no puede probar el código privado sin una llave de lectura. Las pruebas de los procedimientos corren en el repositorio privado, contra el esquema de Nexus.
- El despliegue es azul/verde: un procedimiento nuevo debe funcionar con la versión anterior del código. Un cambio incompatible lleva nombre nuevo.

## Alternativas descartadas
- **Procedimientos en este repositorio:** más simple y con pruebas directas, pero públicos.
- **Solo en el servidor y sus respaldos:** sin historial ni pruebas.
- **Seguir por PHP con lotes más grandes:** mantiene el viaje de cada fila entre PHP y la base.
