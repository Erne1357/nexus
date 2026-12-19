{{--
    La clave de una carrera en «Paralelos» (maqueta B, «kc»): la etiqueta de carrera de Core (`x-core::career-tag`, DESIGN.md,
    «Lenguaje de la carga») con el estado de su parte: aceptada lleva la palomita y el tinte `success` (sus grupos ya
    existen y se reorganizan); pendiente, solo el filete. El nombre va en `title` y para lectores de pantalla.
--}}
<x-core::career-tag :code="$code" :name="$name" :accepted="(bool) $accepted" />
