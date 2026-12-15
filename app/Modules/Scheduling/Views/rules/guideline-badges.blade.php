{{--
    Las insignias de un documento de Lineamientos: oficial o copia no oficial (L1) y su vigencia. `$row` es una fila de
    GuidelinesTabQuery.
--}}
@php
    $validityTone = ['confirmed' => 'success', 'probable' => 'success', 'doubtful' => 'warning', 'superseded' => 'neutral'];
@endphp
@if ($row['official'])
    <x-core::status-badge tone="info" icon="o-shield-check" label="Oficial" />
@else
    <x-core::status-badge tone="draft" icon="o-document-duplicate" label="Copia no oficial · vigencia por confirmar" />
@endif
<x-core::status-badge :tone="$validityTone[$row['validity']->value]" :label="$row['validity']->label()" />
