{{--
    VC-08 (1.228): lo que cambió en un grupo revisado desde su marca, solo el texto del detalle, en gris, bajo la materia (tabla) o
    los datos (tarjeta): «Cupo 30 → 35 · Salón CC-01 → CC-02». La chapa «Cambió» va una sola vez, en «Revisión»
    (`review-mark`). Sin cambios no se pinta nada. `$line` es una fila de DepartmentLoadReview::rows(); `$group` el grupo.
--}}
@if (! empty($line['changes']))
    <p class="mt-1 text-[12.5px] font-normal text-neutral" data-testid="group-changed-{{ $group->code }}"><span class="sr-only">Cambió: </span>{{ implode(' · ', $line['changes']) }}</p>
@endif
