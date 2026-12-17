{{--
    VC-08 (1.228): lo que cambió en un grupo revisado desde su marca, en una línea bajo la materia (tabla) o los datos (tarjeta):
    la chapa «Cambió» y el detalle en texto («Cupo 30 → 35 · Salón CC-01 → CC-02»). Sin cambios no se pinta nada. `$line` es
    una fila de DepartmentLoadReview::rows(); `$group` el grupo.
--}}
@if (! empty($line['changes']))
    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] font-normal" data-testid="group-changed-{{ $group->code }}"><x-core::status-badge tone="warning" icon="o-arrow-path" label="Cambió" /><span class="text-base-content/85">{{ implode(' · ', $line['changes']) }}</span></p>
@endif
