## Qué

<!-- Una o dos líneas. Tarea del plan: Fase N · N.x -->

Closes #

## Por qué

<!-- Regla de negocio, criterio de aceptación o incidencia que resuelve -->

## Cómo probarlo

<!-- Pasos manuales si hay UI; nombre de las pruebas automatizadas -->

## Capturas

<!-- Solo si hay pantallas -->

## Checklist

- [ ] Pruebas escritas primero (TDD) y las de lo que toca el cambio en verde en local (la suite completa la corre el CI)
- [ ] Cada regla HC/SC tocada tiene prueba con su id
- [ ] Prueba negativa de alcance por rol (si hay pantalla)
- [ ] Escrituras pasan por Actions con bitácora
- [ ] Pint sin cambios
- [ ] `docs/plan/fase-N.md` actualizado con este PR
- [ ] `docs/dominio/modelo-de-datos.md` actualizado (si cambia el esquema)
- [ ] `docs/decisiones/` actualizado (si agrega dependencia o cambia una decisión)
- [ ] ¿Necesita datos en producción? → un tipo de paquete de datos o un importador, nunca los datos ([docs/operacion/datos-produccion.md](../docs/operacion/datos-produccion.md))
- [ ] `/code-review` ejecutado y atendido
