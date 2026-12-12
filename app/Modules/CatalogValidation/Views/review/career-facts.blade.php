{{--
    Los datos de una carrera en el drawer de la revisión (CV20) y sus planes de estudio: departamento académico, nivel,
    campus donde se ofrece (insignias), alumnos activos, «Desde» (el inicio de su primer plan) y «Alta en Nexus»; y la
    lista de planes con su tipo (Vigente, Especialidad, Histórico), sus alumnos activos «N de M» (los de la carrera y
    los del plan), su revisión y sus pendientes por colocar. `$facts` (con la clave), `$career` (careerOf() de review.php) y `$part`: `facts` (los datos, arriba del formulario) o `plans` (los planes, debajo).
    Los planes se revisan en su catálogo; aquí solo se ven.
--}}
@if ($part === 'facts')
<dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-5 gap-y-2 text-sm" data-testid="record-facts">
    @foreach ($facts as $fact)
        <dt class="text-neutral">{{ $fact['label'] }}</dt>
        <dd @class(['min-w-0 break-words text-base-content', 'font-mono tabular-nums' => $fact['mono']])>
            @if ($fact['label'] === 'Campus donde se ofrece')
                <span class="flex flex-wrap gap-1">@forelse ($career['campuses'] as $campusCode)<span class="badge badge-sm badge-ghost font-mono">{{ $campusCode }}</span>@empty —@endforelse</span>
            @else
                {{ $fact['value'] ?? '—' }}
            @endif
        </dd>
    @endforeach
</dl>
@else
<div class="space-y-2" data-testid="career-plans">
    <h4 class="pt-2 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Planes de estudio · <span class="font-mono">{{ count($career['plan_rows']) }}</span></h4>
    @forelse ($career['plan_rows'] as $plan)
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 border-b border-base-300 py-2 text-sm last:border-b-0" data-testid="career-plan-{{ $plan['code'] }}">
            <span class="font-mono text-[13.5px] font-semibold">{{ $plan['code'] }}</span>
            <x-core::status-badge :tone="$plan['standing']->tone()" :label="$plan['standing']->label()" />
            @unless ($plan['is_active'])
                <x-core::status-badge tone="neutral" label="Inactivo" />
            @endunless
            <span class="ms-auto font-mono text-[12.5px] tabular-nums text-neutral">{{ $plan['active_students'] }} de {{ $career['active_students'] }}</span>
            <div class="flex w-full flex-wrap items-center gap-x-3 text-xs text-neutral">
                @if ($plan['mark'] !== null)
                    <span class="inline-flex items-center gap-1 text-success"><x-icon name="o-check-circle" class="h-3.5 w-3.5" aria-hidden="true" />Revisado · {{ $plan['mark']['short'] }}</span>
                @elseif ($plan['required'])
                    <span>Por revisar</span>
                @else
                    <span>No se exige: sin alumnos activos</span>
                @endif
                @if ($plan['pending'] > 0)
                    <span class="text-warning">{{ $plan['pending'] }} por colocar</span>
                @endif
            </div>
        </div>
    @empty
        <p class="text-sm text-neutral">Sin planes de estudio.</p>
    @endforelse
</div>
@endif
