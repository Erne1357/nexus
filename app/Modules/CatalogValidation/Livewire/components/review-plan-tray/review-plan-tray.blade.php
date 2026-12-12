{{--
    La bandeja «Por colocar» de la página de un plan en la revisión (maqueta A; solo lectura en la tarea 1.166): una ficha por
    materia que espera semestre, con su nombre, la clave del SII y, si la hay, la de Nexus, horas de teoría, de práctica y
    créditos, su departamento y el semestre que sugirió la migración. Con el tinte de advertencia de «Por validar». Desde
    1024 px va a la izquierda de la retícula, con su lista desplazable; debajo, arriba de ella.
--}}
<aside aria-labelledby="review-plan-tray-title" data-testid="review-plan-tray"
    class="flex min-w-0 flex-col rounded-box border border-warning/40 bg-warning/8 lg:sticky lg:top-[calc(var(--shell-top)+1rem)] lg:max-h-[calc(100dvh-var(--shell-top)-2rem)] lg:w-60 lg:shrink-0">
    <h2 id="review-plan-tray-title" class="flex items-center justify-between gap-2 px-3.5 pt-3 pb-2 font-semibold text-warning">
        Por colocar
        <span class="font-mono text-sm" data-testid="tray-count">{{ count($pendings) }}</span>
    </h2>

    @if ($pendings === [])
        <div class="grid justify-items-center gap-2.5 px-3.5 pt-1 pb-5 text-center" data-testid="tray-empty">
            <span class="grid size-11 place-items-center rounded-full bg-success/15 text-success" aria-hidden="true"><x-icon name="o-check" class="h-5 w-5" /></span>
            <p class="font-semibold">No hay materias por colocar en este plan</p>
        </div>
    @else
        <ul class="flex min-h-0 gap-1.5 overflow-x-auto px-2.5 pb-2.5 lg:flex-col lg:overflow-x-visible lg:overflow-y-auto" data-testid="tray-chips">
            @foreach ($pendings as $pending)
                <li wire:key="pending-{{ $pending['id'] }}" data-pending="{{ $pending['secondary'] ?? $pending['primary'] }}"
                    class="flex w-52 shrink-0 flex-col gap-0.5 rounded-field border border-dashed border-warning/60 bg-base-100 px-2.5 py-2 text-left lg:w-auto">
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
                </li>
            @endforeach
        </ul>
    @endif
</aside>
