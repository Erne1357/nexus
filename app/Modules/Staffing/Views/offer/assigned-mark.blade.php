{{--
    La marca de un grupo con docente en las pantallas del docente (LV-01; DESIGN.md, «Lenguaje de la carga», maqueta A
    «pill-you» y «pill-as»): el lila dice «tiene docente» y la marca dice de quién sin nombrarlo. `mine`: «Usted» en píldora
    lila sólida con `o-check-circle`; `taken`: «Asignado» con `o-lock-closed` en píldora con filete lila, sin el nombre
    (SEL-05); `prior`: el docente lo trae por elección previa (SEL-16), «Elección previa» con el candado. El color nunca va
    solo: lleva el icono y el texto. Con `$markTone = 'info'`, `taken` y `prior` van con filete y texto `info` (el grupo de
    otro docente en el horario de selección del docente, excepción de LV-01).
    Espera $markKind ('mine', 'taken' o 'prior'); opcionales $markLabel (otro texto), $markTone y $markTestid.
--}}
@php
    $markText = $markLabel ?? match ($markKind) { 'mine' => 'Usted', 'prior' => 'Elección previa', default => 'Asignado' };
    $markInfo = ($markTone ?? null) === 'info' && $markKind !== 'mine';
@endphp
<span @class([
    'inline-flex h-5.5 shrink-0 items-center gap-1 whitespace-nowrap rounded px-1.5 text-[12px] leading-none',
    'bg-assigned-content font-bold text-assigned' => $markKind === 'mine',
    'border border-assigned-border bg-base-100 font-semibold text-assigned-content' => $markKind !== 'mine' && ! $markInfo,
    'border border-info bg-base-100 font-semibold text-info' => $markInfo,
]) data-assigned-mark="{{ $markKind }}" @isset($markTestid) data-testid="{{ $markTestid }}" @endisset><x-icon :name="$markKind === 'mine' ? 'o-check-circle' : 'o-lock-closed'" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $markText }}</span>
