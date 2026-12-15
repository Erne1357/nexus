# ADR-0044 — URL en español y nombres de ruta en inglés

**Estado:** Aceptada (decisión del usuario, 15 de diciembre de 2026) · **Fecha:** 2026-12-15 · Spec: `.superpowers/specs/2026-12-15-urls-en-espanol.md` · Tarea 1.195

## Contexto
Nexus es para hispanohablantes, pero sus rutas estaban mezcladas: unas en inglés (`/academic-load/inbox`, `/staffing/assign`, `/students`) y otras en español (`/horarios`, `/mi-espacio/...`, `/configuracion/...`). La regla anterior de `CLAUDE.md` pedía rutas en inglés, lo que dejaba a la vista del usuario URL que no coinciden con los nombres que ve en pantalla. Varias de esas URL ya están en producción, en correos, avisos y marcadores.

## Decisión
- **Las URL que ve el usuario van en español:** minúsculas, con guiones, sin acentos ni ñ, siguiendo el nombre de la pantalla (`/bandeja`, `/asignacion-docente`, `/alumnos/{student}`).
- **Los nombres de ruta (`->name()`), los parámetros (`{teacher}`), las clases y el código siguen en inglés.** Las pruebas y el código generan los enlaces con `route()` por nombre, nunca con rutas escritas a mano.
- **`/login` y `/logout` se quedan**, igual que las rutas técnicas (`/health`, `/up`, `/livewire-*`, `/mary/*`, `/storage/*`, `/_boost/*`), y la de verificación de la credencial `/credencial/verificar/{token}`, porque los QR ya impresos la usan.
- **El menú «Horarios» del editor pasa a «Editor de horarios»** (ruta `scheduling.editor`, `/editor-de-horarios`). «Horarios publicados» y `/horarios` no cambian.

## Consecuencias
- Cada URL vieja responde **301** a la nueva, conservando los parámetros de ruta y la consulta completa (por ejemplo `?tab=kardex`). Las redirecciones no tienen fecha de término. Solo GET y HEAD se redirigen; `Route::permanentRedirect` de Laravel no conserva la consulta, así que la redirección es un controlador propio en Core.
- La URL firmada de la foto del alumno valida su firma original y redirige a la nueva con una firma nueva, con la misma caducidad.
- `RedactsSecrets` tapa el token de `/restablecer-contrasena/...` y la huella de `/acceso/{user}/...`, y sigue tapando las rutas viejas. Tiene prueba.
- Las rutas nuevas se reflejan en la documentación de `docs/`; los documentos de decisiones anteriores conservan las URL de su fecha.
- Sin dependencias nuevas.

## Alternativas descartadas
- **Dejar las rutas en inglés y traducir solo la interfaz:** la URL que el usuario copia y comparte seguiría sin coincidir con lo que lee.
- **Redirección temporal (302) o sin redirección:** los correos, avisos y marcadores ya enviados dejarían de funcionar.
