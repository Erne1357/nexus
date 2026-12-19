{{--
    La marca «Con docente» / «Asignado» de la asignación (LV-01; DESIGN.md, «Lenguaje de la carga»): texto lila con el
    check, sin relleno, porque casi siempre va sobre la superficie «asignado» del grupo y un relleno lila sobre lila no
    se distinguiría. Reemplaza a la insignia verde (el verde queda para «Vigente», «Validado»). El color no va solo: lleva
    el icono y el texto. Pide `$label` y acepta `$testid`.
--}}
<span class="inline-flex h-6.5 items-center gap-1.5 whitespace-nowrap text-[12.5px] font-semibold text-assigned-content" @if (! empty($testid)) data-testid="{{ $testid }}" @endif><x-icon name="o-check-circle" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $label }}</span>
