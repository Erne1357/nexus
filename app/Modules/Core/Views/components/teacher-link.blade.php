{{--
    El docente de un grupo (LV-02; DESIGN.md, «Lenguaje de la carga»): la ficha lila con el icono de persona, enlace a su
    ficha solo si quien mira la puede abrir (TeacherPolicy `view`, lo registra Faculty en EntityLinks); si no, la misma
    ficha como texto. Sin docente pinta el faltante (`empty`, por omisión «Sin docente»); con `:empty="false"` no pinta
    nada (Blade cambia un null por el valor por omisión). Solo pinta el nombre que recibe: una pantalla
    que oculta quién tiene el grupo (SEL-05) no lo pasa ni usa este componente para él.
    <x-core::teacher-link :id="$group->teacher_id" :name="$group->teacher?->name" />
--}}@props(['id' => null, 'name' => null, 'url' => null, 'link' => true, 'empty' => 'Sin docente'])
@if ($name !== null && $name !== '')
<x-core::entity-link type="teacher" :id="$id" :label="$name" :url="$url" :link="$link" variant="chip" {{ $attributes }} />
@elseif ($empty !== false && $empty !== null)
<x-core::missing-chip :label="$empty" {{ $attributes }} />
@endif
