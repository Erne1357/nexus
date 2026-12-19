{{-- El contenido de una ficha de «Por colocar» (review-plan-tray): nombre, claves, horas y créditos, departamento, especialidad y semestre sugerido. --}}
<span class="text-[13.5px] font-medium leading-tight">{{ $pending['name'] }}</span>
<span class="flex flex-wrap items-baseline gap-x-1.5 font-mono text-xs text-neutral">
    <span class="font-semibold text-base-content">{{ $pending['primary'] }}</span>
    @if ($pending['secondary'] !== null)
        <span title="Clave de Nexus">{{ $pending['secondary'] }}</span>
    @endif
    <span>· {{ $pending['theory_hours'] }}-{{ $pending['practice_hours'] }}-{{ $pending['credits'] }}</span>
</span>
@if ($pending['department'] !== null)
    <span class="text-xs text-neutral">{{ $pending['department'] }}</span>
@endif
@if ($pending['specialty'] !== null)
    <span class="text-xs text-neutral">Especialidad {{ $pending['specialty'] }}</span>
@endif
@if ($pending['suggested_semester'] !== null)
    <span class="text-xs text-neutral">Sugerido: <span class="font-mono font-medium text-base-content">{{ $pending['suggested_semester'] }}</span></span>
@endif
