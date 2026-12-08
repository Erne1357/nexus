{{--
    La materia (LV-02; DESIGN.md, «Lenguaje de la carga»): su nombre (o su clave en Mono con `mono`) con subrayado
    punteado, enlace al catálogo de Materias buscado por su clave si quien mira lo puede abrir (lo registra Academic en
    EntityLinks); si no, el mismo texto.
    <x-core::subject-link :id="$subject->id" :name="$subject->name" />
--}}@props(['id' => null, 'name', 'url' => null, 'link' => true, 'mono' => false])
<x-core::entity-link type="subject" :id="$id" :label="$name" :url="$url" :link="$link" :mono="$mono" {{ $attributes }} />
