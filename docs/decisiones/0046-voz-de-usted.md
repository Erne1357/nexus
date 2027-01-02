# ADR-0046 — La interfaz habla de usted

**Estado:** Aceptada, regla dura (decisión del usuario, 1 de enero de 2027) · **Fecha:** 2027-01-01 · Tarea 1.243

## Contexto
El 10 de diciembre de 2026 el usuario pidió que el vocabulario fuera «de respeto, de usted, no personal. Estamos en México y se espera eso de un sistema». La norma de `DESIGN.md` todavía decía «de tú», y cada riel escribió a su manera: el 1 de enero de 2027 quedaban 1,110 textos de tú en 409 archivos, junto a pantallas ya convertidas. Una misma persona leía «Revise cada registro» en un lado y «Lo que te toca hoy» en otro. Ese día el usuario pidió que se volviera una regla dura de la aplicación, para que la página sea formal, y que se convirtiera todo Nexus de una vez.

## Decisión
1. **Todo texto que Nexus muestra a una persona le habla de usted:** pantallas, menús, avisos de la campana, correos, toasts, mensajes de error y de validación, ayudas, tutoriales, PDF y exportes. No hay excepción por rol: el alumno, el docente, el jefe y el administrador reciben el mismo trato.
2. **Cómo se escribe:**

   | De tú | De usted |
   |---|---|
   | tu, tus, tuyo | su, sus, suyo (o «de usted» si «su» se confunde con otra persona) |
   | te avisamos, te llega | le avisamos, le llega |
   | puedes, tienes, quieres, estás | puede, tiene, quiere, está |
   | revisaste, elegiste | revisó, eligió |
   | podrás, verás | podrá, verá |
   | Elige, Pulsa, Escribe, Revisa | Elija, Pulse, Escriba, Revise |
   | Agrega, Busca, Usa, Vuelve, Pide | Agregue, Busque, Use, Vuelva, Pida |
   | Haz, Pon, Ve, Sal | Haga, Ponga, Vaya, Salga |
   | Asegúrate, Comunícate, Agrégale | Asegúrese, Comuníquese, Agréguele |
   | ¿No eres tú? | ¿No es usted? |

3. **Lo que no cambia:**
   - Los nombres de pantalla en primera persona, que son de quien las usa: «Mi puesto», «Mi carga», «Mi espacio», «Mis grupos».
   - Los botones en infinitivo («Guardar», «Validar catálogo») y los textos impersonales («Se guardó», «Falta el correo»).
   - Las citas textuales de documentos oficiales (lineamientos, aviso de privacidad) y la hoja del SII `Staffing/Resources/horario-de-trabajo.pdf`, que se imprimen tal como vienen.
   - Lo que no lee una persona en Nexus: claves, rutas, nombres de ruta, código, comentarios, comandos de consola (los lee quien opera el servidor) y datos de prueba.
4. **Se comprueba en el CI:** `tests/Arch/UstedVoiceTest.php` revisa las cadenas de los archivos PHP de los módulos y de `lang/` y las de `resources/js` (solo literales, no comentarios ni código) y el texto de las vistas Blade. Falla con cualquier marca inequívoca del tú: los pronombres y posesivos, los verbos de segunda persona que no tienen otra lectura, el pretérito en «-aste», el futuro en «-rás», el condicional en «-arías», «-irías» y «-drías» y los imperativos de tú al empezar una oración. Un falso positivo va en `USTED_VOICE_ALLOWED` con su motivo; otra prueba avisa si esa excepción ya no aparece en su archivo.
5. **Lo que la prueba no ve lo cuida la revisión:** un imperativo a media oración («y pulsa Guardar») se escribe igual que la tercera persona («el jefe revisa»), así que quien escribe o revisa un texto lo lee entero.

## Consecuencias
- La tarea 1.243 convierte los 1,110 textos y las pruebas que los afirman. Las notificaciones que ya están en la base conservan el texto con el que se enviaron: son historia, como la bitácora.
- `DESIGN.md` y `PRODUCT.md` dicen usted en su guía de voz, y `CLAUDE.md` lo lista en las convenciones.
- Un texto nuevo de tú rompe el CI en el mismo PR que lo agrega.
- Sin dependencias nuevas.

## Alternativas descartadas
- **Convertir pantalla por pantalla cuando se tocara cada una:** en diciembre así se hizo, y durante semanas convivieron las dos voces en la misma sesión.
- **Línea base que solo impide crecer:** deja el tú existente indefinidamente; el usuario pidió la conversión completa.
- **Una voz impersonal en todo («Se debe elegir…»):** es más larga y menos clara para pedir una acción; el usted es lo que se espera de un sistema en México.
