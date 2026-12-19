{{--
    El grupo de un pendiente del tablero de choques (LV-01..LV-03; DESIGN.md, «Lenguaje de la carga»): `x-core::group-ref`
    con la materia como enlace, la carrera, el semestre y, si la modalidad tiene más de un campus, el campus. Con docente
    activo la clave va en el lila de «asignado» y sale su ficha; sin docente, el faltante, salvo en la lista «Sin docente»
    (`$teacher` en false), que ya lo dice en su título. `$g` sale de ConflictBoardQuery::detail(); `$campus` es el campus
    a etiquetar (un objeto con `code` y `name`) o null.
--}}
<x-core::group-ref :subject-code="$g['subject_code']" :group-code="$g['code']" :subject="$g['subject_name']" :subject-id="$g['subject_id']"
    :career="$g['career_code']" :career-name="$g['career_name']" :semester="$g['semester']" :campus="$campus" :assigned="$g['teacher_id'] !== null" />
@if ($teacher ?? true)
    <x-core::teacher-link :id="$g['teacher_id']" :name="$g['teacher_name']" />
@endif
