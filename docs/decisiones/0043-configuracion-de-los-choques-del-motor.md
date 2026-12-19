# ADR-0043 — Configuración de los choques del motor

**Estado:** Aceptada (decisión del usuario, 14 de diciembre de 2026) · **Fecha:** 2026-12-14 · Spec: `docs/superpowers/specs/2026-12-14-choques-y-lineamientos-design.md`

## Contexto
El usuario no recuerda cuáles choques existen y algunos departamentos aceptan choques que Nexus marca como duros. Hoy el estado de cada regla (HC-xx, SC-xx) está repartido en listas literales de ids en unos treinta sitios (validador, editor, escrituras, Staffing, evaluadores y los dos motores), y el único interruptor es el parámetro `scheduling.closing_waives_planned_conflicts`, que solo cubre HC-03 y HC-12. En la sesión del 14 de diciembre de 2026 se pidió ver, encender, apagar y ajustar cada choque, con excepción por departamento, y leer los lineamientos del TecNM que explican por qué Nexus funciona así.

## Decisión
- **Catálogo en código.** `ConflictRuleCatalog`, en Core, enlista cada choque como un `ConflictRuleDefinition` inmutable: id, familia, estados permitidos, estado de fábrica, candado, parámetros y origen. Core queda a la izquierda de todos los módulos que lo consumen.
- **Estado en base de datos.** `rule_settings` guarda solo lo que alguien cambió: una fila global (`department_id` nulo) o una excepción por departamento. Volver a fábrica borra la fila. Los parámetros siguen en `settings`.
- **Tres estados y candados.** Bloquea, Avisa o Apagado (RC-01). HC-01 y HC-02 son físicos y solo Bloquean; HC-08 (art. 147) y HC-24 (arts. 155 y 156) no admiten Apagado por un lineamiento oficial (RC-03). Cuando hay varios departamentos involucrados, manda el más estricto (RC-02).
- **`RuleConfig` scoped e inmutable.** Lo consume todo el código en lugar de listas literales. Su `snapshot()` alimenta al motor (contrato v2) y la foto que conservan las cargas publicadas (RC-05).
- **Actions con motivo y bitácora.** `SetRuleState` y `ResetRuleState` exigen un motivo, dejan bitácora inmutable y despachan `RuleSettingsChanged` tras el commit para recalcular las cargas vivas (RC-06).
- **Solo el admin** ve y cambia la configuración (`core.rule.view`, `core.rule.update`) y lee los lineamientos (`core.guideline.view`); los tres permisos no son candado (RC-04).
- **Los PDF de los lineamientos** no entran al repositorio, que es público; el catálogo en código los cita por artículo.

## Consecuencias
- Todos los consumidores migran a `RuleConfig`; una prueba de arquitectura rechaza listas literales de ids `HC-` en código de producción.
- El trigger de HC-07 se retira por expand/contract (ADR-0033), en un release posterior. Fase expand (hecha): `group_quotas_check_group()` solo revisa la suma de cupos si `nexus.hc07_enforce` no vale `off` en la transacción; el código del release anterior nunca la pone, así que sigue protegido. Contract pendiente: borrar los dos triggers y las tres funciones y conservar la verificación del cupo dueño; se abre cuando el release con el expand lleve una semana en producción (issue de seguimiento #1182).
- El contrato del motor pasa a v2: Python acepta v1 y v2 y se despliega antes que PHP.
- Sin dependencias nuevas.
- Una carga publicada antes de esta función usa la configuración de fábrica (supuesto por confirmar).

## Alternativas descartadas
- **Todo en `settings` con un solo JSON:** no da excepción por departamento ni unicidad por (regla, departamento).
- **Configurar por carga:** contradice la decisión C1 (configuración global con excepción por departamento).
- **El estado dentro de las clases `Constraint`:** la pantalla no lo ve y el motor tampoco.
